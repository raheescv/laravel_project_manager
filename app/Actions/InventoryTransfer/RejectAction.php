<?php

namespace App\Actions\InventoryTransfer;

use App\Jobs\InventoryTransferNotificationJob;
use App\Models\InventoryTransfer;
use Exception;

/**
 * The branch whose turn it is turns a transfer down: the approver of a request,
 * or the requesting branch refusing a dispatched stock request at receipt. No
 * stock moves; the other branch is told, with the reason when one is given.
 */
class RejectAction
{
    /**
     * @return array{success: bool, message: string, data?: InventoryTransfer}
     */
    public function execute(int $id, int $userId, int $actingBranchId, ?string $note = null): array
    {
        try {
            $model = InventoryTransfer::find($id);
            if (! $model) {
                throw new Exception("InventoryTransfer not found with the specified ID: $id.", 1);
            }
            if (! $model->isAwaitingApproval() && ! $model->isAwaitingReceipt()) {
                throw new Exception('This transfer is not waiting for approval.', 1);
            }
            if ($model->actingBranchId() !== $actingBranchId) {
                throw new Exception('This transfer is waiting on the other branch.', 1);
            }
            $atReceipt = $model->isAwaitingReceipt();

            $model->update([
                'status' => 'rejected',
                'rejected_by' => $userId,
                'rejected_at' => now(),
                $atReceipt ? 'received_note' : 'response_note' => $note ?: null,
                'updated_by' => $userId,
            ]);

            InventoryTransferNotificationJob::notify($model, $atReceipt ? InventoryTransferNotificationJob::EVENT_RECEIPT_REJECTED : InventoryTransferNotificationJob::EVENT_REJECTED, $userId);

            $return['success'] = true;
            $return['message'] = 'Transfer rejected';
            $return['data'] = $model;
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }
}
