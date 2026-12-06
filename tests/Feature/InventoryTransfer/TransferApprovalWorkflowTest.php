<?php

use App\Actions\InventoryTransfer\ApproveAction;
use App\Actions\InventoryTransfer\CancelRequestAction;
use App\Actions\InventoryTransfer\RejectAction;
use App\Jobs\InventoryTransferNotificationJob;
use App\Livewire\InventoryTransfer\Page;
use App\Livewire\InventoryTransfer\Table;
use App\Livewire\InventoryTransfer\View;
use App\Livewire\Settings\ProductConfiguration;
use App\Models\Configuration;
use App\Models\Inventory;
use App\Models\InventoryTransfer;
use App\Models\User;
use App\Models\UserHasBranch;
use App\Support\TenantCache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;

beforeEach(function (): void {
    Queue::fake();
    $this->world = PosWorld::create(stock: 10);
    $this->toBranch = $this->world->addBranch('Doha Branch', 'DB');
    TenantCache::forget('branches');
    foreach (['inventory transfer.create', 'inventory transfer.edit', 'inventory transfer.view', 'inventory transfer.approve', 'configuration.settings'] as $permission) {
        $this->world->user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }
    $this->actingAs($this->world->user);
    session(['branch_id' => $this->world->branch->id, 'branch_name' => $this->world->branch->name]);
});

function approvalStock(int $productId, int $branchId): float
{
    return (float) Inventory::query()
        ->withoutGlobalScopes()
        ->where('product_id', $productId)
        ->where('branch_id', $branchId)
        ->whereNull('employee_id')
        ->value('quantity');
}

function approvalInventoryId(PosWorld $world, int $branchId): int
{
    return (int) Inventory::query()
        ->withoutGlobalScopes()
        ->where('product_id', $world->product->id)
        ->where('branch_id', $branchId)
        ->whereNull('employee_id')
        ->value('id');
}

function useApprovalMethod(): void
{
    Configuration::updateOrCreate(['key' => 'inventory_transfer_method'], ['value' => 'approval']);
}

function requestedTransfer(PosWorld $world, int $fromBranchId, int $toBranchId, string $type, float $quantity = 4): InventoryTransfer
{
    $transfer = InventoryTransfer::create([
        'tenant_id' => $world->tenant->id,
        'date' => now()->toDateString(),
        'branch_id' => $type === InventoryTransfer::TYPE_REQUEST ? $toBranchId : $fromBranchId,
        'type' => $type,
        'from_branch_id' => $fromBranchId,
        'to_branch_id' => $toBranchId,
        'status' => 'requested',
        'created_by' => $world->user->id,
        'updated_by' => $world->user->id,
    ]);
    $transfer->items()->create([
        'product_id' => $world->product->id,
        'inventory_id' => approvalInventoryId($world, $fromBranchId),
        'quantity' => $quantity,
    ]);

    return $transfer;
}

it('defaults to the direct method and moves the stock on transfer', function (): void {
    expect(InventoryTransfer::requiresApproval())->toBeFalse();

    Livewire::test(Page::class)
        ->set('inventory_transfers.to_branch_id', $this->toBranch->id)
        ->call('selectItem', approvalInventoryId($this->world, $this->world->branch->id))
        ->assertSee('Transfer')
        ->assertDontSee('Send Request')
        ->call('save', 'completed');

    expect(InventoryTransfer::query()->value('status'))->toBe('completed')
        ->and(approvalStock($this->world->product->id, $this->world->branch->id))->toBe(9.0)
        ->and(approvalStock($this->world->product->id, $this->toBranch->id))->toBe(101.0);
    Queue::assertNotPushed(InventoryTransferNotificationJob::class);
});

it('saves the transfer method from product settings', function (): void {
    Livewire::test(ProductConfiguration::class)
        ->assertSet('inventory_transfer_method', 'direct')
        ->set('inventory_transfer_method', 'approval')
        ->call('save');

    expect(Configuration::where('key', 'inventory_transfer_method')->value('value'))->toBe('approval')
        ->and(InventoryTransfer::requiresApproval())->toBeTrue();
});

it('sends a transfer as a request under the approval method without moving stock', function (): void {
    useApprovalMethod();

    $component = Livewire::test(Page::class)
        ->set('inventory_transfers.to_branch_id', $this->toBranch->id)
        ->call('selectItem', approvalInventoryId($this->world, $this->world->branch->id))
        ->assertSee('Send Request')
        ->call('save', 'completed');

    expect(InventoryTransfer::count())->toBe(0);

    $component->call('save', 'requested');

    $transfer = InventoryTransfer::firstOrFail();
    expect($transfer->status)->toBe('requested')
        ->and($transfer->type)->toBe(InventoryTransfer::TYPE_SEND)
        ->and($transfer->approvingBranchId())->toBe($this->toBranch->id)
        ->and(approvalStock($this->world->product->id, $this->world->branch->id))->toBe(10.0)
        ->and(approvalStock($this->world->product->id, $this->toBranch->id))->toBe(100.0);
    Queue::assertPushed(InventoryTransferNotificationJob::class, fn ($job) => $job->event === 'requested' && $job->transferId === $transfer->id);
});

