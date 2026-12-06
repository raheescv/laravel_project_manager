<?php

namespace App\Actions\InventoryTransfer;

use App\Jobs\InventoryTransferNotificationJob;
use App\Models\InventoryTransfer;

class CreateAction
{
    public function execute($data, $userId)
    {
        try {
            $data['branch_id'] = $data['branch_id'] ?? session('branch_id');
            $data['type'] = ($data['type'] ?? null) === InventoryTransfer::TYPE_REQUEST ? InventoryTransfer::TYPE_REQUEST : InventoryTransfer::TYPE_SEND;
            self::guardDirectCompletion($data['type'], $data['status']);
            self::guardDifferentBranches($data['from_branch_id'] ?? null, $data['to_branch_id'] ?? null);
            $data['created_by'] = $data['created_by'] ?? $userId;
            $data['updated_by'] = $data['updated_by'] ?? $userId;

            if ($data['status'] == 'completed') {
                $data['approved_by'] = $data['approved_by'] ?? $userId;
                $data['approved_at'] = $data['approved_at'] ?? now();
            }
            validationHelper(InventoryTransfer::rules(), $data);
            $model = InventoryTransfer::create($data);

            foreach ($data['items'] as $value) {
                $value['inventory_transfer_id'] = $model->id;
                $value['check_stock'] = $model->type === InventoryTransfer::TYPE_SEND;
                $response = (new Item\CreateAction())->execute($value, $userId);
                if (! $response['success']) {
                    throw new \Exception($response['message'], 1);
                }
            }

            if ($model['status'] == 'completed') {
                $response = (new StockUpdateAction())->execute($model, $userId);
                if (! $response['success']) {
                    throw new \Exception($response['message'], 1);
                }

                $response = (new JournalEntryAction())->execute($model, $userId);
                if (! $response['success']) {
                    throw new \Exception($response['message'], 1);
                }
            }

            if ($model['status'] == 'requested') {
                InventoryTransferNotificationJob::notify($model, InventoryTransferNotificationJob::EVENT_REQUESTED, $userId);
            }

            $return['success'] = true;
            $return['message'] = $model['status'] == 'requested' ? 'Request sent for approval' : 'Successfully Created InventoryTransfer';
            $return['data'] = $model;
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }

    /**
     * Stock cannot be sent to, or requested from, the branch it already sits in.
     * Compared as integers: the branch picker posts ids as strings.
     */
    public static function guardDifferentBranches(mixed $fromBranchId, mixed $toBranchId): void
    {
        if (! $fromBranchId || ! $toBranchId) {
            throw new \Exception('Please select both the from and to branch.', 1);
        }
        if ((int) $fromBranchId === (int) $toBranchId) {
            throw new \Exception('The From Branch and To Branch must be different.', 1);
        }
    }

    /**
     * A stock request always waits for the supplying branch, and under the
     * Request & Approval method so does every transfer: neither may be saved
     * straight to completed.
     */
    public static function guardDirectCompletion(string $type, ?string $status): void
    {
        if ($status !== 'completed') {
            return;
        }
        if ($type === InventoryTransfer::TYPE_REQUEST) {
            throw new \Exception('A stock request must be approved by the supplying branch.', 1);
        }
        if (InventoryTransfer::requiresApproval()) {
            throw new \Exception('Transfers must be approved by the receiving branch. Send it as a request instead.', 1);
        }
    }
}
