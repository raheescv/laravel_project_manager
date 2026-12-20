<?php

namespace App\Actions\Employee\Duty;

use App\Models\AppointmentItem;
use App\Models\EmployeeDuty;
use App\Services\Appointment\CalendarService;
use Carbon\CarbonPeriod;
use Exception;
use Illuminate\Database\Eloquent\Builder;

/**
 * Marks an employee off from one date to another, as one-day changes on
 * Employee → Duty Roster, or removes those days' changes so the weekly
 * pattern applies again. Bookings already on those days are kept: the answer
 * counts them, for the caller to say they need moving. The caller owns the
 * transaction.
 */
class MarkOffAction
{
    /** The most days marked in one go. */
    public const MAX_DAYS = 62;

    /**
     * @param  array{employee_id: int|string, from: string, to: string, off: bool|int|string}  $data
     * @param  list<int>  $staffIds  the employees this roster may change (the branch's staff)
     * @return array{success: bool, message: string, data?: array{days: int, bookings: int}}
     */
    public function execute(array $data, array $staffIds, int $userId): array
    {
        try {
            $employeeId = (int) $data['employee_id'];
            if (! in_array($employeeId, $staffIds, true)) {
                throw new Exception('That employee is not on this branch\'s roster.', 1);
            }
            $off = filter_var($data['off'], FILTER_VALIDATE_BOOLEAN);
            $days = CarbonPeriod::create($data['from'], $data['to']);

            foreach ($days as $day) {
                $row = EmployeeDuty::query()->where('employee_id', $employeeId)->whereDate('date', $day)->first();
                if (! $off) {
                    $row?->delete();

                    continue;
                }
                ($row ?? new EmployeeDuty(['employee_id' => $employeeId, 'date' => $day->toDateString(), 'created_by' => $userId]))
                    ->fill([...array_fill_keys(['start_time', 'end_time', 'break_start', 'break_end'], null), 'mode' => EmployeeDuty::OFF, 'updated_by' => $userId])
                    ->save();
            }

            $bookings = $off ? AppointmentItem::query()
                ->where('employee_id', $employeeId)
                ->whereBetween('start_time', [$data['from'].' 00:00:00', $data['to'].' 23:59:59'])
                ->whereHas('appointment', fn (Builder $query) => $query->whereNotIn('status', [...CalendarService::RELEASED_STATUSES, 'completed']))
                ->distinct()
                ->count('appointment_id') : 0;
            $count = $days->count();

            $return = [
                'success' => true,
                'message' => $off ? ($count === 1 ? 'Marked off for the day.' : "Marked off for {$count} days.") : 'Back on duty.',
                'data' => ['days' => $count, 'bookings' => $bookings],
            ];
        } catch (\Throwable $th) {
            $return = ['success' => false, 'message' => $th->getMessage()];
        }

        return $return;
    }
}
