<?php

namespace App\Actions\V1\Appointment;

use App\Actions\Appointment\UpdateStatusAction as AppointmentUpdateStatusAction;
use App\Http\Requests\V1\Appointment\UpdateStatusRequest;
use App\Models\Appointment;
use App\Services\Appointment\CalendarService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Booked → confirmed → finished (or cancelled / no response) from the app,
 * through the web Appointment\UpdateStatusAction.
 */
class UpdateStatusAction
{
    /**
     * @return array{appointment: array<string, mixed>, message: string}
     */
    public function execute(int $id, UpdateStatusRequest $request): array
    {
        $user = $request->user();
        $calendar = CalendarService::forOperatingBranch($user, $request->input('branch_id'));
        $appointment = Appointment::query()->visibleTo($user)->findOrFail($id);

        return DB::transaction(function () use ($appointment, $calendar, $request, $user): array {
            $response = (new AppointmentUpdateStatusAction())->execute($appointment->id, (string) $request->validated('status'), $user->id);
            if (! $response['success']) {
                throw new RuntimeException($response['message']);
            }

            return ['appointment' => $calendar->presentById($appointment->id), 'message' => $response['message']];
        });
    }
}
