<?php

namespace App\Actions\V1\Appointment;

use App\Http\Requests\V1\Appointment\CalendarRequest;
use App\Models\Branch;
use App\Services\Appointment\CalendarService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Everything the app's calendar draws for a day, a week or a month: who is looking and
 * what they may do, the staff columns, the appointments, the busy days of the
 * month, and the salon's hours with each employee's duty (CalendarService::availability).
 * A staff-scoped employee gets only their own column, without phone numbers or
 * prices (see CalendarService).
 */
class CalendarAction
{
    /** A month view's grid: six weeks, the month and the days around it. */
    public const MAX_DAYS = 42;

    /**
     * @return array<string, mixed>
     */
    public function execute(CalendarRequest $request): array
    {
        $from = Carbon::parse($request->validated('from'));
        $to = Carbon::parse($request->validated('to'));
        if ($from->diffInDays($to) > self::MAX_DAYS - 1) {
            throw ValidationException::withMessages(['to' => 'Show at most six weeks at a time.']);
        }
        $month = $request->filled('month') ? Carbon::parse($request->validated('month').'-01') : $from;

        $user = $request->user();
        $calendar = CalendarService::forOperatingBranch($user, $request->input('branch_id'));
        $staffScoped = $calendar->staffScoped();

        return [
            'today' => now()->toDateString(),
            'now' => now()->format('Y-m-d H:i'),
            'branch' => ['id' => $calendar->branchId, 'name' => Branch::query()->whereKey($calendar->branchId)->value('name')],
            'viewer' => ['id' => $user->id, 'name' => $user->name, 'staff' => $staffScoped],
            'can' => [
                'create' => $user->can('appointment.create'),
                'edit' => $user->can('appointment.edit'),
                'delete' => $user->can('appointment.delete'),
            ],
            'staff' => $staff = $calendar->staff(),
            'appointments' => $calendar->appointments($from, $to),
            'busy_days' => $calendar->busyDays($month),
            ...$calendar->availability($from, $to, array_column($staff, 'id')),
        ];
    }
}