it('lets the receiving branch approve a partial quantity and moves only that', function (): void {
    $transfer = requestedTransfer($this->world, $this->world->branch->id, $this->toBranch->id, InventoryTransfer::TYPE_SEND, 4);
    $itemId = $transfer->items()->value('id');

    $response = (new ApproveAction())->execute($transfer->id, [$itemId => 3], $this->world->user->id, $this->toBranch->id, 'one damaged');

    $transfer->refresh();
    $item = $transfer->items()->first();
    expect($response['success'])->toBeTrue()
        ->and($transfer->status)->toBe('completed')
        ->and($transfer->approved_by)->toBe($this->world->user->id)
        ->and($transfer->response_note)->toBe('one damaged')
        ->and((float) $item->requested_quantity)->toBe(4.0)
        ->and((float) $item->quantity)->toBe(3.0)
        ->and(approvalStock($this->world->product->id, $this->world->branch->id))->toBe(7.0)
        ->and(approvalStock($this->world->product->id, $this->toBranch->id))->toBe(103.0);
    Queue::assertPushed(InventoryTransferNotificationJob::class, fn ($job) => $job->event === 'approved');
});

it('refuses approval from the sending branch, above the requested quantity, or with nothing approved', function (): void {
    $transfer = requestedTransfer($this->world, $this->world->branch->id, $this->toBranch->id, InventoryTransfer::TYPE_SEND, 4);
    $itemId = $transfer->items()->value('id');
    $approve = fn (array $quantities, int $branchId) => (new ApproveAction())->execute($transfer->id, $quantities, $this->world->user->id, $branchId);

    expect($approve([$itemId => 4], $this->world->branch->id)['message'])->toContain('Only Doha Branch can approve')
        ->and($approve([$itemId => 5], $this->toBranch->id)['message'])->toContain('cannot be more than the requested 4')
        ->and($approve([$itemId => 0], $this->toBranch->id)['message'])->toContain('Approve at least one item')
        ->and($transfer->refresh()->status)->toBe('requested')
        ->and(approvalStock($this->world->product->id, $this->world->branch->id))->toBe(10.0);
});

it('lets a branch request stock: the supplier approves, then the requester confirms receipt', function (): void {
    session(['branch_id' => $this->toBranch->id, 'branch_name' => $this->toBranch->name]);

    Livewire::test(Page::class, ['type' => InventoryTransfer::TYPE_REQUEST])
        ->assertSet('inventory_transfers.to_branch_id', $this->toBranch->id)
        ->assertSee('Send Request')
        ->set('inventory_transfers.from_branch_id', $this->world->branch->id)
        ->call('selectItem', approvalInventoryId($this->world, $this->world->branch->id))
        ->set('items.'.approvalInventoryId($this->world, $this->world->branch->id).'.quantity', 15)
        ->call('save', 'requested');

    $transfer = InventoryTransfer::firstOrFail();
    expect($transfer->type)->toBe(InventoryTransfer::TYPE_REQUEST)
        ->and($transfer->status)->toBe('requested')
        ->and((int) $transfer->from_branch_id)->toBe($this->world->branch->id)
        ->and($transfer->approvingBranchId())->toBe($this->world->branch->id)
        ->and((float) $transfer->items()->value('quantity'))->toBe(15.0);

    session(['branch_id' => $this->world->branch->id, 'branch_name' => $this->world->branch->name]);
    $itemId = $transfer->items()->value('id');

    Livewire::test(View::class, ['table_id' => $transfer->id])
        ->assertSee('Qty To Deliver')
        ->set('approvedQuantities.'.$itemId, 6)
        ->set('responseNote', 'rest next week')
        ->call('approve');

    $item = $transfer->items()->first();
    expect($transfer->refresh()->status)->toBe('dispatched')
        ->and($transfer->approved_by)->toBe($this->world->user->id)
        ->and((float) $item->requested_quantity)->toBe(15.0)
        ->and((float) $item->approved_quantity)->toBe(6.0)
        ->and(approvalStock($this->world->product->id, $this->world->branch->id))->toBe(10.0)
        ->and(approvalStock($this->world->product->id, $this->toBranch->id))->toBe(100.0);
    Queue::assertPushed(InventoryTransferNotificationJob::class, fn ($job) => $job->event === 'dispatched');

    Livewire::test(View::class, ['table_id' => $transfer->id])
        ->assertDontSee('Confirm Receipt')
        ->assertSee('Waiting for <strong>Doha Branch</strong> to confirm', false);

    session(['branch_id' => $this->toBranch->id, 'branch_name' => $this->toBranch->name]);

    Livewire::test(View::class, ['table_id' => $transfer->id])
        ->assertSee('Confirm Receipt')
        ->assertSee('rest next week')
        ->set('approvedQuantities.'.$itemId, 7)
        ->call('confirmReceipt')
        ->assertDispatched('error')
        ->set('approvedQuantities.'.$itemId, 5)
        ->set('responseNote', '1 short')
        ->call('confirmReceipt');

    $transfer->refresh();
    $item->refresh();
    expect($transfer->status)->toBe('completed')
        ->and($transfer->received_by)->toBe($this->world->user->id)
        ->and($transfer->received_note)->toBe('1 short')
        ->and((float) $item->approved_quantity)->toBe(6.0)
        ->and((float) $item->quantity)->toBe(5.0)
        ->and(approvalStock($this->world->product->id, $this->world->branch->id))->toBe(5.0)
        ->and(approvalStock($this->world->product->id, $this->toBranch->id))->toBe(105.0);
    Queue::assertPushed(InventoryTransferNotificationJob::class, fn ($job) => $job->event === 'received');
});

