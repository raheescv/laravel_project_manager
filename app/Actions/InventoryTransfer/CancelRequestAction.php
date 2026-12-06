<?php

namespace App\Actions\InventoryTransfer;

use App\Jobs\InventoryTransferNotificationJob;
use App\Models\InventoryTransfer;
use Exception;

/**
 * The branch that raised a request withdraws it before it is answered. No stock
 * moves; the approving branch is told it no longer has to act.
 */
class CancelRequestAction
{
    /**
     * @return array{success: bool, message: string, data?: InventoryTransfer}
     */
    public function execute(int $id, int $userId, int $actingBranchId): array
    {
        try {
            $model = InventoryTransfer::find($id);
            if (! $model) {
                throw new Exception("InventoryTransfer not found with the specified ID: $id.", 1);
            }
            if (! $model->isAwaitingApproval()) {
                throw new Exception('Only a request waiting for approval can be cancelled.', 1);
            }
            if ($model->initiatingBranchId() !== $actingBranchId) {
                throw new Exception('Only the branch that sent the request can cancel it.', 1);
            }

            $model->update(['status' => 'cancelled', 'updated_by' => $userId]);

            InventoryTransferNotificationJob::notify($model, InventoryTransferNotificationJob::EVENT_CANCELLED, $userId);

            $return['success'] = true;
            $return['message'] = 'Request cancelled';
            $return['data'] = $model;
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }
}
