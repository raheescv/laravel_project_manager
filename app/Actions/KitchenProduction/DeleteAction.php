<?php

namespace App\Actions\KitchenProduction;

use App\Models\KitchenProduction;
use Exception;

/**
 * Deletes a draft or a cancelled production. A completed one has moved stock,
 * so it must be cancelled first (which reverses that stock).
 */
class DeleteAction
{
    /**
     * @return array{success: bool, message: string, data?: KitchenProduction}
     */
    public function execute(int $id, int $userId): array
    {
        try {
            $model = KitchenProduction::find($id);
            if (! $model) {
                throw new Exception("Kitchen production not found with the specified ID: $id.", 1);
            }
            if ($model->isCompleted()) {
                throw new Exception("Completed kitchen production {$model->reference} cannot be deleted. Cancel it first.", 1);
            }

            $model->items()->delete();
            if (! $model->delete()) {
                throw new Exception('Oops! Something went wrong while deleting the kitchen production. Please try again.', 1);
            }

            $return['success'] = true;
            $return['message'] = 'Kitchen production deleted';
            $return['data'] = $model;
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }
}
