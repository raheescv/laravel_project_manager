<?php

namespace App\Actions\V1\StockTransfer;

use App\Http\Resources\V1\StockTransfer\StockTransferResource;
use App\Models\InventoryTransfer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Stock transfers for the branch the app is working as.
 *
 * `scope`: `waiting` — only what this branch has to approve or confirm;
 * `branch` (default) — everything this branch sends or receives.
 * Optional `status`, `type` and `search` (transfer number or description).
 * Branch-wide rather than self-scoped: an approver must see requests other
 * people raised, and the endpoint is gated on `inventory transfer.view`.
 */
class ListAction
{
    /**
     * @return array{data: array<int, array<string, mixed>>, pagination: array<string, mixed>, waiting_count: int}
     */
    public function execute(Request $request): array
    {
        $user = $request->user();
        $branchId = $user->operatingBranchId($request->input('branch_id'));
        if (! $branchId) {
            throw new RuntimeException('Your account is not assigned to a branch.');
        }

        $status = trim((string) $request->input('status'));
        $type = trim((string) $request->input('type'));
        $search = trim((string) $request->input('search'));
        $perPage = min(max((int) $request->input('per_page', 20), 1), 50);

        $transfers = InventoryTransfer::query()
            ->with('fromBranch:id,name', 'toBranch:id,name', 'createdBy:id,name', 'approvedBy:id,name', 'receivedBy:id,name', 'rejectedBy:id,name')
            ->withCount('items')
            ->withSum('items', 'quantity')
            ->when(
                $request->input('scope') === 'waiting',
                fn (Builder $query) => $query->awaitingApprovalBy($branchId),
                fn (Builder $query) => $query->where(fn (Builder $q) => $q->where('from_branch_id', $branchId)->orWhere('to_branch_id', $branchId)),
            )
            ->when($status, fn (Builder $query, string $value) => $query->where('status', $value))
            ->when($type, fn (Builder $query, string $value) => $query->where('type', $value))
            ->when($search, fn (Builder $query, string $value) => $query->where(function (Builder $q) use ($value): void {
                $q->where('description', 'like', "%{$value}%");
                if (ctype_digit(ltrim($value, '#'))) {
                    $q->orWhere('id', (int) ltrim($value, '#'));
                }
            }))
            ->latest('id')
            ->paginate($perPage);

        return [
            'data' => collect($transfers->items())
                ->map(fn (InventoryTransfer $transfer): array => (new StockTransferResource($transfer))->forBranch($branchId, $user)->resolve($request))
                ->all(),
            'pagination' => [
                'current_page' => $transfers->currentPage(),
                'last_page' => $transfers->lastPage(),
                'per_page' => $transfers->perPage(),
                'total' => $transfers->total(),
                'has_more_pages' => $transfers->hasMorePages(),
            ],
            'waiting_count' => InventoryTransfer::query()->awaitingApprovalBy($branchId)->count(),
        ];
    }
}
