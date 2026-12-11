<?php

use App\Http\Controllers\InventoryStockAdjustmentController;
use App\Livewire\Inventory\Table;
use App\Models\Inventory;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;

/**
 * Barcode-cart and stock-adjustment actions live in a floating bar that only
 * appears once inventory rows are selected. Both act like carts: items are
 * collected across searches, the selection clears after each add, and the
 * toast links straight to the cart or the stock adjustment page.
 */
beforeEach(function (): void {
    Queue::fake();
    $this->world = PosWorld::create();
    foreach (['inventory.view', 'inventory.barcode cart', 'inventory.stock adjustment'] as $permission) {
        $this->world->user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }
    $this->actingAs($this->world->user);
    session(['branch_id' => $this->world->branch->id]);
    $this->inventoryId = (int) Inventory::query()->where('product_id', $this->world->product->id)->value('id');
});

it('hides the floating bulk bar until rows are selected', function (): void {
    Livewire::test(Table::class)
        ->assertDontSeeHtml('inventory-bulk-bar"')
        ->set('selected', [(string) $this->inventoryId])
        ->assertSeeHtml('inventory-bulk-bar"')
        ->assertSee('Barcode Cart')
        ->assertSee('Stock Adjustment');
});

it('clears the selection and hides the bar', function (): void {
    Livewire::test(Table::class)
        ->set('selected', [(string) $this->inventoryId])
        ->set('selectAll', true)
        ->call('clearSelection')
        ->assertSet('selected', [])
        ->assertSet('selectAll', false)
        ->assertDontSeeHtml('inventory-bulk-bar"');
});

it('unticks the rows after adding them to the barcode cart and links to the cart', function (): void {
    Livewire::test(Table::class)
        ->set('selected', [(string) $this->inventoryId])
        ->call('addSelectedToBarcodeCart')
        ->assertSet('selected', [])
        ->assertDispatched('success', fn (string $event, array $params): bool => $params[0]['link'] === route('inventory::barcode::cart::index'));

    expect(session('cart_items'))->toHaveKey('inventory_'.$this->inventoryId);
});

it('collects rows into the stock adjustment list one add at a time without redirecting', function (): void {
    $secondId = (int) Inventory::query()->whereKeyNot($this->inventoryId)->whereNull('employee_id')->value('id')
        ?: Inventory::query()->create(array_merge(
            Inventory::query()->findOrFail($this->inventoryId)->only(['tenant_id', 'branch_id', 'product_id', 'cost', 'barcode', 'batch']),
            ['quantity' => 3, 'total' => 0, 'barcode' => 'SA-SECOND'],
        ))->id;

    $component = Livewire::test(Table::class)
        ->set('selected', [(string) $this->inventoryId])
        ->call('addSelectedToStockAdjustment')
        ->assertNoRedirect()
        ->assertSet('selected', [])
        ->assertDispatched('success', fn (string $event, array $params): bool => $params[0]['link'] === route('inventory::stock-adjustment'));

    $component->set('selected', [(string) $this->inventoryId, (string) $secondId])
        ->call('addSelectedToStockAdjustment');

    expect(session(InventoryStockAdjustmentController::SESSION_KEY))->toBe([$this->inventoryId, $secondId]);
});

it('hands the collected list to the stock adjustment page and keeps it in sync', function (): void {
    session([InventoryStockAdjustmentController::SESSION_KEY => [$this->inventoryId]]);

    $this->get(route('inventory::stock-adjustment'))
        ->assertOk()
        ->assertSee('content=\'['.$this->inventoryId.']\'', false);

    $this->postJson(route('inventory::stock-adjustment.items'), ['inventory_ids' => []])->assertOk();

    expect(session(InventoryStockAdjustmentController::SESSION_KEY))->toBe([]);
});
