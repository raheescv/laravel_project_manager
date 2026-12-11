<?php

namespace App\Http\Controllers;

use App\Actions\Product\Inventory\SaveStockAdjustmentAction;
use App\Http\Requests\SaveStockAdjustmentRequest;
use App\Http\Requests\SyncStockAdjustmentItemsRequest;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class InventoryStockAdjustmentController extends Controller
{
    use ApiResponseTrait;

    /**
     * Session key holding the inventory ids collected for stock adjustment
     * from the inventory list, kept until the adjustment is saved.
     */
    public const SESSION_KEY = 'stock_adjustment_items';

    public function index(Request $request)
    {
        $selectedInventoryIds = collect($request->session()->get(self::SESSION_KEY, []))
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        return view('inventory.stock-adjustment', [
            'selectedInventoryIds' => $selectedInventoryIds,
        ]);
    }

    public function syncItems(SyncStockAdjustmentItemsRequest $request): JsonResponse
    {
        $inventoryIds = collect($request->validated('inventory_ids'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $request->session()->put(self::SESSION_KEY, $inventoryIds);

        return $this->sendSuccess(['count' => count($inventoryIds)], 'Stock adjustment list updated');
    }

    public function save(SaveStockAdjustmentRequest $request, SaveStockAdjustmentAction $action)
    {
        $userId = Auth::id();
        $branchId = (int) $request->session()->get('branch_id');

        try {
            if (! $branchId) {
                throw new Exception('Active branch is required for stock adjustment');
            }

            $response = $action->execute($request->items, $userId, $branchId, $request->remarks);
            if (! $response['success']) {
                throw new Exception($response['message']);
            }

            $request->session()->forget(self::SESSION_KEY);

            return $this->sendSuccess($response, $response['message']);
        } catch (Exception $e) {
            return $this->sendError($e->getMessage(), $response['data'] ?? []);
        }
    }
}
