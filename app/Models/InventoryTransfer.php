<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContracts;

class InventoryTransfer extends Model implements AuditableContracts
{
    use Auditable;
    use BelongsToTenant;

    /** Stock leaves the current branch for another one. */
    public const TYPE_SEND = 'send';

    /** The current branch asks another branch for stock. */
    public const TYPE_REQUEST = 'request';

    public const METHOD_DIRECT = 'direct';

    public const METHOD_APPROVAL = 'approval';

    /** @var array<string, string> */
    public const STATUSES = [
        'pending' => 'Draft',
        'requested' => 'Awaiting Approval',
        'dispatched' => 'Awaiting Receipt',
        'completed' => 'Completed',
        'rejected' => 'Rejected',
        'cancelled' => 'Cancelled',
    ];

    protected $fillable = [
        'tenant_id',
        'date',
        'branch_id',
        'type',
        'from_branch_id',
        'to_branch_id',
        'description',
        'status',
        'created_by',
        'approved_by',
        'approved_at',
        'rejected_by',
        'rejected_at',
        'response_note',
        'received_by',
        'received_at',
        'received_note',
        'signature',
        'updated_by',
    ];

    public static function rules($id = 0, $merge = [])
    {
        return array_merge([
            'date' => ['required'],
        ], $merge);
    }

    public static function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Settings → Product → Inventory Transfer Method. "approval" makes every
     * outgoing transfer wait for the receiving branch; "direct" (the default)
     * moves the stock the moment it is saved.
     */
    public static function transferMethod(): string
    {
        $method = Configuration::where('key', 'inventory_transfer_method')->value('value');

        return $method === self::METHOD_APPROVAL ? self::METHOD_APPROVAL : self::METHOD_DIRECT;
    }

    public static function requiresApproval(): bool
    {
        return self::transferMethod() === self::METHOD_APPROVAL;
    }

    public function isStockRequest(): bool
    {
        return $this->type === self::TYPE_REQUEST;
    }

    /**
     * The branch that raised it: the sender of a transfer, the asker of a stock request.
     */
    public function initiatingBranchId(): int
    {
        return (int) ($this->isStockRequest() ? $this->to_branch_id : $this->from_branch_id);
    }

    /**
     * The branch that must approve it: the receiver of a transfer, the supplier of a stock request.
     */
    public function approvingBranchId(): int
    {
        return (int) ($this->isStockRequest() ? $this->from_branch_id : $this->to_branch_id);
    }

    /**
     * Active users who work at the branch: their default branch or an assigned one.
     *
     * @return Collection<int, User>
     */
    public function branchUsers(int $branchId): Collection
    {
        return User::withoutGlobalScopes()
            ->where('tenant_id', $this->tenant_id)
            ->active()
            ->where(function ($query) use ($branchId): void {
                $query->where('default_branch_id', $branchId)
                    ->orWhereHas('branches', fn ($branches) => $branches->where('branch_id', $branchId));
            })
            ->get();
    }

    /**
     * Who can answer this request: users of the approving branch holding
     * 'inventory transfer.approve'. Admin accounts need the permission too.
     *
     * @return Collection<int, User>
     */
    public function approvers(): Collection
    {
        return $this->branchUsers($this->approvingBranchId())
            ->filter(fn (User $user): bool => $user->can('inventory transfer.approve'))
            ->values();
    }

    /**
     * Active users of the requesting branch who confirm what a stock request
     * actually delivered — the same 'inventory transfer.approve' permission.
     *
     * @return Collection<int, User>
     */
    public function receivers(): Collection
    {
        return $this->branchUsers((int) $this->to_branch_id)
            ->filter(fn (User $user): bool => $user->can('inventory transfer.approve'))
            ->values();
    }

    /**
     * What the given user, working as the given branch, may do with this
     * transfer right now — shared by the web view and the mobile API so both
     * offer exactly the same buttons.
     *
     * @return array{can_approve: bool, can_confirm_receipt: bool, can_reject: bool, can_cancel: bool}
     */
    public function actionsFor(?User $user, mixed $branchId): array
    {
        $branchId = (int) $branchId;
        $mayApprove = (bool) $user?->can('inventory transfer.approve');
        $canApprove = $this->isAwaitingApproval() && $this->approvingBranchId() === $branchId && $mayApprove;
        $canConfirm = $this->isAwaitingReceipt() && (int) $this->to_branch_id === $branchId && $mayApprove;
        $canCancel = $this->isAwaitingApproval()
            && $this->initiatingBranchId() === $branchId
            && ($user?->can('inventory transfer.create') || (int) $this->created_by === (int) $user?->id);

        return [
            'can_approve' => $canApprove,
            'can_confirm_receipt' => $canConfirm,
            'can_reject' => $canApprove || $canConfirm,
            'can_cancel' => $canCancel,
        ];
    }

    /**
     * Who has to act next, by name: the approvers while requested, the
     * receivers once a stock request is dispatched.
     *
     * @return array<int, string>
     */
    public function waitingOnUserNames(): array
    {
        return match (true) {
            $this->isAwaitingApproval() => $this->approvers()->pluck('name')->all(),
            $this->isAwaitingReceipt() => $this->receivers()->pluck('name')->all(),
            default => [],
        };
    }

    public function isAwaitingApproval(): bool
    {
        return $this->status === 'requested';
    }

    /**
     * A stock request the supplier approved; the requesting branch still has to
     * confirm the quantity received before any stock moves.
     */
    public function isAwaitingReceipt(): bool
    {
        return $this->status === 'dispatched';
    }

    /**
     * The branch whose turn it is: the approver while requested, the receiver
     * of a stock request once dispatched. Null when nobody has to act.
     */
    public function actingBranchId(): ?int
    {
        return match ($this->status) {
            'requested' => $this->approvingBranchId(),
            'dispatched' => (int) $this->to_branch_id,
            default => null,
        };
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    /**
     * Transfers waiting on the given branch: requests it has to approve and
     * dispatched stock requests whose receipt it has to confirm.
     */
    public function scopeAwaitingApprovalBy($query, $branchId)
    {
        return $query->where(function ($q) use ($branchId): void {
            $q->where(fn ($send) => $send->where('status', 'requested')->where('type', self::TYPE_SEND)->where('to_branch_id', $branchId))
                ->orWhere(fn ($request) => $request->where('status', 'requested')->where('type', self::TYPE_REQUEST)->where('from_branch_id', $branchId))
                ->orWhere(fn ($receipt) => $receipt->where('status', 'dispatched')->where('to_branch_id', $branchId));
        });
    }

    public static function scopeCurrentBranch($query)
    {
        return $query->where('branch_id', session('branch_id'));
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /** @return HasMany<InventoryTransferItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(InventoryTransferItem::class);
    }

    /** @return HasMany<Journal, $this> */
    public function journals(): HasMany
    {
        return $this->hasMany(Journal::class, 'model_id')->where('model', 'InventoryTransfer');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /** @return BelongsTo<User, $this> */
    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** @return BelongsTo<Branch, $this> */
    public function fromBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'from_branch_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function toBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'to_branch_id');
    }
}
