<?php

namespace App\Actions\Journal;

use App\Events\PurchaseReturnUpdatedEvent;
use App\Events\PurchaseUpdatedEvent;
use App\Events\SaleReturnUpdatedEvent;
use App\Events\SaleUpdatedEvent;
use App\Models\Journal;
use App\Models\PurchasePayment;
use App\Models\SalePayment;
use App\Models\SaleReturnPayment;
use App\Models\Scopes\AssignedBranchScope;
use Exception;

class DeleteAction
{
    /**
     * $allBranches also finds journals of branches the user is not assigned to.
     */
    public function execute($id, $userId, bool $allBranches = false)
    {
        try {
            $model = Journal::query()
                ->when($allBranches, fn ($query) => $query->withoutGlobalScope(AssignedBranchScope::class))
                ->find($id);
            if (! $model) {
                throw new Exception("Journal not found with the specified ID: $id.", 1);
            }
            switch ($model->model) {
                case 'Sale':
                    if ($model->source == 'sale' && $model->sale) {
                        throw new Exception("You can't delete the Sale Journal without deleting the Sale", 1);
                    }
                    break;
                case 'SaleReturn':
                    if ($model->source == 'saleReturn' && $model->saleReturn) {
                        throw new Exception("You can't delete the sales return Journal without deleting the Sales Return", 1);
                    }
                    break;
                case 'Purchase':
                    if ($model->source == 'purchase' && $model->purchase) {
                        throw new Exception("You can't delete the Purchase Journal without deleting the Purchase", 1);
                    }
                    break;
                case 'PurchaseReturn':
                    if ($model->source == 'purchaseReturn' && $model->purchaseReturn) {
                        throw new Exception("You can't delete the purchase return Journal without deleting the Purchase Return", 1);
                    }
                    break;
            }

            $this->subModelDelete($model);

            $model->entries()->update(['deleted_by' => $userId]);
            $model->entries()->delete();

            $model->update(['deleted_by' => $userId]);
            if (! $model->delete()) {
                throw new Exception('Oops! Something went wrong while deleting the Account. Please try again.', 1);
            }

            $this->events($model);

            $return['success'] = true;
            $return['message'] = 'Successfully Deleted Account';
            $return['data'] = [];
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }

    private function subModelDelete($model)
    {
        foreach ($model->entries as $entry) {
            switch ($entry->model) {
                case 'PurchasePayment':
                    $subModel = PurchasePayment::find($entry->model_id);
                    if ($subModel && ! $subModel->delete()) {
                        throw new Exception('Oops! Something went wrong while deleting the PurchasePayment. Please try again.', 1);
                    }
                    break;
                case 'SalePayment':
                    $subModel = SalePayment::find($entry->model_id);
                    if ($subModel && ! $subModel->delete()) {
                        throw new Exception('Oops! Something went wrong while deleting the SalePayment. Please try again.', 1);
                    }
                    break;
                case 'SaleReturnPayment':
                    $subModel = SaleReturnPayment::find($entry->model_id);
                    if ($subModel && ! $subModel->delete()) {
                        throw new Exception('Oops! Something went wrong while deleting the SaleReturnPayment. Please try again.', 1);
                    }
                    break;
            }
        }
    }

    private function events($model)
    {
        switch ($model->model) {
            case 'Sale':
                if ($model->sale) {
                    event(new SaleUpdatedEvent('payment', $model->sale));
                    event(new SaleUpdatedEvent('discount', $model->sale));
                }
                break;
            case 'SaleReturn':
                if ($model->saleReturn) {
                    event(new SaleReturnUpdatedEvent('payment', $model->saleReturn));
                    event(new SaleReturnUpdatedEvent('discount', $model->saleReturn));
                }
                break;
            case 'Purchase':
                if ($model->purchase) {
                    event(new PurchaseUpdatedEvent('payment', $model->purchase));
                    event(new PurchaseUpdatedEvent('discount', $model->purchase));
                }
                break;
            case 'PurchaseReturn':
                if ($model->purchaseReturn) {
                    event(new PurchaseReturnUpdatedEvent('payment', $model->purchaseReturn));
                    event(new PurchaseReturnUpdatedEvent('discount', $model->purchaseReturn));
                }
                break;
        }
    }
}
