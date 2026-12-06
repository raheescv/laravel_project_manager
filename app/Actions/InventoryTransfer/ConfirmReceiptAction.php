<?php

namespace App\Actions\InventoryTransfer;

use App\Jobs\InventoryTransferNotificationJob;
use App\Models\InventoryTransfer;
use Exception;

/**
 * Second step of a stock request: the requesting branch confirms what actually
 * arrived from the supplier's approved quantities. Only now does stock move and
 * the journal post, by the received quantities. approved_quantity keeps what the
 * supplier promised; quantity becomes what was received.
 */
class ConfirmReceiptAction
{
    /**
     * @param  array<int|string, mixed>  $quantities  received quantity keyed by transfer item id; a missing line receives its full approved quantity
     * @return array{success: bool, message: string, data?: InventoryTransfer}
     */
    public function execute(int $id, array $quantities, int $userId, int $actingBranchId, ?string $note = null): array
    {
        try {
            $model = InventoryTransfer::with('items.inventory', 'items.product:id,name', 'fromBranch:id,name', 'toBranch:id,name')->find($id);
            if (! $model) {
                throw new Exception("InventoryTransfer not found with the specified ID: $id.", 1);
            }
            if (! $model->isAwaitingReceipt()) {
                throw new Exception('This stock request is not waiting for receipt.', 1);
            }
            if ((int) $model->to_branch_id !== $actingBranchId) {
                throw new Exception('Only '.($model->toBranch?->name ?? 'the requesting branch').' can confirm receipt.', 1);
            }

            $receivedTotal = 0.0;
            foreach ($model->items as $item) {
                $approved = (float) ($item->approved_quantity ?? $item->quantity);
                $value = $quantities[$item->id] ?? $approved;
                if ($value === '' || $value === null || ! is_numeric($value) || (float) $value < 0) {
                    throw new Exception($item->name.': enter a valid quantity.', 1);
                }
                $received = round((float) $value, 3);
                if ($received > $approved) {
                    throw new Exception($item->name.': the received quantity cannot be more than the approved '.round($approved, 3).'.', 1);
                }
                if ($received > 0 && $received > (float) $item->inventory?->quantity) {
                    throw new Exception($item->name.': only '.round((float) $item->inventory?->quantity, 3).' in stock at '.$model->fromBranch?->name.'.', 1);
                }
                $item->update(['approved_quantity' => $approved, 'quantity' => $received]);
                $receivedTotal += $received;
            }
            if ($receivedTotal <= 0) {
                throw new Exception('Confirm at least one item received, or reject it.', 1);
            }

            $model->update([
                'status' => 'completed',
                'received_by' => $userId,
                'received_at' => now(),
                'received_note' => $note ?: null,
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

            InventoryTransferNotificationJob::notify($model, InventoryTransferNotificationJob::EVENT_RECEIVED, $userId);

            $return['success'] = true;
            $return['message'] = 'Receipt confirmed and stock moved';
            $return['data'] = $model;
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }
}
