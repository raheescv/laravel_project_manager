<?php

use App\Actions\Product\Inventory\StockCheck\CreateStockCheckAction;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Scopes\AssignedBranchScope;
use App\Models\StockCheck;
use App\Models\StockCheckItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;

/**
 * The stock check screen corrects a counted product's cost, MRP and barcode in
 * place — prices only for holders of the dedicated price permission — and can
 * re-read one pending item's recorded quantity from the branch's live stock.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create(stock: 20);
    $this->actingAs($this->world->user);
    session(['branch_id' => $this->world->branch->id, 'tenant_id' => $this->world->tenant->id]);

    $this->grant = function (string $name): void {
        $this->world->user->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));
    };
    ($this->grant)('inventory.stock check');

    $response = (new CreateStockCheckAction())->execute([
        'branch_id' => $this->world->branch->id,
        'title' => 'Year end count',
        'date' => now()->toDateString(),
    ], $this->world->user->id);

    $this->stockCheck = StockCheck::findOrFail($response['data']['id']);
    $this->item = StockCheckItem::where('stock_check_id', $this->stockCheck->id)->firstOrFail();
    $this->productUrl = fn (?int $itemId = null): string => $this->world->url("/inventory/stock-check/{$this->stockCheck->id}/items/".($itemId ?? $this->item->id).'/product');
    $this->refreshUrl = fn (): string => $this->world->url("/inventory/stock-check/{$this->stockCheck->id}/items/{$this->item->id}/refresh");

    $this->branchInventory = fn (int $productId): Inventory => Inventory::withoutGlobalScope(AssignedBranchScope::class)
        ->where('product_id', $productId)
        ->where('branch_id', $this->world->branch->id)
        ->whereNull('employee_id')
        ->firstOrFail();

    $this->addStockedProduct = function (float $quantity): Product {
        $product = Product::create([
            'type' => 'product',
            'name' => 'Extra '.Str::random(6),
            'code' => 'X'.Str::upper(Str::random(6)),
            'unit_id' => $this->world->product->unit_id,
            'department_id' => $this->world->product->department_id,
            'main_category_id' => $this->world->product->main_category_id,
            'mrp' => 30,
            'created_by' => $this->world->user->id,
            'updated_by' => $this->world->user->id,
        ]);

        DB::table('inventories')->insert([
            'tenant_id' => $this->world->tenant->id,
            'branch_id' => $this->world->branch->id,
            'product_id' => $product->id,
            'quantity' => $quantity,
            'batch' => (string) Str::uuid(),
            'cost' => 12,
            'barcode_prefix' => '',
            'barcode_number' => (string) random_int(10000000, 99999999),
            'created_by' => $this->world->user->id,
            'updated_by' => $this->world->user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $product;
    };
});

it('lets a price-permitted user change cost and mrp, carrying the cost to the branch stock', function (): void {
    ($this->grant)('inventory.stock check price edit');

    $this->putJson(($this->productUrl)(), ['cost' => 14.5, 'mrp' => 59])
        ->assertOk()
        ->assertJsonPath('success', true);

    $product = $this->world->product->fresh();
    expect((float) $product->cost)->toBe(14.5)
        ->and((float) $product->mrp)->toBe(59.0)
        ->and((float) ($this->branchInventory)($product->id)->cost)->toBe(14.5);
});

it('refuses cost and mrp changes without the price permission', function (): void {
    $this->putJson(($this->productUrl)(), ['cost' => 99])->assertForbidden();
    $this->putJson(($this->productUrl)(), ['mrp' => 99])->assertForbidden();

    expect((float) $this->world->product->fresh()->mrp)->toBe(50.0);
});

it('updates the barcode on the product and its inventory rows without the price permission', function (): void {
    $this->putJson(($this->productUrl)(), ['barcode_number' => '  77889900  '])
        ->assertOk()
        ->assertJsonPath('data.barcode_number', '77889900')
        ->assertJsonMissingPath('data.cost')
        ->assertJsonMissingPath('data.mrp');

    expect($this->world->product->fresh()->barcode_number)->toBe('77889900')
        ->and(($this->branchInventory)($this->world->product->id)->barcode_number)->toBe('77889900');
});

it('rejects a barcode already used by another product', function (): void {
    $other = ($this->addStockedProduct)(1);
    $other->update(['barcode_number' => '55550000']);

    $this->putJson(($this->productUrl)(), ['barcode_number' => '55550000'])
        ->assertJsonPath('success', false);

    expect($this->world->product->fresh()->barcode_number)->not->toBe('55550000');
});

it('will not touch an item of another stock check', function (): void {
    ($this->grant)('inventory.stock check price edit');
    $foreignItemId = StockCheckItem::max('id') + 1000;

    $this->putJson(($this->productUrl)($foreignItemId), ['mrp' => 1])
        ->assertJsonPath('success', false);
});

it('refreshes one item\'s recorded quantity from current stock', function (): void {
    ($this->branchInventory)($this->world->product->id)->update(['quantity' => 7]);
    $otherProduct = ($this->addStockedProduct)(4);
    $otherItem = StockCheckItem::create([
        'stock_check_id' => $this->stockCheck->id,
        'inventory_id' => ($this->branchInventory)($otherProduct->id)->id,
        'product_id' => $otherProduct->id,
        'physical_quantity' => 0,
        'recorded_quantity' => 1,
        'status' => 'pending',
    ]);

    $this->postJson(($this->refreshUrl)())
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.recorded_quantity', fn ($quantity) => (float) $quantity === 7.0);

    expect((float) $this->item->fresh()->recorded_quantity)->toBe(7.0)
        ->and((float) $otherItem->fresh()->recorded_quantity)->toBe(1.0);
});

it('leaves a completed item at the quantity it was reconciled with', function (): void {
    $this->item->update(['status' => 'completed']);
    ($this->branchInventory)($this->world->product->id)->update(['quantity' => 3]);

    $this->postJson(($this->refreshUrl)())->assertJsonPath('success', false);

    expect((float) $this->item->fresh()->recorded_quantity)->toBe(20.0);
});

it('refuses to refresh an item of a stock check that is no longer pending', function (): void {
    $this->stockCheck->update(['status' => 'completed']);

    $this->postJson(($this->refreshUrl)())->assertJsonPath('success', false);
});

it('will not refresh an item of another stock check', function (): void {
    $this->postJson($this->world->url("/inventory/stock-check/{$this->stockCheck->id}/items/".(StockCheckItem::max('id') + 1000).'/refresh'))
        ->assertJsonPath('success', false);
});

it('lists each item with its product cost, mrp and editable barcode', function (): void {
    ($this->grant)('inventory.stock check price edit');
    $this->world->product->update(['cost' => 11, 'barcode_number' => '12340000']);

    $this->getJson($this->world->url("/inventory/stock-check/{$this->stockCheck->id}/items?status=pending"))
        ->assertOk()
        ->assertJsonPath('data.data.0.barcode_number', '12340000')
        ->assertJsonPath('data.data.0.cost', fn ($cost) => (float) $cost === 11.0)
        ->assertJsonPath('data.data.0.mrp', fn ($mrp) => (float) $mrp === 50.0);
});

it('reports each item\'s live branch stock so a changed item can be spotted', function (): void {
    $itemsUrl = $this->world->url("/inventory/stock-check/{$this->stockCheck->id}/items?status=pending");

    $this->getJson($itemsUrl)
        ->assertJsonPath('data.data.0.live_quantity', fn ($quantity) => (float) $quantity === 20.0)
        ->assertJsonPath('data.data.0.recorded_quantity', fn ($quantity) => (float) $quantity === 20.0);

    ($this->branchInventory)($this->world->product->id)->update(['quantity' => 13]);

    $this->getJson($itemsUrl)
        ->assertJsonPath('data.data.0.live_quantity', fn ($quantity) => (float) $quantity === 13.0)
        ->assertJsonPath('data.data.0.recorded_quantity', fn ($quantity) => (float) $quantity === 20.0);
});

it('keeps cost and mrp out of the item list without the price permission', function (): void {
    $this->getJson($this->world->url("/inventory/stock-check/{$this->stockCheck->id}/items?status=pending"))
        ->assertOk()
        ->assertJsonPath('data.data.0.product_id', $this->world->product->id)
        ->assertJsonMissingPath('data.data.0.cost')
        ->assertJsonMissingPath('data.data.0.mrp');
});