it('lets the requesting branch reject a dispatched stock request without moving stock', function (): void {
    $transfer = requestedTransfer($this->world, $this->world->branch->id, $this->toBranch->id, InventoryTransfer::TYPE_REQUEST, 4);
    expect((new ApproveAction())->execute($transfer->id, [], $this->world->user->id, $this->world->branch->id, 'sending all')['success'])->toBeTrue();

    expect((new RejectAction())->execute($transfer->id, $this->world->user->id, $this->world->branch->id, 'x')['success'])->toBeFalse();

    $response = (new RejectAction())->execute($transfer->id, $this->world->user->id, $this->toBranch->id, 'never arrived');

    $transfer->refresh();
    expect($response['success'])->toBeTrue()
        ->and($transfer->status)->toBe('rejected')
        ->and($transfer->response_note)->toBe('sending all')
        ->and($transfer->received_note)->toBe('never arrived')
        ->and(approvalStock($this->world->product->id, $this->world->branch->id))->toBe(10.0);
    Queue::assertPushed(InventoryTransferNotificationJob::class, fn ($job) => $job->event === 'receipt_rejected');
});

it('notifies the requesting branch when its stock request is dispatched', function (): void {
    Event::fake();
    $receiver = User::factory()->create(['tenant_id' => $this->world->tenant->id, 'default_branch_id' => $this->toBranch->id, 'is_active' => 1]);
    $receiver->givePermissionTo('inventory transfer.approve');
    $transfer = requestedTransfer($this->world, $this->world->branch->id, $this->toBranch->id, InventoryTransfer::TYPE_REQUEST, 4);
    $transfer->update(['status' => 'dispatched']);

    (new InventoryTransferNotificationJob($transfer->id, 'dispatched', 'http://example.test/t', null, $this->world->tenant->id))->handle();

    expect($receiver->notifications()->count())->toBe(1)
        ->and($receiver->notifications()->first()->data['title'])->toBe('Stock Request Approved')
        ->and($this->world->user->notifications()->count())->toBe(1);
});

it('never completes a stock request directly', function (): void {
    session(['branch_id' => $this->toBranch->id, 'branch_name' => $this->toBranch->name]);

    Livewire::test(Page::class, ['type' => InventoryTransfer::TYPE_REQUEST])
        ->set('inventory_transfers.from_branch_id', $this->world->branch->id)
        ->call('selectItem', approvalInventoryId($this->world, $this->world->branch->id))
        ->call('save', 'completed');

    expect(InventoryTransfer::count())->toBe(0)
        ->and(approvalStock($this->world->product->id, $this->world->branch->id))->toBe(10.0);
});

it('rejects a request without moving stock', function (): void {
    $transfer = requestedTransfer($this->world, $this->world->branch->id, $this->toBranch->id, InventoryTransfer::TYPE_SEND);

    $response = (new RejectAction())->execute($transfer->id, $this->world->user->id, $this->toBranch->id, 'not ordered');

    $transfer->refresh();
    expect($response['success'])->toBeTrue()
        ->and($transfer->status)->toBe('rejected')
        ->and($transfer->rejected_by)->toBe($this->world->user->id)
        ->and($transfer->response_note)->toBe('not ordered')
        ->and(approvalStock($this->world->product->id, $this->toBranch->id))->toBe(100.0);
    Queue::assertPushed(InventoryTransferNotificationJob::class, fn ($job) => $job->event === 'rejected');
});

