<?php

namespace App\Actions\Product\Inventory\StockCheck\Item;

use App\Models\Inventory;
use App\Models\Scopes\AssignedBranchScope;
use App\Models\StockCheck;
use App\Models\StockCheckItem;
use Exception;

class ScanBarcodeAction
{
    public function execute(int $stockCheckId, string $barcode): array
    {
        try {
            $stockCheck = StockCheck::findOrFail($stockCheckId);

            // Find inventory by barcode
            $inventory = Inventory::withoutGlobalScope(AssignedBranchScope::class)
                ->where('barcode', $barcode)
                ->where('branch_id', $stockCheck->branch_id)
                ->whereNull('employee_id')
                ->first();

            if (! $inventory) {
                throw new Exception('Barcode not found in branch inventory');
            }

            // Find matching StockCheckItem
            $item = StockCheckItem::where('stock_check_id', $stockCheckId)
                ->where('inventory_id', $inventory->id)
                ->where('product_id', $inventory->product_id)
                ->first();

            if (! $item) {
                throw new Exception("Barcode {$barcode} is not part of this stock check (stock added after the check was created)");
            }

            // Increment physical_quantity
            $item->increment('physical_quantity', 1);
            $item->refresh()->load('product:id,name,code');

            $return['success'] = true;
            $return['message'] = 'Barcode scanned successfully';
            $return['data'] = $item->toArray();
        } catch (Exception $e) {
            $return['success'] = false;
            $return['message'] = 'Failed to scan barcode: '.$e->getMessage();
            $return['data'] = [];
        }

        return $return;
    }
}
