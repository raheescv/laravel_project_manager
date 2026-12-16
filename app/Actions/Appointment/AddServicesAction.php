<?php

namespace App\Actions\Appointment;

use App\Models\Appointment;
use App\Services\Appointment\CalendarService;
use App\Services\Appointment\ServiceTimes;
use Exception;

/**
 * Adds services to a booked appointment, each at its own time, and stretches
 * the appointment so it runs from its first service to its last.
 */
class AddServicesAction
{
    /**
     * @param  list<array{service_id: int, employee_id: int, start_time: string, end_time: string}>  $items
     * @return array{success: bool, message: string, data?: Appointment}
     */
    public function execute(int $id, array $items, int $userId): array
    {
        try {
            $model = Appointment::find($id);
            if (! $model) {
                throw new Exception("Appointment not found with the specified ID: $id.", 1);
            }
            if (in_array($model->status, ['completed', ...CalendarService::RELEASED_STATUSES], true)) {
                throw new Exception('Services can only be added to a booked or confirmed appointment.', 1);
            }

            foreach ($items as $item) {
                $response = (new Item\CreateAction())->execute([
                    'appointment_id' => $model->id,
                    'service_id' => $item['service_id'],
                    'employee_id' => $item['employee_id'],
                    'start_time' => $item['start_time'],
                    'end_time' => $item['end_time'],
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]);
                if (! $response['success']) {
                    throw new Exception($response['message'], 1);
                }
            }

            [$start, $end] = ServiceTimes::window($model->items()->get());
            $model->update([
                'start_time' => $start,
                'end_time' => $end,
                'updated_by' => $userId,
            ]);

            $return['success'] = true;
            $return['message'] = count($items) === 1 ? 'Service added to the appointment.' : count($items).' services added to the appointment.';
            $return['data'] = $model;
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }
}
