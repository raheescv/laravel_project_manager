<?php

namespace App\Actions\KitchenProduction;

use App\Models\KitchenProduction;
use Exception;

class CreateAction
{
    /**
     * @param  array<string, mixed>  $data
     * @return array{success: bool, message: string, data?: KitchenProduction}
     */
    public function execute(array $data, int $userId): array
    {
        try {
            $data['branch_id'] = $data['branch_id'] ?? session('branch_id');
            $data['status'] = $data['status'] ?? 'pending';
            if (! in_array($data['status'], ['pending', 'completed'], true)) {
                throw new Exception('A kitchen production can only be saved as a draft or completed.', 1);
            }
            $items = self::guardItems($data['items'] ?? []);

            $data['created_by'] = $userId;
            $data['updated_by'] = $userId;
            if ($data['status'] === 'completed') {
                $data['completed_by'] = $userId;
                $data['completed_at'] = now();
            }
            unset($data['cancelled_by'], $data['cancelled_at']);

            validationHelper(KitchenProduction::rules(), $data);
            $model = KitchenProduction::create($data);

            self::saveItems($model, $items, $userId);

            if ($model->isCompleted()) {
                $response = (new StockUpdateAction())->execute($model, $userId, StockUpdateAction::PRODUCE);
                if (! $response['success']) {
                    throw new Exception($response['message'], 1);
                }
            }

            $return['success'] = true;
            $return['message'] = $model->isCompleted() ? 'Kitchen production completed and stock added' : 'Kitchen production saved as draft';
            $return['data'] = $model;
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }

    /**
     * At least one product, each with a quantity above zero.
     *
     * @param  array<int|string, array<string, mixed>>  $items
     * @return array<int|string, array<string, mixed>>
     */
    public static function guardItems(array $items): array
    {
        if (! count($items)) {
            throw new Exception('Please add at least one product to the production.', 1);
        }
        foreach ($items as $item) {
            if (! is_numeric($item['quantity'] ?? null) || (float) $item['quantity'] <= 0) {
                throw new Exception('Enter a quantity above zero for '.($item['name'] ?? 'every product').'.', 1);
            }
        }

        return $items;
    }

    /**
     * Create new lines, update existing ones, drop the ones no longer sent, and
     * store the totals on the production.
     *
     * @param  array<int|string, array<string, mixed>>  $items
     */
    public static function saveItems(KitchenProduction $model, array $items, int $userId): void
    {
        $keptIds = collect($items)->pluck('id')->filter()->map(fn ($id): int => (int) $id)->all();
        foreach ($model->items()->whereNotIn('id', $keptIds)->pluck('id') as $removedId) {
            $response = (new Item\DeleteAction())->execute((int) $removedId, $userId);
            if (! $response['success']) {
                throw new Exception($response['message'], 1);
            }
        }

        foreach ($items as $item) {
            $item['kitchen_production_id'] = $model->id;
            $response = ! empty($item['id'])
                ? (new Item\UpdateAction())->execute($item, (int) $item['id'], $userId)
                : (new Item\CreateAction())->execute($item, $userId);
            if (! $response['success']) {
                throw new Exception($response['message'], 1);
            }
        }

        $lines = $model->items()->get(['quantity', 'total_cost']);
        $model->update([
            'total_quantity' => round((float) $lines->sum('quantity'), 3),
            'total_cost' => round((float) $lines->sum('total_cost'), 2),
        ]);
    }
}
