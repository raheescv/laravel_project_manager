<?php

namespace App\Actions\V1\Appointment;

use App\Actions\Appointment\UpdateAction as AppointmentUpdateAction;
use App\Actions\V1\Customer\ResolveAction as ResolveCustomerAction;
use App\Http\Requests\V1\Appointment\UpdateRequest;
use App\Models\Appointment;
use App\Services\Appointment\CalendarService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Rewrites a booked appointment from the app (client, day, services with who
 * does each and when), through the web calendar's rules and
 * Appointment\UpdateAction. Not for a staff-scoped employee, as on the web.
 */
class UpdateAction
{
    /**
     * @return array{appointment: array<string, mixed>, message: string}
     */
    public function execute(int $id, UpdateRequest $request): array
    {
        $user = $request->user();
        $calendar = CalendarService::forOperatingBranch($user, $request->input('branch_id'));
        if ($calendar->staffScoped()) {
            throw new RuntimeException('You can only change the status of your appointments, or add services to them.');
        }
        $appointment = Appointment::query()->with('items')->findOrFail($id);
        $data = $request->validated();

        return DB::transaction(function () use ($appointment, $calendar, $data, $user): array {
            $data['account_id'] = $data['account_id']
                ?? (new ResolveCustomerAction())->execute((string) $data['customer_name'], $data['customer_mobile'] ?? null)->id;

            $response = (new AppointmentUpdateAction())->execute($calendar->editedPayload($appointment, $data), $appointment->id, $user->id);
            if (! $response['success']) {
                throw new RuntimeException($response['message']);
            }

            return ['appointment' => $calendar->presentById($appointment->id), 'message' => 'Appointment updated.'];
        });
    }
}
