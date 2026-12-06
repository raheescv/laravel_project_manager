<?php

namespace App\Actions\KitchenProduction;

use App\Models\KitchenProduction;
use Exception;

/**
 * Cancels a draft, or a completed production after taking its quantities
 * back out of stock. The record and its lines stay for the history.
 */
class CancelAction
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
            if ($model->isCancelled()) {
                throw new Exception('This kitchen production is already cancelled.', 1);
            }

            if ($model->isCompleted()) {
                $response = (new StockUpdateAction())->execute($model, $userId, StockUpdateAction::CANCEL);
                if (! $response['success']) {
                    throw new Exception($response['message'], 1);
                }
            }

            $model->update([
                'status' => 'cancelled',
                'cancelled_by' => $userId,
                'cancelled_at' => now(),
                'updated_by' => $userId,
            ]);

            $return['success'] = true;
            $return['message'] = 'Kitchen production cancelled';
            $return['data'] = $model;
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }
}
