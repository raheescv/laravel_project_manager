<?php

namespace App\Actions\V1\Appointment;

use App\Actions\Appointment\AddServicesAction as AppointmentAddServicesAction;
use App\Http\Requests\V1\Appointment\AddServicesRequest;
use App\Models\Appointment;
use App\Services\Appointment\CalendarService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * More services on an existing appointment from the app, through the web
 * calendar's rules and Appointment\AddServicesAction: the appointment runs
 * longer by their durations, if everyone involved is free that long.
 */
class AddServicesAction
{
    /**
     * @return array{appointment: array<string, mixed>, message: string}
     */
    public function execute(int $id, AddServicesRequest $request): array
    {
        $user = $request->user();
        $calendar = CalendarService::forOperatingBranch($user, $request->input('branch_id'));
        $appointment = Appointment::query()->visibleTo($user)->with('items:id,appointment_id,employee_id')->findOrFail($id);

        return DB::transaction(function () use ($appointment, $calendar, $request, $user): array {
            $response = (new AppointmentAddServicesAction())->execute($appointment->id, $calendar->addedServices($appointment, $request->validated('items')), $user->id);
            if (! $response['success']) {
                throw new RuntimeException($response['message']);
            }

            return ['appointment' => $calendar->presentById($appointment->id), 'message' => $response['message']];
        });
    }
}
