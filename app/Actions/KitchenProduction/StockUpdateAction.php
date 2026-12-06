<?php

namespace App\Actions\KitchenProduction;

use App\Actions\Product\Inventory\UpdateAction;
use App\Models\Inventory;
use App\Models\KitchenProduction;
use App\Models\Scopes\AssignedBranchScope;
use Exception;

/**
 * Moves the branch stock of every produced item: "produce" adds it,
 * "reverse" (before an edit re-applies it) and "cancel" take it back out.
 */
class StockUpdateAction
{
    public const PRODUCE = 'produce';

    public const REVERSE = 'reverse';

    public const CANCEL = 'cancel';

    /**
     * @return array{success: bool, message: string, data?: array<int, mixed>}
     */
    public function execute(KitchenProduction $model, int $userId, string $type = self::PRODUCE): array
    {
        try {
            if (! in_array($type, [self::PRODUCE, self::REVERSE, self::CANCEL], true)) {
                throw new Exception('Invalid stock movement type.', 1);
            }

            $items = $model->items()->with('product:id,name')->get();
            foreach ($items as $item) {
                if ((float) $item->quantity <= 0) {
                    continue;
                }
                $inventory = Inventory::query()
                    ->withoutGlobalScope(AssignedBranchScope::class)
                    ->whereKey($item->inventory_id)
                    ->where('branch_id', $model->branch_id)
                    ->whereNull('employee_id')
                    ->first();
                if (! $inventory) {
                    throw new Exception('The stock record of '.($item->product?->name ?? 'a product').' was not found in this branch.', 1);
                }

                $data = $inventory->toArray();
                $quantity = (float) $item->quantity;
                $data['quantity'] = (float) $inventory->quantity + ($type === self::PRODUCE ? $quantity : -$quantity);
                $data['model'] = 'KitchenProduction';
                $data['model_id'] = $model->id;
                $data['updated_by'] = $userId;
                $data['remarks'] = $this->remarks($model, $type);

                $response = (new UpdateAction())->execute($data, $inventory->id);
                if (! $response['success']) {
                    throw new Exception($response['message'], 1);
                }
            }

            $return['success'] = true;
            $return['message'] = 'Successfully Updated Inventory';
            $return['data'] = [];
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }

    private function remarks(KitchenProduction $model, string $type): string
    {
        $label = match ($type) {
            self::REVERSE => 'Kitchen Production Edit Reversal',
            self::CANCEL => 'Kitchen Production Cancelled',
            default => 'Kitchen Production',
        };

        return $label.':'.$model->reference.' ['.$model->title.']';
    }
}
