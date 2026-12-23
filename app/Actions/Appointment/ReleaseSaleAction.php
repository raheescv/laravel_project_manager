<?php

namespace App\Actions\Appointment;

use App\Actions\Sale\DeleteAction as SaleDeleteAction;
use App\Models\Appointment;
use Exception;

/**
 * Lets go of the sale of a finished appointment that is moving back to an
 * earlier status: a draft checkout is deleted, and a deleted or cancelled sale
 * is only unlinked. A billed appointment (completed sale) is refused, as its
 * sale would be left behind for a visit that has not finished.
 */
class ReleaseSaleAction
{
    /**
     * @return array{success: bool, message: string, data?: Appointment}
     */
    public function execute(Appointment $appointment, int $userId): array
    {
        try {
            if ($appointment->isBilled()) {
                throw new Exception("This appointment was billed on sale {$appointment->sale->invoice_no}, so it stays finished. Delete that sale first to move it back.", 1);
            }
            if ($appointment->sale?->status === 'draft') {
                $response = (new SaleDeleteAction())->execute($appointment->sale_id, $userId);
                if (! $response['success']) {
                    throw new Exception($response['message'], 1);
                }
            }
            if ($appointment->sale_id) {
                $appointment->update(['sale_id' => null, 'updated_by' => $userId]);
                $appointment->unsetRelation('sale');
            }

            $return = ['success' => true, 'message' => 'Sale released.', 'data' => $appointment];
        } catch (Exception $th) {
            $return = ['success' => false, 'message' => $th->getMessage()];
        }

        return $return;
    }
}
