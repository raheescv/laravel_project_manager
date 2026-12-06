<?php

namespace App\Actions\KitchenProduction;

use App\Models\KitchenProduction;
use App\Models\User;
use Exception;

/**
 * Saves a draft (optionally completing it) or edits a completed production:
 * the old quantities are taken back out of stock, the lines are replaced and
 * the new quantities are added again.
 */
class UpdateAction
{
    /**
     * @param  array<string, mixed>  $data
     * @return array{success: bool, message: string, data?: KitchenProduction}
     */
    public function execute(array $data, int $id, int $userId): array
    {
        try {
            $model = KitchenProduction::find($id);
            if (! $model) {
                throw new Exception("Kitchen production not found with the specified ID: $id.", 1);
            }
            if ($model->isCancelled()) {
                throw new Exception('A cancelled kitchen production cannot be edited.', 1);
            }
            $wasCompleted = $model->isCompleted();

            $data['status'] = $data['status'] ?? $model->status;
            if (! in_array($data['status'], ['pending', 'completed'], true)) {
                throw new Exception('A kitchen production can only be saved as a draft or completed.', 1);
            }
            if ($wasCompleted && $data['status'] !== 'completed') {
                throw new Exception('A completed kitchen production cannot go back to draft. Cancel it instead.', 1);
            }
            if ($wasCompleted && ! User::find($userId)?->can('kitchen production.edit completed')) {
                throw new Exception("You don't have permission to edit a completed kitchen production.", 1);
            }
            $items = CreateAction::guardItems($data['items'] ?? []);

            if ($wasCompleted) {
                $response = (new StockUpdateAction())->execute($model, $userId, StockUpdateAction::REVERSE);
                if (! $response['success']) {
                    throw new Exception($response['message'], 1);
                }
            }

            $data['branch_id'] = $model->branch_id;
            $data['updated_by'] = $userId;
            if (! $wasCompleted && $data['status'] === 'completed') {
                $data['completed_by'] = $userId;
                $data['completed_at'] = now();
            }
            unset($data['created_by'], $data['cancelled_by'], $data['cancelled_at'], $data['tenant_id']);

            validationHelper(KitchenProduction::rules($id), $data);
            $model->update($data);

            CreateAction::saveItems($model, $items, $userId);

            if ($model->isCompleted()) {
                $response = (new StockUpdateAction())->execute($model, $userId, StockUpdateAction::PRODUCE);
                if (! $response['success']) {
                    throw new Exception($response['message'], 1);
                }
            }

            $return['success'] = true;
            $return['message'] = match (true) {
                $wasCompleted => 'Kitchen production updated and stock re-applied',
                $model->isCompleted() => 'Kitchen production completed and stock added',
                default => 'Kitchen production draft updated',
            };
            $return['data'] = $model;
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }
}
