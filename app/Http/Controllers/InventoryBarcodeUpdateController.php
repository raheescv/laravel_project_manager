<?php

namespace App\Http\Controllers;

use App\Actions\Product\Inventory\SaveBarcodeUpdateAction;
use App\Http\Requests\GenerateBarcodesRequest;
use App\Http\Requests\LookupBarcodeUpdateItemsRequest;
use App\Http\Requests\SaveBarcodeUpdateRequest;
use App\Http\Requests\SyncInventoryListRequest;
use App\Models\Inventory;
use App\Models\Scopes\AssignedBranchScope;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InventoryBarcodeUpdateController extends Controller
{
    use ApiResponseTrait;

    /**
     * Session key holding the inventory ids collected for a barcode update
     * from the inventory list, kept until the update is saved.
     */
    public const SESSION_KEY = 'barcode_update_items';

    public function index(Request $request): View
    {
        $selectedInventoryIds = collect($request->session()->get(self::SESSION_KEY, []))
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        return view('inventory.barcode-update', [
            'selectedInventoryIds' => $selectedInventoryIds,
            'barcodePrefix' => barcodePrefix(),
        ]);
    }

    /**
     * Inventory rows of the active branch, one per batch, found by id list,
     * product code or current barcode.
     */
    public function items(LookupBarcodeUpdateItemsRequest $request): JsonResponse
    {
        $branchId = (int) $request->session()->get('branch_id');

        $query = Inventory::withoutGlobalScope(AssignedBranchScope::class)
            ->with('product:id,code,name,size,mrp')
            ->where('branch_id', $branchId)
            ->whereNull('employee_id')
            ->whereHas('product');

        if ($request->filled('inventory_ids')) {
            $query->whereIn('id', $request->validated('inventory_ids'));
        } elseif ($request->filled('barcode')) {
            $query->where('barcode', $request->validated('barcode'));
        } else {
            $query->whereHas('product', fn ($product) => $product->where('code', $request->validated('product_code')));
        }

        $rows = $query->orderBy('id')->limit(2000)->get()->map(fn (Inventory $inventory): array => [
            'inventory_id' => $inventory->id,
            'product_id' => $inventory->product_id,
            'code' => $inventory->product->code,
            'name' => $inventory->product->name,
            'size' => $inventory->product->size,
            'mrp' => $inventory->product->mrp,
            'batch' => $inventory->batch,
            'quantity' => (float) $inventory->quantity,
            'barcode' => $inventory->barcode,
            'barcode_number' => $inventory->barcode_number,
            'next_prefix' => barcodePrefix() ?: (string) $inventory->barcode_prefix,
        ]);

        return $this->sendSuccess($rows, 'Items found');
    }

    public function syncItems(SyncInventoryListRequest $request): JsonResponse
    {
        $inventoryIds = collect($request->validated('inventory_ids'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $request->session()->put(self::SESSION_KEY, $inventoryIds);

        return $this->sendSuccess(['count' => count($inventoryIds)], 'Barcode update list updated');
    }

    /**
     * Hands out the next numbers from the tenant's barcode counter.
     */
    public function generate(GenerateBarcodesRequest $request): JsonResponse
    {
        $count = (int) ($request->validated('count') ?? 1);
        $numbers = collect(range(1, $count))->map(fn (): string => generateBarcode())->all();

        return $this->sendSuccess(['barcode_numbers' => $numbers], 'Barcode generated');
    }

    public function save(SaveBarcodeUpdateRequest $request, SaveBarcodeUpdateAction $action): JsonResponse
    {
        $branchId = (int) $request->session()->get('branch_id');

        if (! $branchId) {
            return $this->sendError('Active branch is required for a barcode update', [], 422);
        }

        $response = $action->execute($request->validated('items'), (int) $request->user()->id, $branchId);

        if (! $response['success']) {
            return $this->sendError($response['message'], $response['data'], 422);
        }

        $request->session()->forget(self::SESSION_KEY);

        return $this->sendSuccess($response['data'], $response['message']);
    }
}
