<?php

namespace App\Actions\Student\PreOrder;

use App\Models\Account;
use App\Models\Guardian;
use App\Models\StudentPreOrder;
use App\Models\StudentPreOrderCollection;
use App\Support\Student\StudentSettings;
use Exception;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Save a student's pre-order from the parent portal: the order for one day, or
 * the weekly order. Replaces what was there (one day order per date, one weekly
 * order per student) and keeps a weekly order's paused state.
 *
 * A day order is paid now: `pay: card` (default) takes it from the student card
 * as a completed sale on that day (ChargeAction), all or nothing, so a short card
 * saves nothing; `pay: bank` saves it waiting for the bank card top-up the portal
 * opens next, which pays it the moment it lands (ChargeDueAction::forStudent);
 * `pay: later` only saves the cart, to be paid by a later save or from the card
 * when the day's orders close (ChargeDueAction::forDate).
 * Changing a paid day refunds the old sale to the card first; saving it unchanged
 * keeps the sale. A day that the weekly order had already paid is refunded too,
 * since the day order takes it over.
 *
 * A weekly order holds its own meals for each school day (`plan`: weekday → lines;
 * an older client sends one `items` list for all `weekdays`). `pay: card` pays the
 * coming week from the card now, all or nothing (WeekAction); `pay: bank` saves it
 * for the bank card top-up the portal opens next; `pay: later` (default) leaves each
 * day to be paid from the card when its orders close. A paid day whose meals change
 * is refunded to the card first.
 *
 * The caller has resolved the student through the signed-in parent.
 *
 * @param  array{type: string, date?: ?string, weekdays?: array<int, int>, plan?: array<int, array{weekday: int, items: array<int, array{product_id: int, quantity: int}>}>, items?: array<int, array{product_id: int, quantity: int}>, note?: ?string, pay?: ?string}  $data
 */
