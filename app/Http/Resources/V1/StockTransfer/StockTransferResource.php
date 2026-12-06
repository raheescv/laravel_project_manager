<?php

namespace App\Http\Resources\V1\StockTransfer;

use App\Models\InventoryTransfer;
use App\Models\InventoryTransferItem;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A stock transfer as the app sees it, from the point of view of the branch the
 * app is working as: which way the stock goes for that branch, whether it is
 * waiting on that branch, and (with items loaded) the buttons it may show.
 *
 * @mixin InventoryTransfer
 */
class StockTransferResource extends JsonResource
{
    public ?int $branchId = null;

    public ?User $viewer = null;

    public bool $withDetail = false;

    public function forBranch(?int $branchId, ?User $viewer = null): static
    {
        $this->branchId = $branchId;
        $this->viewer = $viewer;

        return $this;
    }

    /**
     * Include items, the allowed actions and who is being waited on.
     */
    public function detailed(): static
    {
        $this->withDetail = true;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $transfer = $this->resource;
        $branchId = (int) $this->branchId;
        $items = $transfer->relationLoaded('items') ? $transfer->items : null;

        $data = [
            'id' => (int) $transfer->id,
            'type' => $transfer->type ?: InventoryTransfer::TYPE_SEND,
            'status' => $transfer->status,
            'status_label' => $transfer->statusLabel(),
            'date' => $transfer->date,
            'description' => $transfer->description,
            'from_branch' => ['id' => (int) $transfer->from_branch_id, 'name' => $transfer->fromBranch?->name],
            'to_branch' => ['id' => (int) $transfer->to_branch_id, 'name' => $transfer->toBranch?->name],
            'direction' => match ($branchId) {
                (int) $transfer->from_branch_id => 'out',
                (int) $transfer->to_branch_id => 'in',
                default => null,
            },
            'waiting_on_branch_id' => $transfer->actingBranchId(),
            'waiting_on_me' => $branchId > 0 && $transfer->actingBranchId() === $branchId,
            'lines_count' => (int) ($transfer->items_count ?? $items?->count() ?? 0),
            'total_quantity' => round((float) ($transfer->items_sum_quantity ?? $items?->sum('quantity') ?? 0), 3),
            'created_by' => $transfer->createdBy?->name,
            'created_at' => $transfer->created_at?->toIso8601String(),
            'approved_by' => $transfer->approvedBy?->name,
            'approved_at' => $transfer->approved_at,
            'received_by' => $transfer->receivedBy?->name,
            'received_at' => $transfer->received_at,
            'rejected_by' => $transfer->rejectedBy?->name,
            'rejected_at' => $transfer->rejected_at,
            'response_note' => $transfer->response_note,
            'received_note' => $transfer->received_note,
        ];

        if (! $this->withDetail) {
            return $data;
        }

        return $data + [
            'items' => ($items ?? collect())->map(fn (InventoryTransferItem $item): array => [
                'id' => (int) $item->id,
                'inventory_id' => (int) $item->inventory_id,
                'product_id' => (int) $item->product_id,
                'name' => $item->product?->name,
                'code' => $item->product?->code,
                'barcode' => $item->inventory?->barcode,
                'batch' => $item->inventory?->batch,
                'requested_quantity' => $item->requested_quantity !== null ? round((float) $item->requested_quantity, 3) : null,
                'approved_quantity' => $item->approved_quantity !== null ? round((float) $item->approved_quantity, 3) : null,
                'quantity' => round((float) $item->quantity, 3),
                'from_stock' => round((float) $item->inventory?->quantity, 3),
            ])->values()->all(),
            'actions' => $transfer->actionsFor($this->viewer, $branchId),
            'waiting_on_users' => $transfer->waitingOnUserNames(),
        ];
    }
}
