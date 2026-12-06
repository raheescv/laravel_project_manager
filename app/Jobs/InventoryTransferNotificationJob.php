<?php

namespace App\Jobs;

use App\Events\NotificationCreatedEvent;
use App\Jobs\Middleware\RunInTenant;
use App\Models\InventoryTransfer;
use App\Models\User;
use App\Notifications\InventoryTransferNotification;
use App\Services\TenantService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

/**
 * Keeps both branches of an approval-based transfer informed: a new request goes
 * to the branch that has to approve it, and the answer (approved / rejected) goes
 * back to the branch that raised it. A cancelled request tells the approving
 * branch it no longer has to act.
 *
 * The link is built at dispatch time — a queue worker has no request, so route()
 * there would point at the wrong tenant host.
 */
class InventoryTransferNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const EVENT_REQUESTED = 'requested';

    public const EVENT_APPROVED = 'approved';

    public const EVENT_REJECTED = 'rejected';

    public const EVENT_CANCELLED = 'cancelled';

    /** The supplier approved a stock request; the requesting branch must confirm receipt. */
    public const EVENT_DISPATCHED = 'dispatched';

    /** The requesting branch confirmed what arrived; stock moved. */
    public const EVENT_RECEIVED = 'received';

    /** The requesting branch refused a dispatched stock request. */
    public const EVENT_RECEIPT_REJECTED = 'receipt_rejected';

    public function __construct(
        public int $transferId,
        public string $event,
        public ?string $link = null,
        public ?int $actorId = null,
        public ?int $tenantId = null,
    ) {
        $this->tenantId ??= app(TenantService::class)->getCurrentTenantId();
    }

    /**
     * Queue the notification once the surrounding transaction commits, so a
     * rolled-back approval never tells anyone it happened.
     */
    public static function notify(InventoryTransfer $transfer, string $event, ?int $actorId): void
    {
        self::dispatch(
            (int) $transfer->id,
            $event,
            route('inventory::transfer::view', $transfer->id),
            $actorId,
            $transfer->tenant_id ? (int) $transfer->tenant_id : null,
        )->afterCommit();
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new RunInTenant($this->tenantId)];
    }

    public function handle(): void
    {
        if (! $this->tenantId) {
            return;
        }

        $transfer = InventoryTransfer::withoutGlobalScopes()
            ->where('tenant_id', $this->tenantId)
            ->with('fromBranch:id,name', 'toBranch:id,name', 'items')
            ->find($this->transferId);

        if (! $transfer) {
            return;
        }

        [$title, $content] = $this->message($transfer);

        foreach ($this->recipients($transfer) as $user) {
            $user->notify(new InventoryTransferNotification($title, $content, $this->link, (int) $transfer->id));

            if ($user->is_browser_notification_enabled) {
                event(new NotificationCreatedEvent(
                    userId: $user->id,
                    title: $title,
                    content: $content,
                    link: $this->link,
                ));
            }
        }
    }

    /**
     * Who hears about this event, minus whoever caused it: the users who have to
     * act next (approvers, receivers), otherwise the other branch's users.
     *
     * @return Collection<int, User>
     */
    public function recipients(InventoryTransfer $transfer): Collection
    {
        $users = match ($this->event) {
            self::EVENT_REQUESTED => $transfer->approvers(),
            self::EVENT_DISPATCHED => $this->withCreator($transfer, $transfer->receivers()),
            self::EVENT_CANCELLED => $this->viewers($transfer->branchUsers($transfer->approvingBranchId()), $transfer),
            self::EVENT_RECEIVED, self::EVENT_RECEIPT_REJECTED => $this->viewers($transfer->branchUsers((int) $transfer->from_branch_id), $transfer),
            default => $this->viewers($this->withCreator($transfer, $transfer->branchUsers($transfer->initiatingBranchId())), $transfer),
        };

        return $users
            ->reject(fn (User $user): bool => $this->actorId && $user->id === $this->actorId)
            ->unique('id')
            ->values();
    }

    /**
     * @param  Collection<int, User>  $users
     * @return Collection<int, User>
     */
    private function withCreator(InventoryTransfer $transfer, Collection $users): Collection
    {
        if ($users->contains('id', (int) $transfer->created_by)) {
            return $users;
        }
        $creator = User::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->active()->find($transfer->created_by);

        return $creator ? $users->push($creator) : $users;
    }

    /**
     * @param  Collection<int, User>  $users
     * @return Collection<int, User>
     */
    private function viewers(Collection $users, InventoryTransfer $transfer): Collection
    {
        return $users->filter(fn (User $user): bool => $user->is_admin || $user->id === (int) $transfer->created_by || $user->can('inventory transfer.view'));
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function message(InventoryTransfer $transfer): array
    {
        $from = $transfer->fromBranch?->name ?? 'Source branch';
        $to = $transfer->toBranch?->name ?? 'Destination branch';
        $isRequest = $transfer->isStockRequest();
        $noun = $isRequest ? 'Stock Request' : 'Stock Transfer';
        $number = '#'.$transfer->id;
        $lines = $transfer->items->count();
        $quantity = $this->formatQuantity($transfer->items->sum('quantity'));
        $requestedQuantity = $this->formatQuantity($transfer->items->sum(fn ($item) => $item->requested_quantity ?? $item->quantity));
        $approvedQuantity = $this->formatQuantity($transfer->items->sum(fn ($item) => $item->approved_quantity ?? $item->quantity));
        $approvingBranch = $isRequest ? $from : $to;
        $initiatingBranch = $isRequest ? $to : $from;
        $note = $transfer->response_note ? ' Note: '.$transfer->response_note : '';
        $receivedNote = $transfer->received_note ? ' Note: '.$transfer->received_note : '';

        return match ($this->event) {
            self::EVENT_REQUESTED => $isRequest
                ? ['New Stock Request', "{$to} requested {$lines} item(s), {$quantity} qty from {$from} ({$number}). Set the quantity to deliver and approve it."]
                : ['Incoming Stock Transfer', "{$from} is sending {$lines} item(s), {$quantity} qty to {$to} ({$number}). Verify the quantity received and approve it."],
            self::EVENT_DISPATCHED => ['Stock Request Approved', "{$from} approved {$number}: {$quantity} of {$requestedQuantity} qty will be delivered to {$to}. Confirm the quantity received to move the stock.{$note}"],
            self::EVENT_RECEIVED => ['Stock Received', "{$to} confirmed receipt of {$number}: {$quantity} of {$approvedQuantity} qty moved from {$from} to {$to}.{$receivedNote}"],
            self::EVENT_RECEIPT_REJECTED => ['Stock Receipt Rejected', "{$to} rejected receipt of {$number}. No stock was moved.{$receivedNote}"],
            self::EVENT_APPROVED => ["{$noun} Approved", "{$approvingBranch} approved {$number}: {$quantity} of {$requestedQuantity} qty moved from {$from} to {$to}.{$note}"],
            self::EVENT_REJECTED => ["{$noun} Rejected", "{$approvingBranch} rejected {$number}. No stock was moved.{$note}"],
            self::EVENT_CANCELLED => ["{$noun} Cancelled", "{$initiatingBranch} cancelled {$number}. No action is needed."],
            default => [$noun, "{$number} was updated."],
        };
    }

    private function formatQuantity(float|int $quantity): string
    {
        return rtrim(rtrim(number_format((float) $quantity, 3, '.', ''), '0'), '.');
    }
}
