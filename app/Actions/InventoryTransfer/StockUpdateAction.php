<?php

namespace App\Actions\InventoryTransfer;

use App\Actions\Product\Inventory\CreateAction;
use App\Actions\Product\Inventory\UpdateAction;
use App\Models\Inventory;
use App\Models\Scopes\AssignedBranchScope;
use Exception;

class StockUpdateAction
{
    public $fromBranch;

    public $toBranch;

    public function execute($model, $userId, $type = 'transfer')
    {
        try {
            $this->forTransfer($model);
            foreach ($model->items as $item) {
                if ((float) $item->quantity <= 0) {
                    continue;
                }
                $fromInventory = Inventory::find($item->inventory_id);
                if (! $fromInventory) {
                    throw new Exception('inventory not found', 1);
                }
                switch ($type) {
                    case 'transfer':
                        $this->singleItemFunction($fromInventory, $item->quantity, $model->id, 'transfer_from', $userId);

                        $toInventory = $this->toBranchCheckFunction($fromInventory, $model->to_branch_id, $userId);
                        $this->singleItemFunction($toInventory, $item->quantity, $model->id, 'transfer_to', $userId);

                        break;
                    case 'transfer_reversal':
                        $toInventory = $this->toBranchCheckFunction($fromInventory, $model->to_branch_id, $userId);
                        $this->singleItemFunction($toInventory, $item->quantity, $model->id, 'transfer_reversal_from', $userId);

                        $this->singleItemFunction($fromInventory, $item->quantity, $model->id, 'transfer_reversal_to', $userId);

                        break;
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

    /**
     * Branch names written into each stock row's remarks; the branch the row
     * belongs to always comes first.
     */
    public function forTransfer($model): static
    {
        $this->fromBranch = $model->fromBranch?->name;
        $this->toBranch = $model->toBranch?->name;

        return $this;
    }

    public function toBranchCheckFunction($fromInventory, $branchId, $userId)
    {
        $toInventory = Inventory::query()
            ->withoutGlobalScope(AssignedBranchScope::class)
            ->where('product_id', $fromInventory->product_id)
            ->where('branch_id', $branchId)
            ->whereNull('employee_id')
            ->first();
        if (! $toInventory) {
            $data = $fromInventory->toArray();
            $data['branch_id'] = $branchId;
            $data['employee_id'] = null; // Ensure branch inventory (not employee inventory)
            if (! isset($data['barcode_number'])) {
                $data['barcode_number'] = generateBarcode();
            }
            $data['created_by'] = $data['updated_by'] = $userId;
            $response = (new CreateAction())->execute($data);
            if (! $response['success']) {
                throw new \Exception($response['message'], 1);
            }
            $toInventory = $response['data'];
        }

        return $toInventory;
    }

    public function singleItemFunction($inventory, $quantity, $modelId, $type, $userId)
    {
        $inventory = $inventory->toArray();

        $inventory['model'] = 'InventoryTransfer';
        $inventory['model_id'] = $modelId;
        $inventory['updated_by'] = $userId;

        switch ($type) {
            case 'transfer_from':
                $inventory['quantity'] -= $quantity;
                $inventory['remarks'] = 'InventoryTransfer:'.$modelId.' ['.$this->fromBranch.' -> '.$this->toBranch.']';
                break;
            case 'transfer_to':
                $inventory['quantity'] += $quantity;
                $inventory['remarks'] = 'InventoryTransfer:'.$modelId.' ['.$this->toBranch.' <- '.$this->fromBranch.']';
                break;

            case 'transfer_reversal_from':
                $inventory['quantity'] -= $quantity;
                $inventory['remarks'] = 'InventoryTransfer Adjustment Reversal:'.$modelId.' ['.$this->toBranch.' -> '.$this->fromBranch.']';
                break;
            case 'transfer_reversal_to':
                $inventory['quantity'] += $quantity;
                $inventory['remarks'] = 'InventoryTransfer Adjustment Reversal:'.$modelId.' ['.$this->fromBranch.' <- '.$this->toBranch.']';
                break;

            case 'delete_item_from':
                $inventory['quantity'] -= $quantity;
                $inventory['remarks'] = 'InventoryTransfer Item Delete:'.$modelId.' ['.$this->toBranch.' -> '.$this->fromBranch.']';
                break;
            case 'delete_item_to':
                $inventory['quantity'] += $quantity;
                $inventory['remarks'] = 'InventoryTransfer Item Delete:'.$modelId.' ['.$this->fromBranch.' <- '.$this->toBranch.']';
                break;
        }
        $response = (new UpdateAction())->execute($inventory, $inventory['id']);
        if (! $response['success']) {
            throw new Exception($response['message'], 1);
        }
    }
}
