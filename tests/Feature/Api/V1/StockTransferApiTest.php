<?php

use App\Jobs\InventoryTransferNotificationJob;
use App\Models\Configuration;
use App\Models\Inventory;
use App\Models\InventoryTransfer;
use App\Models\UserHasBranch;
use App\Support\TenantCache;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;

/**
 * Stock Transfer in the mobile app: send, request, approve, confirm receipt,
 * reject and cancel, all through the web InventoryTransfer actions.
 *
 * @see App\Http\Controllers\Api\V1\StockTransferController
 */
beforeEach(function (): void {
    Queue::fake();
    $this->world = PosWorld::create(stock: 10);
    $this->otherBranch = $this->world->addBranch('Doha Branch', 'DB');
    TenantCache::forget('branches');
    foreach ([$this->world->branch->id, $this->otherBranch->id] as $branchId) {
        UserHasBranch::create(['user_id' => $this->world->user->id, 'branch_id' => $branchId]);
    }
    foreach (['inventory transfer.view', 'inventory transfer.create', 'inventory transfer.approve'] as $name) {
        $this->world->user->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));
    }
    Sanctum::actingAs($this->world->user);

    $this->mainInventoryId = (int) Inventory::query()->withoutGlobalScopes()
        ->where('product_id', $this->world->product->id)->where('branch_id', $this->world->branch->id)->whereNull('employee_id')->value('id');
    $this->api = fn (string $path, ?int $branchId = null): string => $this->world->url('/api/v1/stock-transfer'.$path.(str_contains($path, '?') ? '&' : '?').'branch_id='.($branchId ?? $this->world->branch->id));
});

function apiBranchStock(PosWorld $world, int $branchId): float
{
    return (float) Inventory::query()->withoutGlobalScopes()
        ->where('product_id', $world->product->id)->where('branch_id', $branchId)->whereNull('employee_id')->value('quantity');
}

it('returns the method, this branch and the other branches', function (): void {
    $this->getJson(($this->api)('/meta'))
        ->assertSuccessful()
        ->assertJsonPath('data.method', 'direct')
        ->assertJsonPath('data.requires_approval', false)
        ->assertJsonPath('data.branch.id', $this->world->branch->id)
        ->assertJsonPath('data.branches.0.name', 'Doha Branch')
        ->assertJsonCount(1, 'data.branches');
});

it('completes a direct transfer at once and moves the stock', function (): void {
    $this->postJson(($this->api)(''), [
        'type' => 'send',
        'other_branch_id' => $this->otherBranch->id,
        'items' => [['inventory_id' => $this->mainInventoryId, 'quantity' => 3]],
    ])
        ->assertCreated()
        ->assertJsonPath('message', 'Stock transferred')
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.direction', 'out')
        ->assertJsonPath('data.items.0.quantity', 3);

    expect(apiBranchStock($this->world, $this->world->branch->id))->toBe(7.0)
        ->and(apiBranchStock($this->world, $this->otherBranch->id))->toBe(103.0);
});

it('sends a transfer for approval under Request & Approval and lets the receiver approve a partial quantity', function (): void {
    Configuration::updateOrCreate(['key' => 'inventory_transfer_method'], ['value' => 'approval']);

    $created = $this->postJson(($this->api)(''), [
        'type' => 'send',
        'other_branch_id' => $this->otherBranch->id,
        'items' => [['inventory_id' => $this->mainInventoryId, 'quantity' => 4]],
    ])->assertCreated()->assertJsonPath('data.status', 'requested')->assertJsonPath('data.actions.can_approve', false);
    $id = $created->json('data.id');
    $itemId = $created->json('data.items.0.id');

    $this->getJson(($this->api)('?scope=waiting', $this->otherBranch->id))
        ->assertSuccessful()
        ->assertJsonPath('data.waiting_count', 1)
        ->assertJsonPath('data.data.0.waiting_on_me', true)
        ->assertJsonPath('data.data.0.direction', 'in');

    $this->postJson(($this->api)("/{$id}/approve", $this->otherBranch->id), ['quantities' => [(string) $itemId => 3], 'note' => 'one damaged'])
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.items.0.requested_quantity', 4)
        ->assertJsonPath('data.items.0.quantity', 3)
        ->assertJsonPath('data.response_note', 'one damaged');

    expect(apiBranchStock($this->world, $this->world->branch->id))->toBe(7.0)
        ->and(apiBranchStock($this->world, $this->otherBranch->id))->toBe(103.0);
});