it('lets only the requesting branch cancel a pending request', function (): void {
    $transfer = requestedTransfer($this->world, $this->world->branch->id, $this->toBranch->id, InventoryTransfer::TYPE_SEND);

    expect((new CancelRequestAction())->execute($transfer->id, $this->world->user->id, $this->toBranch->id)['success'])->toBeFalse()
        ->and((new CancelRequestAction())->execute($transfer->id, $this->world->user->id, $this->world->branch->id)['success'])->toBeTrue()
        ->and($transfer->refresh()->status)->toBe('cancelled');
});

it('notifies the approving branch of a request and the requesting branch of the answer', function (): void {
    Event::fake();
    $makeUser = function (int $branchId, bool $isAdmin = true): User {
        $user = User::factory()->create([
            'tenant_id' => $this->world->tenant->id,
            'default_branch_id' => $branchId,
            'is_admin' => $isAdmin,
            'is_active' => 1,
        ]);
        UserHasBranch::create(['user_id' => $user->id, 'branch_id' => $branchId]);

        return $user;
    };
    $receiver = $makeUser($this->toBranch->id, false);
    $receiver->givePermissionTo('inventory transfer.approve');
    $receiverWithoutPermission = $makeUser($this->toBranch->id);
    $sender = $makeUser($this->world->branch->id);
    $transfer = requestedTransfer($this->world, $this->world->branch->id, $this->toBranch->id, InventoryTransfer::TYPE_SEND);

    (new InventoryTransferNotificationJob($transfer->id, 'requested', 'http://example.test/t', $this->world->user->id, $this->world->tenant->id))->handle();

    expect($receiver->notifications()->count())->toBe(1)
        ->and($receiver->notifications()->first()->data['title'])->toBe('Incoming Stock Transfer')
        ->and($receiverWithoutPermission->notifications()->count())->toBe(0)
        ->and($sender->notifications()->count())->toBe(0)
        ->and($this->world->user->notifications()->count())->toBe(0);

    (new InventoryTransferNotificationJob($transfer->id, 'approved', 'http://example.test/t', $receiver->id, $this->world->tenant->id))->handle();

    expect($sender->notifications()->count())->toBe(1)
        ->and($sender->notifications()->first()->data['title'])->toBe('Stock Transfer Approved')
        ->and($receiverWithoutPermission->notifications()->count())->toBe(0)
        ->and($this->world->user->notifications()->count())->toBe(1)
        ->and($receiver->notifications()->count())->toBe(1);
});

it('lists the requests waiting for this branch to approve', function (): void {
    requestedTransfer($this->world, $this->world->branch->id, $this->toBranch->id, InventoryTransfer::TYPE_SEND);
    requestedTransfer($this->world, $this->toBranch->id, $this->world->branch->id, InventoryTransfer::TYPE_SEND);

    Livewire::test(Table::class)
        ->assertViewHas('awaitingApprovalCount', 1)
        ->call('toggleAwaitingApproval')
        ->assertViewHas('data', fn ($data) => $data->count() === 1 && (int) $data->first()->to_branch_id === $this->world->branch->id);
});

it('names who can approve, and tells a branch user without the permission why they cannot', function (): void {
    $transfer = requestedTransfer($this->world, $this->toBranch->id, $this->world->branch->id, InventoryTransfer::TYPE_REQUEST);
    $this->world->user->revokePermissionTo('inventory transfer.approve');
    session(['branch_id' => $this->toBranch->id, 'branch_name' => $this->toBranch->name]);

    Livewire::test(View::class, ['table_id' => $transfer->id])
        ->assertDontSee('Qty To Deliver')
        ->assertSee('your role does not have the')
        ->assertSee('No one in Doha Branch can approve it yet');

    $approver = User::factory()->create(['tenant_id' => $this->world->tenant->id, 'default_branch_id' => $this->toBranch->id, 'is_active' => 1, 'name' => 'Branch Approver']);
    $approver->givePermissionTo('inventory transfer.approve');

    Livewire::test(View::class, ['table_id' => $transfer->id])
        ->assertSee('Can approve:')
        ->assertSee('Branch Approver');
});

it('blocks a request or transfer between the same branch', function (string $type): void {
    session(['branch_id' => $this->world->branch->id, 'branch_name' => $this->world->branch->name]);
    $sameBranch = (string) $this->world->branch->id;

    $pickedField = $type === InventoryTransfer::TYPE_REQUEST ? 'from_branch_id' : 'to_branch_id';

    Livewire::test(Page::class, ['type' => $type])
        ->set('inventory_transfers.'.$pickedField, $sameBranch)
        ->call('selectItem', approvalInventoryId($this->world, $this->world->branch->id))
        ->call('save', 'requested')
        ->assertDispatched('error');

    expect(InventoryTransfer::count())->toBe(0);
})->with([InventoryTransfer::TYPE_REQUEST, InventoryTransfer::TYPE_SEND]);
