<?php

namespace App\Actions\Appointment;

use App\Models\Appointment;
use Exception;

/**
 * Moves an appointment between booked (pending), confirmed, checked in
 * (arrived), in progress, finished (completed), cancelled and no response.
 * One billed on a completed sale stays finished; moving any other finished
 * one back deletes its draft sale (ReleaseSaleAction).
 * The visit times (checked_in_at, started_at) follow the status in Appointment.
 */
class UpdateStatusAction
{
    /**
     * @return array{success: bool, message: string, data?: Appointment}
     */
    public function execute(int $id, string $status, int $userId): array
    {
        try {
            if (! array_key_exists($status, appointmentStatuses())) {
                throw new Exception('Unknown appointment status.', 1);
            }
            $model = Appointment::find($id);
            if (! $model) {
                throw new Exception("Appointment not found with the specified ID: $id.", 1);
            }
            if ($model->status === 'completed' && $status !== 'completed') {
                $response = (new ReleaseSaleAction())->execute($model, $userId);
                if (! $response['success']) {
                    throw new Exception($response['message'], 1);
                }
            }

            $model->update(['status' => $status, 'updated_by' => $userId]);

            $return['success'] = true;
            $return['message'] = 'Appointment marked as '.strtolower(appointmentStatuses()[$status]).'.';
            $return['data'] = $model;
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }
}