it('runs a stock request through approval and receipt confirmation', function (): void {
    $this->getJson(($this->api)('/inventory?source_branch_id='.$this->world->branch->id.'&search='.urlencode($this->world->product->name), $this->otherBranch->id))
        ->assertSuccessful()
        ->assertJsonPath('data.0.inventory_id', $this->mainInventoryId)
        ->assertJsonPath('data.0.stock', 10);

    $created = $this->postJson(($this->api)('', $this->otherBranch->id), [
        'type' => 'request',
        'other_branch_id' => $this->world->branch->id,
        'items' => [['inventory_id' => $this->mainInventoryId, 'quantity' => 15]],
    ])->assertCreated()->assertJsonPath('data.status', 'requested')->assertJsonPath('data.type', 'request')->assertJsonPath('data.actions.can_cancel', true);
    $id = $created->json('data.id');
    $itemId = (string) $created->json('data.items.0.id');

    $this->postJson(($this->api)("/{$id}/approve", $this->otherBranch->id), ['quantities' => [$itemId => 6]])->assertUnprocessable();

    $this->postJson(($this->api)("/{$id}/approve"), ['quantities' => [$itemId => 6]])
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'dispatched')
        ->assertJsonPath('data.items.0.approved_quantity', 6)
        ->assertJsonPath('data.actions.can_confirm_receipt', false);
    expect(apiBranchStock($this->world, $this->world->branch->id))->toBe(10.0);

    $this->getJson(($this->api)("/{$id}", $this->otherBranch->id))
        ->assertSuccessful()
        ->assertJsonPath('data.actions.can_confirm_receipt', true)
        ->assertJsonPath('data.actions.can_reject', true);

    $this->postJson(($this->api)("/{$id}/confirm-receipt", $this->otherBranch->id), ['quantities' => [$itemId => 7]])
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $message) => str_contains($message, 'cannot be more than the approved 6'));

    $this->postJson(($this->api)("/{$id}/confirm-receipt", $this->otherBranch->id), ['quantities' => [$itemId => 5], 'note' => '1 short'])
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.received_note', '1 short');

    expect(apiBranchStock($this->world, $this->world->branch->id))->toBe(5.0)
        ->and(apiBranchStock($this->world, $this->otherBranch->id))->toBe(105.0);
    Queue::assertPushed(InventoryTransferNotificationJob::class, fn ($job) => $job->event === 'received');
});

it('rejects and cancels without moving stock', function (): void {
    Configuration::updateOrCreate(['key' => 'inventory_transfer_method'], ['value' => 'approval']);
    $payload = ['type' => 'send', 'other_branch_id' => $this->otherBranch->id, 'items' => [['inventory_id' => $this->mainInventoryId, 'quantity' => 2]]];

    $first = $this->postJson(($this->api)(''), $payload)->json('data.id');
    $this->postJson(($this->api)("/{$first}/reject", $this->otherBranch->id), ['note' => 'not ordered'])
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.response_note', 'not ordered');

    $payload['items'][0]['quantity'] = 3;
    $second = $this->postJson(($this->api)(''), $payload)->json('data.id');
    $this->postJson(($this->api)("/{$second}/cancel"))
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'cancelled');

    expect(apiBranchStock($this->world, $this->world->branch->id))->toBe(10.0);
});

it('returns the same transfer when the app retries the same request', function (): void {
    $payload = ['type' => 'request', 'other_branch_id' => $this->world->branch->id, 'items' => [['inventory_id' => $this->mainInventoryId, 'quantity' => 2]]];

    $first = $this->postJson(($this->api)('', $this->otherBranch->id), $payload)->assertCreated()->json('data.id');
    $second = $this->postJson(($this->api)('', $this->otherBranch->id), $payload)->assertCreated()->json('data.id');

    expect($second)->toBe($first)
        ->and(InventoryTransfer::count())->toBe(1);
});

it('refuses the same branch at both ends and gates approval on the permission', function (): void {
    $this->postJson(($this->api)(''), [
        'type' => 'send',
        'other_branch_id' => $this->world->branch->id,
        'items' => [['inventory_id' => $this->mainInventoryId, 'quantity' => 1]],
    ])->assertUnprocessable()->assertJsonPath('message', 'The From Branch and To Branch must be different.');

    $this->world->user->revokePermissionTo('inventory transfer.approve');
    $this->postJson(($this->api)('/1/approve'))->assertForbidden();
});
