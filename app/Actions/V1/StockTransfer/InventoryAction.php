<?php

namespace App\Actions\V1\StockTransfer;

use App\Models\Inventory;
use App\Models\Scopes\AssignedBranchScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Products the app can add to a transfer: the branch-level stock rows of the
 * branch the stock leaves (`source_branch_id`). That branch may be one the user
 * is not assigned to (a stock request), so the assigned-branch scope is lifted;
 * the tenant scope still applies. `barcode` looks up one exact row (scanner);
 * otherwise `search` matches name, code, barcode or batch.
 */
class InventoryAction
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function execute(Request $request): array
    {
        $sourceBranchId = (int) $request->input('source_branch_id');
        $barcode = trim((string) $request->input('barcode'));
        $search = trim((string) $request->input('search'));

        return Inventory::query()
            ->withoutGlobalScope(AssignedBranchScope::class)
            ->select('inventories.*')
            ->join('products', 'products.id', '=', 'inventories.product_id')
            ->with('product:id,name,code,thumbnail')
            ->where('inventories.branch_id', $sourceBranchId)
            ->whereNull('inventories.employee_id')
            ->where('products.type', 'product')
            ->when($barcode !== '', fn (Builder $query) => $query->where('inventories.barcode', $barcode))
            ->when($barcode === '' && $search !== '', fn (Builder $query) => $query->where(function (Builder $q) use ($search): void {
                $q->where('products.name', 'like', "%{$search}%")
                    ->orWhere('products.code', 'like', "%{$search}%")
                    ->orWhere('inventories.barcode', 'like', "%{$search}%")
                    ->orWhere('inventories.batch', 'like', "%{$search}%");
            }))
            ->orderBy('products.name')
            ->limit($barcode !== '' ? 1 : 40)
            ->get()
            ->map(fn (Inventory $inventory): array => [
                'inventory_id' => (int) $inventory->id,
                'product_id' => (int) $inventory->product_id,
                'name' => $inventory->product?->name,
                'code' => $inventory->product?->code,
                'thumbnail' => $inventory->product?->thumbnail,
                'barcode' => $inventory->barcode,
                'batch' => $inventory->batch,
                'stock' => round((float) $inventory->quantity, 3),
            ])
            ->all();
    }
}
