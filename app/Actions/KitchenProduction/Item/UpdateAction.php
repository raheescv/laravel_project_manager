<?php

namespace App\Actions\KitchenProduction\Item;

use App\Models\KitchenProductionItem;
use Exception;

class UpdateAction
{
    /**
     * @param  array<string, mixed>  $data
     * @return array{success: bool, message: string, data?: KitchenProductionItem}
     */
    public function execute(array $data, int $id, int $userId): array
    {
        try {
            $model = KitchenProductionItem::find($id);
            if (! $model) {
                throw new Exception("Kitchen production item not found with the specified ID: $id.", 1);
            }
            $data['kitchen_production_id'] = $model->kitchen_production_id;
            validationHelper(KitchenProductionItem::rules($id), $data);

            $model->update(CreateAction::withInventoryDetails($data));

            $return['success'] = true;
            $return['message'] = 'Successfully Updated Kitchen Production Item';
            $return['data'] = $model;
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }
}
