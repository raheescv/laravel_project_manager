<?php

namespace App\Actions\Product\Inventory\StockCheck\Item;

use App\Models\Inventory;
use App\Models\Product;
use App\Models\Scopes\AssignedBranchScope;
use App\Models\StockCheckItem;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Corrects a counted product's cost, MRP or barcode straight from the stock
 * check. Cost / MRP / barcode live on the product, so the change is global:
 * a new barcode is copied onto every inventory row of the product (as the
 * product form does), and a new cost onto the stock check branch's own rows
 * so the stock valuation of the counted branch follows.
 */
class UpdateStockCheckItemProductAction
{
    /**
     * @param  array{cost?: float|int|string, mrp?: float|int|string, barcode_number?: string}  $data
     * @return array{success: bool, message: string, data: array<string, mixed>}
     */
    public function execute(int $stockCheckId, int $itemId, array $data, int $userId): array
    {
        try {
            DB::beginTransaction();

            $item = StockCheckItem::query()
                ->with('stockCheck')
                ->where('stock_check_id', $stockCheckId)
                ->findOrFail($itemId);

            $product = Product::query()->findOrFail($item->product_id);

            $changes = array_intersect_key($data, array_flip(['cost', 'mrp', 'barcode_number']));
            if ($changes === []) {
                throw new Exception('Nothing to update');
            }

            if (array_key_exists('barcode_number', $changes)) {
                $changes['barcode_number'] = trim((string) $changes['barcode_number']);
            }

            validationHelper([
                'cost' => ['sometimes', 'required', 'numeric', 'min:0'],
                'mrp' => ['sometimes', 'required', 'numeric', 'min:0'],
                'barcode_number' => [
                    'sometimes',
                    'required',
                    'max:255',
                    Rule::unique('products')
                        ->where('tenant_id', $product->tenant_id)
                        ->whereNull('deleted_at')
                        ->ignore($product->id),
                ],
            ], $changes);

            $product->update($changes + ['updated_by' => $userId]);

            if ($product->wasChanged('barcode_number')) {
                $product->inventories()->get()->each(fn (Inventory $inventory) => $inventory->update([
                    'barcode_number' => $product->barcode_number,
                    'updated_by' => $userId,
                ]));
            }

            if ($product->wasChanged('cost')) {
                Inventory::withoutGlobalScope(AssignedBranchScope::class)
                    ->where('product_id', $product->id)
                    ->where('branch_id', $item->stockCheck->branch_id)
                    ->get()
                    ->each(fn (Inventory $inventory) => $inventory->update([
                        'cost' => $product->cost,
                        'updated_by' => $userId,
                    ]));
            }

            DB::commit();

            $product->refresh();

            $return['success'] = true;
            $return['message'] = 'Product details updated';
            $return['data'] = [
                'id' => $item->id,
                'product_id' => $product->id,
                'cost' => $product->cost,
                'mrp' => $product->mrp,
                'barcode_number' => $product->barcode_number,
                'barcode' => $product->barcode,
            ];
        } catch (Exception $e) {
            DB::rollBack();

            $return['success'] = false;
            $return['message'] = 'Failed to update product: '.$e->getMessage();
            $return['data'] = [];
        }

        return $return;
    }
}
