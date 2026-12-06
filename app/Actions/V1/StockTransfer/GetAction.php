<?php

namespace App\Actions\V1\StockTransfer;

use App\Http\Resources\V1\StockTransfer\StockTransferResource;
use App\Models\InventoryTransfer;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * One transfer with its lines, the actions the user may take from their
 * working branch, and who it is waiting on. Only the two branches involved
 * may open it.
 */
class GetAction
{
    /**
     * @return array<string, mixed>
     */
    public function execute(int $id, User $user, mixed $requestedBranchId): array
    {
        $branchId = $user->operatingBranchId($requestedBranchId);

        $transfer = InventoryTransfer::query()
            ->with(
                'fromBranch:id,name',
                'toBranch:id,name',
                'createdBy:id,name',
                'approvedBy:id,name',
                'receivedBy:id,name',
                'rejectedBy:id,name',
                'items.inventory',
                'items.product:id,name,code',
            )
            ->where(fn ($q) => $q->where('from_branch_id', $branchId)->orWhere('to_branch_id', $branchId))
            ->find($id);

        if (! $transfer) {
            throw (new ModelNotFoundException())->setModel(InventoryTransfer::class, [$id]);
        }

        return (new StockTransferResource($transfer))->forBranch($branchId, $user)->detailed()->resolve(request());
    }
}