class SaveAction
{
    private const WEEKDAY_NAMES = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    public function execute(Account $student, Guardian $guardian, array $data): array
    {
        try {
            $settings = StudentSettings::current();
            if (! $settings->preOrdersOpen()) {
                throw new Exception('The school is not taking pre-orders right now.', 1);
            }

            $type = $data['type'] ?? null;
            if (! in_array($type, [StudentPreOrder::TYPE_DAY, StudentPreOrder::TYPE_WEEKLY], true)) {
                throw new Exception('Choose a day or a weekly order.', 1);
            }

            $note = filled($data['note'] ?? null) ? mb_substr(trim((string) $data['note']), 0, 200) : null;
            if ($type === StudentPreOrder::TYPE_WEEKLY) {
                return self::saveWeekly($student, $guardian, self::plan($data, $settings), $note, (string) ($data['pay'] ?? 'later'));
            }
            $items = self::items($data['items'] ?? [], $settings);

            $order = DB::transaction(function () use ($student, $guardian, $data, $items, $note, $settings) {
                $date = self::openDate((string) ($data['date'] ?? ''), $settings);
                self::assertServed(array_keys($items), [$date->dayOfWeekIso]);
                $order = StudentPreOrder::query()
                    ->where('account_id', $student->id)
                    ->where('type', StudentPreOrder::TYPE_DAY)
                    ->whereDate('date', $date->toDateString())
                    ->whereIn('status', [StudentPreOrder::STATUS_ACTIVE, StudentPreOrder::STATUS_SKIPPED])
                    ->lockForUpdate()
                    ->first() ?? new StudentPreOrder(['account_id' => $student->id, 'type' => StudentPreOrder::TYPE_DAY, 'date' => $date->toDateString()]);
                $order->status = StudentPreOrder::STATUS_ACTIVE;

                $unchanged = $order->exists && $order->note === $note
                    && $order->items()->pluck('quantity', 'product_id')->map(fn ($quantity) => (int) $quantity)->sortKeys()->all() === collect($items)->sortKeys()->all();

                $order->fill(['guardian_id' => $guardian->id, 'note' => $note])->save();
                self::syncItems($order, [0 => $items]);

                WeekAction::refundDate($student->id, $date);
                self::settleDay($order, $unchanged, in_array($data['pay'] ?? 'card', ['bank', 'later'], true));

                return $order;
            });

            $paid = StudentPreOrderCollection::where('student_pre_order_id', $order->id)->whereDate('date', $order->date)->exists();
            $return['success'] = true;
            $return['message'] = match (true) {
                $paid => 'Pre-order paid',
                ($data['pay'] ?? null) === 'later' => 'Pre-order saved. It is not paid yet.',
                default => 'Pre-order saved. Pay by bank card to confirm it.',
            };
            $return['data'] = $order->load('items')->setAttribute('paid', $paid);
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }

    /**
     * Save the weekly order's meals for each day, refund the paid days whose meals
     * changed, and pay the week when the parent chose to.
     *
     * @param  array<int, array<int, int>>  $plan  weekday => quantity keyed by product id
     */
    private static function saveWeekly(Account $student, Guardian $guardian, array $plan, ?string $note, string $pay): array
    {
        $order = DB::transaction(function () use ($student, $guardian, $plan, $note, $pay) {
            $order = ForDayAction::weekly($student->id);
            if ($order) {
                StudentPreOrder::query()->whereKey($order->id)->lockForUpdate()->first();
            }
            $order ??= new StudentPreOrder([
                'account_id' => $student->id,
                'type' => StudentPreOrder::TYPE_WEEKLY,
                'status' => StudentPreOrder::STATUS_ACTIVE,
            ]);

            $changed = [];
            if ($order->exists) {
                foreach (array_unique([...array_keys($plan), ...(array) $order->weekdays]) as $weekday) {
                    $before = $order->itemsForWeekday((int) $weekday)->pluck('quantity', 'product_id')->map(fn ($quantity) => (int) $quantity)->sortKeys()->all();
                    if ($before !== collect($plan[$weekday] ?? [])->sortKeys()->all()) {
                        $changed[] = (int) $weekday;
                    }
                }
            }

            $order->fill(['guardian_id' => $guardian->id, 'note' => $note, 'weekdays' => array_keys($plan)])->save();
            self::syncItems($order, $plan);
            $order->unsetRelation('items');

            if ($changed) {
                WeekAction::refundOpen($order, $changed);
            }
            if ($pay === 'card') {
                $response = (new WeekAction())->pay($order);
                if (! $response['success']) {
                    throw new Exception($response['message'], 1);
                }
            }

            return $order;
        });

        $return['success'] = true;
        $return['message'] = match ($pay) {
            'card' => 'Weekly order saved and this week is paid',
            'bank' => 'Weekly order saved. Pay by bank card to confirm this week.',
            default => 'Weekly order saved',
        };
        $return['data'] = $order->load('items');

        return $return;
    }

    /**
     * The weekly order's meals for each school day, checked against the menu: the
     * `plan` (a list of weekday + lines), or the older one list of `items` for all
     * the `weekdays`. Days without meals are left out; at least one must have some.
     *
     * @return array<int, array<int, int>> weekday => quantity keyed by product id, in school-week order
     */
    public static function plan(array $data, StudentSettings $settings): array
    {
        $rows = [];
        if (array_key_exists('plan', $data) && is_array($data['plan'])) {
            foreach ($data['plan'] as $day) {
                $weekday = (int) ($day['weekday'] ?? 0);
                if (! in_array($weekday, $settings->schoolDays, true)) {
                    throw new Exception('The canteen is closed on '.(self::WEEKDAY_NAMES[$weekday] ?? 'that day').'s.', 1);
                }
                $rows[$weekday] = array_merge($rows[$weekday] ?? [], (array) ($day['items'] ?? []));
            }
        } else {
            foreach (array_intersect($settings->schoolDays, array_map('intval', (array) ($data['weekdays'] ?? []))) as $weekday) {
                $rows[$weekday] = (array) ($data['items'] ?? []);
            }
        }

        $plan = [];
        foreach ($settings->schoolDays as $weekday) {
            $lines = collect($rows[$weekday] ?? [])->filter(fn ($row) => (int) ($row['product_id'] ?? 0) > 0 && (int) ($row['quantity'] ?? 0) > 0)->all();
            if (! $lines) {
                continue;
            }
            $plan[$weekday] = self::items($lines, $settings);
            self::assertServed(array_keys($plan[$weekday]), [$weekday]);
        }

        if (! $plan) {
            throw new Exception('Add a meal to at least one day of the weekly order.', 1);
        }

        return $plan;
    }

    /**
     * The order's lines, checked against the menu.
     *
     * @return array<int, int> quantity keyed by product id
     */
    public static function items(array $rows, StudentSettings $settings): array
    {
        $items = [];
        foreach ($rows as $row) {
            $productId = (int) ($row['product_id'] ?? 0);
            $quantity = (int) ($row['quantity'] ?? 0);
            if ($productId <= 0 || $quantity <= 0) {
                continue;
            }
            $items[$productId] = min(StudentPreOrder::MAX_QUANTITY, ($items[$productId] ?? 0) + $quantity);
        }

        if (! $items) {
            throw new Exception('Add at least one item to the order.', 1);
        }
        if (count($items) > StudentPreOrder::MAX_LINES) {
            throw new Exception('An order can have up to '.StudentPreOrder::MAX_LINES.' different items.', 1);
        }

        $onMenu = MenuAction::query($settings)->whereIn('id', array_keys($items))->pluck('id')->all();
        if (count($onMenu) !== count($items)) {
            throw new Exception('Some items are no longer on the pre-order menu. Please check the order again.', 1);
        }

        return $items;
    }

    /**
     * Every item is on the canteen menu on each of [$weekdays] (Students → Canteen Menu).
     *
     * @param  array<int, int>  $productIds
     * @param  array<int, int>  $weekdays  ISO weekdays
     */
    public static function assertServed(array $productIds, array $weekdays): void
    {
        $menus = MenuAction::menus($productIds);
        foreach ($productIds as $productId) {
            foreach ($weekdays as $weekday) {
                if (! MenuAction::servedOn($menus->get($productId), $weekday)) {
                    $name = $menus->get($productId)->product->name ?? 'This meal';

                    throw new Exception($name.' is not served on '.self::WEEKDAY_NAMES[$weekday].'s.', 1);
                }
            }
        }
    }

    /** A school day from today up to the booking horizon whose cut-off has not passed. */
    public static function openDate(string $value, StudentSettings $settings): Carbon
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            throw new Exception('Choose a valid day.', 1);
        }
        $date = Carbon::createFromFormat('Y-m-d', $value)->startOfDay();

