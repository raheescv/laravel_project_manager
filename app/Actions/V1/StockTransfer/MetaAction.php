<?php

namespace App\Actions\V1\StockTransfer;

use App\Models\Branch;
use App\Models\InventoryTransfer;
use App\Models\User;
use RuntimeException;

/**
 * What the transfer screens need before anything else: the configured method
 * (direct / approval), this branch, the other branches it can send to or
 * request from, and how many transfers are waiting on it.
 */
class MetaAction
{
    /**
     * @return array{method: string, requires_approval: bool, branch: array{id: int, name: string|null}, branches: array<int, array{id: int, name: string}>, waiting_count: int}
     */
    public function execute(User $user, mixed $requestedBranchId): array
    {
        $branchId = $user->operatingBranchId($requestedBranchId);
        if (! $branchId) {
            throw new RuntimeException('Your account is not assigned to a branch.');
        }

        $branches = Branch::query()->orderBy('name')->get(['id', 'name']);

        return [
            'method' => InventoryTransfer::transferMethod(),
            'requires_approval' => InventoryTransfer::requiresApproval(),
            'branch' => ['id' => $branchId, 'name' => $branches->firstWhere('id', $branchId)?->name],
            'branches' => $branches
                ->reject(fn (Branch $branch): bool => (int) $branch->id === $branchId)
                ->map(fn (Branch $branch): array => ['id' => (int) $branch->id, 'name' => (string) $branch->name])
                ->values()
                ->all(),
            'waiting_count' => InventoryTransfer::query()->awaitingApprovalBy($branchId)->count(),
        ];
    }
}
