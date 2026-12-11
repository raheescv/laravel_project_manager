<?php

namespace App\Actions\Product\Inventory;

use App\Actions\Product\Inventory\UpdateAction as InventoryUpdateAction;
use App\Models\Inventory;
use App\Models\Scopes\AssignedBranchScope;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Gives inventory rows new barcode numbers in one go. Every row is checked
 * before anything is written, so a clash leaves all barcodes untouched.
 */
class SaveBarcodeUpdateAction
{
    /**
     * @param  array<int, array{inventory_id: int|string, barcode_number: string}>  $items
     * @return array{success: bool, message: string, data: array<int, array{inventory_id: int, success: bool, message: string, barcode?: string}>}
     */
    public function execute(array $items, int $userId, int $branchId): array
    {
        $requested = collect($items)
            ->mapWithKeys(fn (array $item): array => [(int) $item['inventory_id'] => trim((string) $item['barcode_number'])]);

        $inventories = Inventory::withoutGlobalScope(AssignedBranchScope::class)
            ->whereIn('id', $requested->keys())
            ->where('branch_id', $branchId)
            ->whereNull('employee_id')
            ->get()
            ->keyBy('id');

        $changes = $requested
            ->filter(fn (string $number, int $inventoryId): bool => $inventories->has($inventoryId))
            ->filter(fn (string $number, int $inventoryId): bool => $number !== (string) $inventories[$inventoryId]->barcode_number);

        $errors = $this->findErrors($requested, $inventories, $changes);

        if ($errors->isNotEmpty()) {
            return [
                'success' => false,
                'message' => 'Fix the highlighted barcodes before saving.',
                'data' => $errors->values()->all(),
            ];
        }

        if ($changes->isEmpty()) {
            return ['success' => false, 'message' => 'No barcodes were changed.', 'data' => []];
        }

        try {
            $results = DB::transaction(function () use ($changes, $inventories, $userId): array {
                $results = [];

                foreach ($changes as $inventoryId => $number) {
                    $inventory = $inventories[$inventoryId];
                    $data = array_merge($inventory->toArray(), [
                        'barcode_number' => $number,
                        'model' => 'InventoryBarcodeUpdate',
                        'model_id' => null,
                        'remarks' => 'Barcode changed from '.($inventory->barcode ?: '-'),
                        'updated_by' => $userId,
                    ]);

                    $response = (new InventoryUpdateAction())->execute($data, $inventoryId);
                    if (! $response['success']) {
                        throw new Exception($response['message']);
                    }

                    $results[] = [
                        'inventory_id' => $inventoryId,
                        'success' => true,
                        'message' => 'Updated',
                        'barcode' => (string) $response['data']->fresh()->barcode,
                    ];
                }

                return $results;
            });
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage(), 'data' => []];
        }

        return [
            'success' => true,
            'message' => 'Updated '.count($results).' barcode(s).',
            'data' => $results,
        ];
    }

    /**
     * The barcode a row ends up with: the tenant's current prefix (applied by
     * the model on save) or, without one, the prefix the row already carries.
     */
    public static function resultingBarcode(Inventory $inventory, string $number): string
    {
        $prefix = barcodePrefix() ?: (string) $inventory->barcode_prefix;

        return $prefix.$number;
    }

    /**
     * @param  Collection<int, string>  $requested
     * @param  Collection<int, Inventory>  $inventories
     * @param  Collection<int, string>  $changes
     * @return Collection<int, array{inventory_id: int, success: bool, message: string}>
     */
    private function findErrors(Collection $requested, Collection $inventories, Collection $changes): Collection
    {
        $errors = collect();

        foreach ($requested->keys()->diff($inventories->keys()) as $missingId) {
            $errors[$missingId] = ['inventory_id' => $missingId, 'success' => false, 'message' => 'Not found in the active branch.'];
        }

        $resulting = $changes->map(fn (string $number, int $inventoryId): string => self::resultingBarcode($inventories[$inventoryId], $number));

        foreach ($resulting->duplicates() as $barcode) {
            $productIds = $resulting->filter(fn (string $value): bool => $value === $barcode)
                ->keys()
                ->map(fn (int $inventoryId): int => (int) $inventories[$inventoryId]->product_id)
                ->unique();

            if ($productIds->count() > 1) {
                foreach ($resulting->filter(fn (string $value): bool => $value === $barcode)->keys() as $inventoryId) {
                    $errors[$inventoryId] = ['inventory_id' => $inventoryId, 'success' => false, 'message' => "Barcode {$barcode} is entered for more than one product."];
                }
            }
        }

        if ($resulting->isEmpty()) {
            return $errors;
        }

        $taken = Inventory::withoutGlobalScope(AssignedBranchScope::class)
            ->whereIn('barcode', $resulting->values()->unique())
            ->whereNotIn('id', $resulting->keys())
            ->with('product:id,name')
            ->get(['id', 'product_id', 'barcode']);

        foreach ($resulting as $inventoryId => $barcode) {
            $clash = $taken->first(fn (Inventory $other): bool => $other->barcode === $barcode
                && (int) $other->product_id !== (int) $inventories[$inventoryId]->product_id);

            if ($clash && ! isset($errors[$inventoryId])) {
                $errors[$inventoryId] = [
                    'inventory_id' => $inventoryId,
                    'success' => false,
                    'message' => "Barcode {$barcode} already belongs to ".($clash->product?->name ?? 'another product').'.',
                ];
            }
        }

        return $errors;
    }
}
