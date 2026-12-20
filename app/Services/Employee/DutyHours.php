<?php

namespace App\Services\Employee;

use App\Models\EmployeeDuty;
use App\Models\Holiday;
use App\Models\User;
use App\Models\WorkingDay;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * When employees can be booked, one date at a time: the salon's hours
 * (Settings → Working Day, minus Holidays) and each employee's duty from
 * Employee → Duty Roster. A one-day change wins over the weekly pattern, no
 * row means the salon's hours, and own hours are cut to the salon's hours.
 * The salon calendar shades what lies outside, and bookings there are refused.
 */
class DutyHours
{
    /**
     * The salon's days from one date to another: hours as 'H:i', null when it is
     * closed (not a working day, or a holiday, which is named).
     *
     * @return list<array{date: string, weekday: int, open: ?string, close: ?string, holiday: ?string}>
     */
    public static function days(CarbonInterface $from, CarbonInterface $to): array
    {
        $first = Carbon::parse($from->toDateString());
        $last = Carbon::parse($to->toDateString());
        $schedule = WorkingDay::schedule();
        $holidays = Holiday::datesBetween($first, $last);

        $days = [];
        for ($date = $first->copy(); $date->lte($last); $date->addDay()) {
            $iso = $date->toDateString();
            $hours = isset($holidays[$iso]) ? null : ($schedule[$date->dayOfWeek] ?? null);
            $days[] = [
                'date' => $iso,
                'weekday' => $date->dayOfWeek,
                'open' => $hours['start_time'] ?? null,
                'close' => $hours['end_time'] ?? null,
                'holiday' => $holidays[$iso] ?? null,
            ];
        }

        return $days;
    }

    /**
     * Each employee's day on each of the given days.
     *
     * @param  list<int>  $employeeIds
     * @param  list<array{date: string, weekday: int, open: ?string, close: ?string, holiday: ?string}>  $days
     * @return array<int, array<string, array<string, mixed>>> employee id → date → resolve()
     */
    public static function of(array $employeeIds, array $days): array
    {
        if (! $employeeIds || ! $days) {
            return [];
        }

        $rows = EmployeeDuty::query()
            ->whereIn('employee_id', $employeeIds)
            ->where(fn (Builder $query) => $query->whereNotNull('weekday')->orWhereBetween('date', [$days[0]['date'], end($days)['date']]))
            ->get()
            ->groupBy('employee_id');

        $result = [];
        foreach ($employeeIds as $employeeId) {
            $own = $rows->get($employeeId, collect());
            foreach ($days as $day) {
                $change = $own->first(fn (EmployeeDuty $row): bool => $row->date?->toDateString() === $day['date']);
                $pattern = $own->firstWhere('weekday', $day['weekday']);
                $duty = ($change ?? $pattern)?->toDuty() ?? EmployeeDuty::standard();
                $result[$employeeId][$day['date']] = self::resolve($day, $duty, (bool) $change);
            }
        }

        return $result;
    }

    /**
     * What one employee's day is, in minutes of the day: closed (the salon is
     * shut), off, or on from–to with an optional break [from, to]. `once` marks
     * a one-day change. Kept in step with resolve() in DutyRoster/roster.js.
     *
     * @param  array{open: ?string, close: ?string, holiday: ?string}  $day
     * @param  array{mode: string, start: ?string, end: ?string, break_start: ?string, break_end: ?string}  $duty
     * @return array{kind: string, label: string, once: bool, from?: int, to?: int, rest?: ?list<int>}
     */
    public static function resolve(array $day, array $duty, bool $once = false): array
    {
        $hours = self::hoursOf($day);
        if (! $hours) {
            return ['kind' => 'closed', 'label' => $day['holiday'] ?: 'Salon closed', 'once' => false];
        }
        if ($duty['mode'] === EmployeeDuty::OFF) {
            return ['kind' => 'off', 'label' => $once ? 'Day off' : 'Weekly off', 'once' => $once];
        }

        $own = $duty['mode'] === EmployeeDuty::OWN;
        $from = $own ? max(self::minutes($duty['start']), $hours[0]) : $hours[0];
        $to = $own ? min(self::minutes($duty['end']), $hours[1]) : $hours[1];
        if ($to <= $from) {
            return ['kind' => 'off', 'label' => 'Outside salon hours', 'once' => $once];
        }

        $rest = null;
        if ($duty['break_start'] && $duty['break_end']) {
            $rest = [max(self::minutes($duty['break_start']), $from), min(self::minutes($duty['break_end']), $to)];
            $rest = $rest[1] > $rest[0] ? $rest : null;
        }

        return ['kind' => 'on', 'label' => $own ? 'Own hours' : 'Salon hours', 'once' => $once, 'from' => $from, 'to' => $to, 'rest' => $rest];
    }

    /**
     * Why services cannot take place when they are planned because someone is
     * not on duty then, as a sentence, or null.
     *
     * @param  list<array<string, mixed>>  $items  each with employee_id, start_time and end_time
     */
    public static function refusal(array $items): ?string
    {
        if (! $items) {
            return null;
        }

        $starts = array_map(fn (array $item): Carbon => Carbon::parse($item['start_time']), $items);
        $days = self::days(min($starts), max($starts));
        $byDate = array_column($days, null, 'date');
        $states = self::of(array_values(array_unique(array_map(fn (array $item): int => (int) $item['employee_id'], $items))), $days);

        foreach ($items as $index => $item) {
            $start = $starts[$index];
            $date = $start->toDateString();
            $from = $start->hour * 60 + $start->minute;
            $to = $from + (int) $start->diffInMinutes(Carbon::parse($item['end_time']));
            $state = $states[(int) $item['employee_id']][$date];
            $why = self::whyNot($state, $byDate[$date], $from, $to);
            if ($why) {
                $name = User::query()->whereKey($item['employee_id'])->value('name') ?? 'The staff member';

                return sprintf($why, $name, $start->format('D j M'));
            }
        }

        return null;
    }

    /**
     * Why a day's state leaves no room from one minute to another, with %1$s
     * for the employee's name and %2$s for the date, or null.
     *
     * @param  array<string, mixed>  $state  as resolve() gives it
     * @param  array{holiday: ?string}  $day
     */
    private static function whyNot(array $state, array $day, int $from, int $to): ?string
    {
        if ($state['kind'] === 'closed') {
            return 'The salon is closed on %2$s'.($day['holiday'] ? ' ('.$day['holiday'].').' : '.');
        }
        if ($state['kind'] === 'off') {
            return '%1$s is off on %2$s.';
        }
        if ($from < $state['from'] || $to > $state['to']) {
            return sprintf('%%1$s works %s – %s on %%2$s.', self::clock($state['from']), self::clock($state['to']));
        }
        if ($state['rest'] && $from < $state['rest'][1] && $to > $state['rest'][0]) {
            return sprintf('%%1$s is on a break %s – %s on %%2$s.', self::clock($state['rest'][0]), self::clock($state['rest'][1]));
        }

        return null;
    }

    /**
     * Opening and closing minutes, or null when the salon is closed; a closing
     * time at or before the opening one means midnight.
     *
     * @param  array{open: ?string, close: ?string}  $day
     * @return ?array{0: int, 1: int}
     */
    private static function hoursOf(array $day): ?array
    {
        if (! $day['open'] || ! $day['close']) {
            return null;
        }
        $open = self::minutes($day['open']);
        $close = self::minutes($day['close']);

        return [$open, $close > $open ? $close : 1440];
    }

    private static function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', substr($time, 0, 5)));

        return $hours * 60 + $minutes;
    }

    private static function clock(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60) % 24, $minutes % 60);
    }
}
