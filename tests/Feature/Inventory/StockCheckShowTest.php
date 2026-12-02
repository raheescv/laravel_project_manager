<?php

use App\Actions\Product\Inventory\StockCheck\CreateStockCheckAction;
use App\Models\StockCheck;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;

/**
 * The show page URL must only ever answer with HTML; its JSON lives on /detail so
 * the browser never caches JSON under the page URL and replays it on back/restore.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create(stock: 5);
    $this->actingAs($this->world->user);
    session(['branch_id' => $this->world->branch->id, 'tenant_id' => $this->world->tenant->id]);
    $this->world->user->givePermissionTo(Permission::firstOrCreate(['name' => 'inventory.stock check', 'guard_name' => 'web']));

    $response = (new CreateStockCheckAction())->execute([
        'branch_id' => $this->world->branch->id,
        'title' => 'Shelf count',
        'date' => now()->toDateString(),
    ], $this->world->user->id);

    $this->stockCheck = StockCheck::findOrFail($response['data']['id']);
});

it('renders the show page as html even when json is requested', function (): void {
    $this->getJson($this->world->url("/inventory/stock-check/{$this->stockCheck->id}"))
        ->assertOk()
        ->assertViewIs('inventory.stock-check-show');
});

it('serves the stock check json from the detail route', function (): void {
    $this->getJson($this->world->url("/inventory/stock-check/{$this->stockCheck->id}/detail"))
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.id', $this->stockCheck->id)
        ->assertJsonPath('data.title', 'Shelf count');
});

it('counts a scanned barcode and returns the product for the scan toast', function (): void {
    $item = App\Models\StockCheckItem::where('stock_check_id', $this->stockCheck->id)->firstOrFail();
    $barcode = App\Models\Inventory::withoutGlobalScope(App\Models\Scopes\AssignedBranchScope::class)->findOrFail($item->inventory_id)->barcode;
    $url = $this->world->url("/inventory/stock-check/{$this->stockCheck->id}/scan-barcode");

    $this->postJson($url, ['barcode' => $barcode])->assertOk();
    $this->postJson($url, ['barcode' => $barcode])
        ->assertOk()
        ->assertJsonPath('data.physical_quantity', '2.00')
        ->assertJsonPath('data.product.id', $item->product_id);
});

it('explains that a barcode added after the check was created is not part of it', function (): void {
    $this->postJson($this->world->url("/inventory/stock-check/{$this->stockCheck->id}/scan-barcode"), ['barcode' => 'NOT-IN-CHECK-999'])
        ->assertJsonPath('success', false);
});

it('lists the most recently scanned item first', function (): void {
    $items = App\Models\StockCheckItem::where('stock_check_id', $this->stockCheck->id)->get();
    $items->each(fn ($item) => $item->forceFill(['updated_at' => now()->subDay()])->saveQuietly());
    $scanned = $items->first();
    $barcode = App\Models\Inventory::withoutGlobalScope(App\Models\Scopes\AssignedBranchScope::class)->findOrFail($scanned->inventory_id)->barcode;

    $this->postJson($this->world->url("/inventory/stock-check/{$this->stockCheck->id}/scan-barcode"), ['barcode' => $barcode])->assertOk();

    $this->getJson($this->world->url("/inventory/stock-check/{$this->stockCheck->id}/items"))
        ->assertOk()
        ->assertJsonPath('data.data.0.id', $scanned->id);
});

it('saves one item physical quantity on its own, as the quantity input does on blur or change', function (): void {
    $items = App\Models\StockCheckItem::where('stock_check_id', $this->stockCheck->id)->get();
    $edited = $items->first();

    $this->putJson($this->world->url("/inventory/stock-check/{$this->stockCheck->id}"), [
        'items' => [['id' => $edited->id, 'physical_quantity' => 4]],
    ])->assertOk()->assertJsonPath('success', true);

    expect((float) $edited->fresh()->physical_quantity)->toBe(4.0)
        ->and($edited->fresh()->status)->toBe('pending');
});
