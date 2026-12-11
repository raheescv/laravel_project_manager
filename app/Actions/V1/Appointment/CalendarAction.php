<?php

namespace App\Actions\V1\Appointment;

use App\Http\Requests\V1\Appointment\CalendarRequest;
use App\Models\Branch;
use App\Services\Appointment\CalendarService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Everything the app's calendar draws for one or more days: who is looking and
 * what they may do, the staff columns, the appointments, and the busy days of
 * the month. A staff-scoped employee gets only their own column, without phone
 * numbers or prices (see CalendarService).
 */
class CalendarAction
{
    /**
     * @return array<string, mixed>
     */
    public function execute(CalendarRequest $request): array
    {
        $from = Carbon::parse($request->validated('from'));
        $to = Carbon::parse($request->validated('to'));
        if ($from->diffInDays($to) > 6) {
            throw ValidationException::withMessages(['to' => 'Show at most one week at a time.']);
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
            ],
            'staff' => $calendar->staff(),
            'appointments' => $calendar->appointments($from, $to),
            'busy_days' => $calendar->busyDays($month),
        ];
    }
}
