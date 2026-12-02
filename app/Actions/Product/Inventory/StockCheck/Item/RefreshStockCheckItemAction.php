<?php

namespace App\Actions\Product\Inventory\StockCheck\Item;

use App\Models\Inventory;
use App\Models\Scopes\AssignedBranchScope;
use App\Models\StockCheckItem;
use Exception;
use Illuminate\Support\Facades\DB;

/**
 * Re-reads one item's recorded quantity from what the branch holds right now.
 * Only a pending item on a pending stock check moves — a completed item has
 * already been reconciled into inventory at its recorded quantity.
 */
class RefreshStockCheckItemAction
{
    /**
     * @return array{success: bool, message: string, data: array<string, mixed>}
     */
    public function execute(int $stockCheckId, int $itemId): array
    {
        try {
            DB::beginTransaction();

            $item = StockCheckItem::query()
                ->with('stockCheck')
                ->where('stock_check_id', $stockCheckId)
                ->lockForUpdate()
                ->findOrFail($itemId);

            if ($item->stockCheck->status !== 'pending') {
                throw new Exception('Only a pending stock check can be refreshed');
            }
            if ($item->status !== 'pending') {
                throw new Exception('A completed item has already been reconciled');
            }

            $liveQuantity = (float) Inventory::withoutGlobalScope(AssignedBranchScope::class)
                ->where('branch_id', $item->stockCheck->branch_id)
                ->where('product_id', $item->product_id)
                ->whereNull('employee_id')
                ->sum('quantity');

            $previousQuantity = (float) $item->recorded_quantity;
            $item->update(['recorded_quantity' => $liveQuantity]);
            $item->refresh();

            DB::commit();

            $return['success'] = true;
            $return['message'] = round($previousQuantity, 2) === round($liveQuantity, 2)
                ? 'Recorded qty already matches current stock'
                : 'Recorded qty updated from '.$previousQuantity.' to '.$liveQuantity;
            $return['data'] = [
                'id' => $item->id,
                'recorded_quantity' => $item->recorded_quantity,
                'physical_quantity' => $item->physical_quantity,
                'difference' => $item->difference,
                'updated_at' => $item->updated_at,
            ];
        } catch (Exception $e) {
            DB::rollBack();

            $return['success'] = false;
            $return['message'] = 'Failed to refresh item: '.$e->getMessage();
            $return['data'] = [];
        }

        return $return;
    }
}