        if (! $settings->isSchoolDay($date)) {
            throw new Exception('The canteen is closed on '.$date->format('l').'s.', 1);
        }
        if ($date->lt(today())) {
            throw new Exception('That day has already passed.', 1);
        }
        if ($settings->preOrderLocked($date)) {
            $day = match (true) {
                $date->isToday() => 'today',
                $date->isTomorrow() => 'tomorrow',
                default => $date->format('l j M'),
            };

            throw new Exception('Orders for '.$day.' closed at '.$settings->preOrderCutoffLabel().'.', 1);
        }
        if ($date->gt(today()->addDays(StudentSettings::PRE_ORDER_DAYS_AHEAD))) {
            throw new Exception('You can pre-order up to '.StudentSettings::PRE_ORDER_DAYS_AHEAD.' days ahead.', 1);
        }

        return $date;
    }

    /**
     * Pay the day: an unchanged, paid order keeps its sale; otherwise a sale already
     * taken is refunded and, unless the parent pays later (bank card next, or just
     * saving the cart), the new order is taken from the card. Throws when the card
     * cannot cover it.
     */
    private static function settleDay(StudentPreOrder $order, bool $unchanged, bool $payLater): void
    {
        $previous = StudentPreOrderCollection::where('student_pre_order_id', $order->id)->whereDate('date', $order->date)->first();
        if ($previous && $unchanged) {
            return;
        }
        if ($previous) {
            $response = (new RefundAction())->execute($previous);
            if (! $response['success']) {
                throw new Exception($response['message'], 1);
            }
        }
        if ($payLater) {
            return;
        }

        $response = (new ChargeAction())->execute($order->unsetRelation('items'), $order->date);
        if (! $response['success']) {
            throw new Exception($response['message'], 1);
        }
    }

    /**
     * Make the order's lines exactly [$days]: weekday (0 for a day order) => quantity keyed by product id.
     *
     * @param  array<int, array<int, int>>  $days
     */
    private static function syncItems(StudentPreOrder $order, array $days): void
    {
        $keep = collect($days)->flatMap(fn (array $items, int $weekday) => array_map(fn (int $productId) => $weekday.'-'.$productId, array_keys($items)));
        $order->items()->get()
            ->reject(fn ($item) => $keep->contains($item->weekday.'-'.$item->product_id))
            ->each->delete();

        foreach ($days as $weekday => $items) {
            foreach ($items as $productId => $quantity) {
                $order->items()->updateOrCreate(['weekday' => $weekday, 'product_id' => $productId], ['quantity' => $quantity, 'tenant_id' => $order->tenant_id]);
            }
        }
    }
}
