<?php

namespace App\Actions\InventoryTransfer;

use App\Jobs\InventoryTransferNotificationJob;
use App\Models\InventoryTransfer;
use Exception;

/**
 * The approving branch's answer to a requested transfer.
 *
 * - Transfer (send): the receiver confirms what actually arrived; the transfer
 *   completes and stock moves by those quantities.
 * - Stock request: the supplier sets what it will deliver; the request becomes
 *   "dispatched" and waits for the requesting branch to confirm receipt
 *   (ConfirmReceiptAction) — no stock moves yet.
 *
 * Each line keeps the asked-for quantity in requested_quantity; quantity becomes
 * the approved one. A line approved at zero moves nothing.
 */
class ApproveAction
{
    /**
     * @param  array<int|string, mixed>  $quantities  approved quantity keyed by transfer item id; a missing line approves its full request
     * @return array{success: bool, message: string, data?: InventoryTransfer}
     */
    public function execute(int $id, array $quantities, int $userId, int $actingBranchId, ?string $note = null): array
    {
        try {
            $model = InventoryTransfer::with('items.inventory', 'items.product:id,name', 'fromBranch:id,name', 'toBranch:id,name')->find($id);
            if (! $model) {
                throw new Exception("InventoryTransfer not found with the specified ID: $id.", 1);
            }
            if (! $model->isAwaitingApproval()) {
                throw new Exception('This transfer is not waiting for approval.', 1);
            }
            if ($model->approvingBranchId() !== $actingBranchId) {
                $branch = $model->isStockRequest() ? $model->fromBranch?->name : $model->toBranch?->name;
                throw new Exception('Only '.($branch ?? 'the other branch').' can approve this transfer.', 1);
            }

            $approvedTotal = 0.0;
            foreach ($model->items as $item) {
                $requested = (float) ($item->requested_quantity ?? $item->quantity);
                $value = $quantities[$item->id] ?? $requested;
                if ($value === '' || $value === null || ! is_numeric($value) || (float) $value < 0) {
                    throw new Exception($item->name.': enter a valid quantity.', 1);
                }
                $approved = round((float) $value, 3);
                if ($approved > $requested) {
                    throw new Exception($item->name.': the approved quantity cannot be more than the requested '.round($requested, 3).'.', 1);
                }
                if ($approved > 0 && $approved > (float) $item->inventory?->quantity) {
                    throw new Exception($item->name.': only '.round((float) $item->inventory?->quantity, 3).' in stock at '.$model->fromBranch?->name.'.', 1);
                }
                $item->update([
                    'requested_quantity' => $requested,
                    'approved_quantity' => $model->isStockRequest() ? $approved : null,
                    'quantity' => $approved,
                ]);
                $approvedTotal += $approved;
            }
            if ($approvedTotal <= 0) {
                throw new Exception('Approve at least one item, or reject the request.', 1);
            }

            if ($model->isStockRequest()) {
                $model->update([
                    'status' => 'dispatched',
                    'approved_by' => $userId,
                    'approved_at' => now(),
                    'response_note' => $note ?: null,
                    'updated_by' => $userId,
                ]);
                InventoryTransferNotificationJob::notify($model, InventoryTransferNotificationJob::EVENT_DISPATCHED, $userId);

                return [
                    'success' => true,
                    'message' => 'Approved. '.$model->toBranch?->name.' will confirm the quantity received before stock moves.',
                    'data' => $model,
                ];
            }

            $model->update([
                'status' => 'completed',
                'approved_by' => $userId,
                'approved_at' => now(),
                'response_note' => $note ?: null,
                'updated_by' => $userId,
            ]);
            $model->load('items.inventory');

            $response = (new StockUpdateAction())->execute($model, $userId);
            if (! $response['success']) {
                throw new Exception($response['message'], 1);
            }

            $response = (new JournalEntryAction())->execute($model, $userId);
            if (! $response['success']) {
                throw new Exception($response['message'], 1);
            }

            InventoryTransferNotificationJob::notify($model, InventoryTransferNotificationJob::EVENT_APPROVED, $userId);

            $return['success'] = true;
            $return['message'] = 'Transfer approved and stock moved';
            $return['data'] = $model;
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }
}
