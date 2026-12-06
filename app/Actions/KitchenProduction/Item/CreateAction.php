<?php

namespace App\Actions\KitchenProduction\Item;

use App\Models\Inventory;
use App\Models\KitchenProduction;
use App\Models\KitchenProductionItem;
use App\Models\Scopes\AssignedBranchScope;
use Exception;

class CreateAction
{
    /**
     * @param  array<string, mixed>  $data
     * @return array{success: bool, message: string, data?: KitchenProductionItem}
     */
    public function execute(array $data, int $userId): array
    {
        try {
            validationHelper(KitchenProductionItem::rules(), $data);
            $data = self::withInventoryDetails($data);

            $model = KitchenProductionItem::create($data);

            $return['success'] = true;
            $return['message'] = 'Successfully Created Kitchen Production Item';
            $return['data'] = $model;
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }

    /**
     * Fill the product and its current cost from the branch stock record, which
     * must belong to the production's branch.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function withInventoryDetails(array $data): array
    {
        $production = KitchenProduction::find($data['kitchen_production_id']);
        if (! $production) {
            throw new Exception('Kitchen production not found.', 1);
        }

        $inventory = Inventory::query()
            ->withoutGlobalScope(AssignedBranchScope::class)
            ->whereKey($data['inventory_id'])
            ->where('branch_id', $production->branch_id)
            ->whereNull('employee_id')
            ->first();
        if (! $inventory) {
            throw new Exception('The selected product has no stock record in this branch.', 1);
        }

        $quantity = round((float) $data['quantity'], 3);
        $unitCost = (float) $inventory->cost;

        return [
            'kitchen_production_id' => $production->id,
            'product_id' => $inventory->product_id,
            'inventory_id' => $inventory->id,
            'quantity' => $quantity,
            'unit_cost' => $unitCost,
            'total_cost' => round($quantity * $unitCost, 2),
            'remarks' => $data['remarks'] ?? null,
        ];
    }
}
