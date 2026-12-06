<?php

namespace App\Actions\V1\StockTransfer;

use App\Actions\InventoryTransfer\CreateAction as InventoryTransferCreateAction;
use App\Http\Requests\V1\StockTransfer\StoreRequest;
use App\Models\Branch;
use App\Models\Inventory;
use App\Models\InventoryTransfer;
use App\Models\Scopes\AssignedBranchScope;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Raise a transfer or stock request from the app, delegating to the web
 * InventoryTransfer\CreateAction so stock, journal and notifications behave
 * exactly as on the web.
 *
 * The app does not choose the status: a stock request, and any transfer under
 * the Request & Approval method, goes out as `requested`; a transfer under the
 * Direct method completes at once. The working branch is always one end.
 */
class CreateAction
{
    private const DUPLICATE_WINDOW_MINUTES = 2;

    public function execute(StoreRequest $request): InventoryTransfer
    {
        $user = $request->user();
        $branchId = $user->operatingBranchId($request->input('branch_id'));
        if (! $branchId) {
            throw new RuntimeException('Your account is not assigned to a branch.');
        }

        $type = (string) $request->validated('type');
        $otherBranchId = (int) $request->validated('other_branch_id');
        if ($otherBranchId === $branchId) {
            throw new RuntimeException($type === InventoryTransfer::TYPE_REQUEST
                ? 'You cannot request stock from your own branch. Choose another branch.'
                : 'The From Branch and To Branch must be different.');
        }
        if (! Branch::query()->whereKey($otherBranchId)->exists()) {
            throw new RuntimeException('The selected branch was not found.');
        }

        $isRequest = $type === InventoryTransfer::TYPE_REQUEST;
        $fromBranchId = $isRequest ? $otherBranchId : $branchId;
        $toBranchId = $isRequest ? $branchId : $otherBranchId;
        $items = $this->buildItems($request->validated('items'), $fromBranchId);

        $existing = $this->recentDuplicate($user->id, $type, $fromBranchId, $toBranchId, $items);
        if ($existing) {
            return $existing;
        }

        $data = [
            'date' => $request->validated('date') ?: now()->toDateString(),
            'branch_id' => $branchId,
            'type' => $type,
            'from_branch_id' => $fromBranchId,
            'to_branch_id' => $toBranchId,
            'description' => $request->validated('description'),
            'status' => $isRequest || InventoryTransfer::requiresApproval() ? 'requested' : 'completed',
            'items' => $items,
        ];

        return DB::transaction(function () use ($data, $user): InventoryTransfer {
            $response = (new InventoryTransferCreateAction())->execute($data, $user->id);
            if (! $response['success']) {
                throw new RuntimeException($response['message']);
            }

            return $response['data'];
        });
    }

    /**
     * The web item shape, one line per stock row (a row sent twice is summed),
     * each row checked to be branch stock of the branch the goods leave.
     *
     * @param  array<int, array{inventory_id: int|string, quantity: int|float|string}>  $lines
     * @return array<int, array<string, mixed>>
     */
    private function buildItems(array $lines, int $fromBranchId): array
    {
        $quantities = [];
        foreach ($lines as $line) {
            $id = (int) $line['inventory_id'];
            $quantities[$id] = round(($quantities[$id] ?? 0) + (float) $line['quantity'], 3);
        }

        $inventories = Inventory::query()
            ->withoutGlobalScope(AssignedBranchScope::class)
            ->with('product:id,name')
            ->where('branch_id', $fromBranchId)
            ->whereNull('employee_id')
            ->whereIn('id', array_keys($quantities))
            ->get()
            ->keyBy('id');

        $items = [];
        foreach ($quantities as $inventoryId => $quantity) {
            $inventory = $inventories->get($inventoryId);
            if (! $inventory) {
                throw new RuntimeException('One of the items is not stocked in the branch the goods leave. Remove it and add it again.');
            }
            $items[] = [
                'inventory_id' => $inventory->id,
                'product_id' => $inventory->product_id,
                'name' => $inventory->product?->name,
                'current_stock' => (float) $inventory->quantity,
                'quantity' => $quantity,
            ];
        }

        return $items;
    }

    /**
     * The app retries on a flaky connection: the same user raising the same
     * lines between the same branches moments ago gets that transfer back.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    private function recentDuplicate(int $userId, string $type, int $fromBranchId, int $toBranchId, array $items): ?InventoryTransfer
    {
        $signature = collect($items)->map(fn (array $item): string => $item['inventory_id'].':'.round((float) $item['quantity'], 3))->sort()->implode('|');

        return InventoryTransfer::query()
            ->with('items:id,inventory_transfer_id,inventory_id,quantity,requested_quantity')
            ->where('created_by', $userId)
            ->where('type', $type)
            ->where('from_branch_id', $fromBranchId)
            ->where('to_branch_id', $toBranchId)
            ->where('created_at', '>=', now()->subMinutes(self::DUPLICATE_WINDOW_MINUTES))
            ->latest('id')
            ->get()
            ->first(fn (InventoryTransfer $transfer): bool => $transfer->items
                ->map(fn ($item): string => $item->inventory_id.':'.round((float) ($item->requested_quantity ?? $item->quantity), 3))
                ->sort()
                ->implode('|') === $signature);
    }
}
