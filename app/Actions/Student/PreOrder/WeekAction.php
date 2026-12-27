<?php

namespace App\Actions\Student\PreOrder;

use App\Actions\Student\GetBalanceAction;
use App\Models\Account;
use App\Models\StudentPreOrder;
use App\Models\StudentPreOrderCollection;
use App\Support\Student\StudentSettings;
use Exception;
use Illuminate\Support\Carbon;

/**
 * Paying a weekly order a week ahead.
 *
 * The week is seven days from the first school day whose orders are still open.
 * Its days are the dates in it the weekly order serves: the order is active, the
 * weekday has meals, and the date has no day order or skip of its own. A parent
 * can pay all of them at once (pay()); a day left unpaid is still taken from the
 * card when its orders close (ChargeDueAction::forDate), as before.
 *
 * A paid day is given back to the card when its meals change, when a day order or
 * a skip takes it over, or when the weekly order is paused or removed, but only
 * while its orders are still open. The caller owns the transaction.
 */
class WeekAction
{
    /**
     * The week a parent can pay now, or null when no school day is still open.
     *
     * @return array{from: Carbon, to: Carbon}|null
     */
    public static function window(): ?array
    {
        $settings = StudentSettings::current();
        $last = today()->addDays(StudentSettings::PRE_ORDER_DAYS_AHEAD);
        for ($date = today(); $date->lte($last); $date = $date->copy()->addDay()) {
            if ($settings->isSchoolDay($date) && ! $settings->preOrderLocked($date)) {
                return ['from' => $date, 'to' => $date->copy()->addDays(6)->min($last)];
            }
        }

        return null;
    }

    /**
     * The days of this week the weekly order serves, with what each costs and whether it is paid.
     *
     * @return list<array{date: Carbon, amount: float, paid: bool}>
     */
    public static function days(StudentPreOrder $weekly): array
    {
        $window = self::window();
        if (! $window || ! $weekly->isWeekly() || $weekly->status !== StudentPreOrder::STATUS_ACTIVE) {
            return [];
        }

        $settings = StudentSettings::current();
        $ownDays = StudentPreOrder::query()
            ->where('account_id', $weekly->account_id)
            ->where('type', StudentPreOrder::TYPE_DAY)
            ->whereIn('status', [StudentPreOrder::STATUS_ACTIVE, StudentPreOrder::STATUS_SKIPPED])
            ->whereBetween('date', [$window['from']->toDateString(), $window['to']->toDateString()])
            ->pluck('date')
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->all();
        $paid = StudentPreOrderCollection::query()
            ->where('student_pre_order_id', $weekly->id)
            ->whereBetween('date', [$window['from']->toDateString(), $window['to']->toDateString()])
            ->pluck('date')
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->all();

        $days = [];
        for ($date = $window['from']->copy(); $date->lte($window['to']); $date = $date->copy()->addDay()) {
            if (! $settings->isSchoolDay($date) || $settings->preOrderLocked($date) || in_array($date->toDateString(), $ownDays, true)) {
                continue;
            }
            if ($weekly->itemsOn($date)->isEmpty()) {
                continue;
            }
            $days[] = [
                'date' => $date->copy(),
                'amount' => ChargeAction::amountFor($weekly, $date),
                'paid' => in_array($date->toDateString(), $paid, true),
            ];
        }

        return $days;
    }

    /** What is left to pay for this week. */
    public static function due(StudentPreOrder $weekly): float
    {
        return round(collect(self::days($weekly))->reject(fn (array $day) => $day['paid'])->sum('amount'), 2);
    }

    /**
     * Pay every unpaid day of this week from the card, all or nothing. [$funded]: a
     * bank card payment of the week just landed on the card (QPay\SettleAction).
     */
    public function pay(StudentPreOrder $weekly, bool $funded = false, ?int $userId = null): array
    {
        try {
            $unpaid = collect(self::days($weekly))->reject(fn (array $day) => $day['paid'])->values();
            $total = round($unpaid->sum('amount'), 2);

            if (! $funded && $unpaid->isNotEmpty() && (new GetBalanceAction())->execute($weekly->account_id) + 0.001 < $total) {
                $name = Account::query()->whereKey($weekly->account_id)->value('name');

                throw new Exception("There isn't enough on {$name}'s card for this week (".number_format($total, 2).'). Please top up, or pay by bank card.', 1);
            }

            foreach ($unpaid as $day) {
                $response = (new ChargeAction())->execute($weekly, $day['date'], $userId, $funded);
                if (! $response['success']) {
                    throw new Exception($response['message'], 1);
                }
            }

            $return['success'] = true;
            $return['message'] = $unpaid->isEmpty() ? 'This week is already paid' : 'This week is paid';
            $return['data'] = ['days' => $unpaid->count(), 'total' => $total];
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }

    /**
     * Give back the paid days of [$weekly] whose orders are still open, only those
     * on [$weekdays] when given. Throws when a refund fails.
     *
     * @param  array<int, int>|null  $weekdays  ISO weekdays
     * @return int the days refunded
     */
    public static function refundOpen(StudentPreOrder $weekly, ?array $weekdays = null): int
    {
        $settings = StudentSettings::current();
        $collections = StudentPreOrderCollection::query()
            ->where('student_pre_order_id', $weekly->id)
            ->whereDate('date', '>=', today()->toDateString())
            ->get()
            ->filter(fn (StudentPreOrderCollection $collection) => ! $settings->preOrderLocked($collection->date)
                && ($weekdays === null || in_array($collection->date->dayOfWeekIso, $weekdays, true)));

        foreach ($collections as $collection) {
            self::refund($collection);
        }

        return $collections->count();
    }

    /** A paid weekly day that a day order or a skip takes over goes back on the card first. */
    public static function refundDate(int $accountId, Carbon $date): void
    {
        $weekly = ForDayAction::weekly($accountId);
        $collection = $weekly
            ? StudentPreOrderCollection::query()->where('student_pre_order_id', $weekly->id)->whereDate('date', $date->toDateString())->first()
            : null;

        if ($collection) {
            self::refund($collection);
        }
    }

    private static function refund(StudentPreOrderCollection $collection): void
    {
        $response = (new RefundAction())->execute($collection);
        if (! $response['success']) {
            throw new Exception($response['message'], 1);
        }
    }
}
