<?php

namespace App\Actions\Appointment;

use App\Models\Appointment;
use Exception;

/**
 * Moves an appointment between booked (pending), confirmed, checked in
 * (arrived), in progress, finished (completed), cancelled and no response.
 * One that was checked out into a sale stays finished.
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
            if ($model->sale_id && $status !== 'completed') {
                throw new Exception('This appointment was checked out into a sale, so it stays finished.', 1);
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
