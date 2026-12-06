<?php

namespace App\Actions\KitchenProduction\Item;

use App\Models\KitchenProductionItem;
use Exception;

/**
 * Removes a line only. Stock is the parent's concern: UpdateAction reverses
 * a completed production before it drops lines and re-applies afterwards.
 */
class DeleteAction
{
    /**
     * @return array{success: bool, message: string, data?: KitchenProductionItem}
     */
    public function execute(int $id, int $userId): array
    {
        try {
            $model = KitchenProductionItem::find($id);
            if (! $model) {
                throw new Exception("Kitchen production item not found with the specified ID: $id.", 1);
            }
            if (! $model->delete()) {
                throw new Exception('Oops! Something went wrong while removing the item. Please try again.', 1);
            }

            $return['success'] = true;
            $return['message'] = 'Successfully Removed Kitchen Production Item';
            $return['data'] = $model;
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }
}
