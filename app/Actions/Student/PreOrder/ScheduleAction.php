<?php

namespace App\Actions\Student\PreOrder;

use App\Models\Product;
use App\Models\StudentPreOrder;
use App\Support\Student\StudentSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A student's pre-orders as the parent portal shows them: the weekly order (its
 * meals for each school day in `plan`, and the coming week to pay in `week`) and
 * what will happen on each of the next school days.
 *
 * Read-only, so it returns the value directly.
 */
class ScheduleAction
{
    public const DAYS = 10;

    public function execute(int $accountId, int $days = self::DAYS): array
    {
        $settings = StudentSettings::current();
        $weekly = ForDayAction::weekly($accountId);

        // From today (whose order may be locked but still waiting at the till).
        $dates = [];
        for ($date = today(); count($dates) < $days && $date->lte(today()->addDays(StudentSettings::PRE_ORDER_DAYS_AHEAD)); $date = $date->copy()->addDay()) {
            if ($settings->isSchoolDay($date)) {
                $dates[] = $date->copy();
            }
        }

        $dayOrders = StudentPreOrder::query()
            ->where('account_id', $accountId)
            ->where('type', StudentPreOrder::TYPE_DAY)
            ->whereIn('status', [StudentPreOrder::STATUS_ACTIVE, StudentPreOrder::STATUS_SKIPPED])
            ->whereBetween('date', [today()->toDateString(), today()->addDays(StudentSettings::PRE_ORDER_DAYS_AHEAD)->toDateString()])
            ->with('items')
            ->latest('id')
            ->get()
            ->unique(fn (StudentPreOrder $order) => $order->date->toDateString())
            ->keyBy(fn (StudentPreOrder $order) => $order->date->toDateString());

        $weekly?->load('items');
        $products = $this->products(collect([$weekly])->filter()->merge($dayOrders->values()));

        $resolver = new ForDayAction();

        return [
            'enabled' => $settings->preOrdersOpen(),
            'cutoff' => $settings->preOrderCutoff,
            'cutoff_day_before' => $settings->preOrderCutoffDayBefore,
            'cutoff_label' => $settings->preOrderCutoffLabel(),
            'school_days' => $settings->schoolDays,
            'max_quantity' => StudentPreOrder::MAX_QUANTITY,
            'weekly' => $weekly ? $this->order($weekly, $products) + [
                'plan' => $this->plan($weekly, $products, $settings),
                'week' => $this->week($weekly),
            ] : null,
            'days' => array_map(function (Carbon $date) use ($resolver, $accountId, $dayOrders, $weekly, $products, $settings) {
                $resolved = $resolver->execute($accountId, $date, ['day' => $dayOrders->get($date->toDateString()), 'weekly' => $weekly]);

                return [
                    'date' => $date->toDateString(),
                    'source' => $resolved['source'],
                    'locked' => $settings->preOrderLocked($date),
                    'deadline' => $settings->preOrderDeadline($date)->toIso8601String(),
                    // Paid = the day's sale exists (ChargeAction). `collected` is the older name for it.
                    'paid' => (bool) $resolved['collection'],
                    'collected' => (bool) $resolved['collection'],
                    'order' => $resolved['order'] && $resolved['source'] !== 'skipped' ? $this->order($resolved['order'], $products, $date->dayOfWeekIso) : null,
                ];
            }, $dates),
        ];
    }

    /**
     * An order as the portal shows it. [$weekday]: only a weekly order's meals for that day.
     *
     * @param  Collection<int, Product>  $products
     */
    private function order(StudentPreOrder $order, Collection $products, ?int $weekday = null): array
    {
        $items = $this->lines($weekday ? $order->itemsForWeekday($weekday) : $order->items, $products);

        return [
            'id' => $order->id,
            'type' => $order->type,
            'status' => $order->status,
            'weekdays' => $order->weekdays,
            'note' => $order->note,
            'items' => $items->all(),
            'items_count' => (int) $items->sum('quantity'),
            'total' => round($items->sum(fn ($item) => $item['price'] * $item['quantity']), 2),
        ];
    }

    /**
     * The weekly order's meals for each school day; a day without meals has none.
     *
     * @param  Collection<int, Product>  $products
     * @return list<array{weekday: int, items: list<array>, items_count: int, total: float}>
     */
    private function plan(StudentPreOrder $weekly, Collection $products, StudentSettings $settings): array
    {
        return array_map(function (int $weekday) use ($weekly, $products) {
            $items = $this->lines($weekly->itemsForWeekday($weekday), $products);

            return [
                'weekday' => $weekday,
                'items' => $items->all(),
                'items_count' => (int) $items->sum('quantity'),
                'total' => round($items->sum(fn ($item) => $item['price'] * $item['quantity']), 2),
            ];
        }, $settings->schoolDays);
    }

    /**
     * The coming week of the weekly order (WeekAction): its dates, what each costs,
     * which are paid, and what is left to pay. Null when no school day is open.
     *
     * @return array{from: string, to: string, days: list<array{date: string, amount: float, paid: bool}>, total: float, paid: float, due: float}|null
     */
    private function week(StudentPreOrder $weekly): ?array
    {
        $window = WeekAction::window();
        if (! $window) {
            return null;
        }
        $days = collect(WeekAction::days($weekly));

        return [
            'from' => $window['from']->toDateString(),
            'to' => $window['to']->toDateString(),
            'days' => $days->map(fn (array $day) => ['date' => $day['date']->toDateString(), 'amount' => $day['amount'], 'paid' => $day['paid']])->all(),
            'total' => round($days->sum('amount'), 2),
            'paid' => round($days->where('paid', true)->sum('amount'), 2),
            'due' => round($days->where('paid', false)->sum('amount'), 2),
        ];
    }

    /**
     * @param  iterable<\App\Models\StudentPreOrderItem>  $lines
     * @param  Collection<int, Product>  $products
     * @return Collection<int, array>
     */
    private function lines(iterable $lines, Collection $products): Collection
    {
        return collect($lines)->map(function ($item) use ($products) {
            $product = $products->get($item->product_id);

            return [
                'product_id' => $item->product_id,
                'weekday' => (int) $item->weekday,
                'quantity' => $item->quantity,
                'name' => $product->name ?? 'Item no longer sold',
                'price' => round((float) ($product->mrp ?? 0), 2),
                'thumbnail' => $product ? MenuAction::product($product)['thumbnail'] : null,
                'available' => (bool) $product,
            ];
        })->values();
    }

    /** Products still on the menu, keyed by id. */
    private function products(Collection $orders): Collection
    {
        $ids = $orders->flatMap(fn (StudentPreOrder $order) => $order->items->pluck('product_id'))->unique()->all();

        return $ids
            ? MenuAction::query(StudentSettings::current())->whereIn('id', $ids)->with('images:id,product_id,path,method')->get()->keyBy('id')
            : collect();
    }
}
