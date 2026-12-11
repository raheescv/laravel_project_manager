<?php

use App\Http\Controllers\InventoryBarcodeUpdateController;
use App\Livewire\Inventory\Table;
use App\Models\Inventory;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;

/**
 * Barcode Update collects inventory rows from the list (like the barcode cart
 * and stock adjustment) and gives them new barcode numbers on a Vue page.
 */
beforeEach(function (): void {
    Queue::fake();
    $this->world = PosWorld::create();
    foreach (['inventory.view', 'inventory.barcode update'] as $permission) {
        $this->world->user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }
    $this->actingAs($this->world->user);
    session(['branch_id' => $this->world->branch->id]);
    $this->inventory = Inventory::query()->where('product_id', $this->world->product->id)->firstOrFail();
});

/**
 * Another product with a stock row at the world's branch.
 */
function barcodeUpdateOtherInventory(PosWorld $world, string $barcodeNumber): Inventory
{
    $product = Product::create([
        'tenant_id' => $world->tenant->id,
        'type' => 'product',
        'name' => 'Other Product '.Str::random(6),
        'code' => 'P'.Str::upper(Str::random(6)),
        'unit_id' => $world->product->unit_id,
        'department_id' => $world->product->department_id,
        'main_category_id' => $world->product->main_category_id,
        'mrp' => 10,
        'tax' => 0,
        'created_by' => $world->user->id,
        'updated_by' => $world->user->id,
    ]);

    $id = DB::table('inventories')->insertGetId([
        'tenant_id' => $world->tenant->id,
        'branch_id' => $world->branch->id,
        'product_id' => $product->id,
        'quantity' => 5,
        'batch' => 'General',
        'cost' => 10,
        'barcode_prefix' => '',
        'barcode_number' => $barcodeNumber,
        'created_by' => $world->user->id,
        'updated_by' => $world->user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return Inventory::find($id);
}

it('adds selected rows to the barcode update list from the inventory list', function (): void {
    Livewire::test(Table::class)
        ->set('selected', [(string) $this->inventory->id])
        ->assertSee('Barcode Update')
        ->call('addSelectedToBarcodeUpdate')
        ->assertSet('selected', [])
        ->assertDispatched('success', fn (string $event, array $params): bool => $params[0]['link'] === route('inventory::barcode-update::index'));

    expect(session(InventoryBarcodeUpdateController::SESSION_KEY))->toBe([$this->inventory->id]);
});

it('shows the page with the collected list and looks rows up per batch', function (): void {
    session([InventoryBarcodeUpdateController::SESSION_KEY => [$this->inventory->id]]);

    $this->get($this->world->url('/inventory/barcode-update'))
        ->assertOk()
        ->assertSee('content=\'['.$this->inventory->id.']\'', false);

    $this->getJson($this->world->url('/inventory/barcode-update/items?'.http_build_query(['barcode' => $this->inventory->barcode])))
        ->assertOk()
        ->assertJsonPath('data.0.inventory_id', $this->inventory->id)
        ->assertJsonPath('data.0.barcode_number', $this->inventory->barcode_number);

    $this->getJson($this->world->url('/inventory/barcode-update/items?'.http_build_query(['product_code' => $this->world->product->code])))
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('blocks the page without the barcode update permission', function (): void {
    $this->world->user->revokePermissionTo('inventory.barcode update');

    $this->get($this->world->url('/inventory/barcode-update'))->assertForbidden();
});

it('generates numbers from the barcode counter', function (): void {
    $numbers = $this->postJson($this->world->url('/inventory/barcode-update/generate'), ['count' => 3])
        ->assertOk()
        ->json('data.barcode_numbers');

    expect($numbers)->toHaveCount(3)->and(array_unique($numbers))->toHaveCount(3);
});

it('saves the new barcode and clears the list', function (): void {
    session([InventoryBarcodeUpdateController::SESSION_KEY => [$this->inventory->id]]);

    $this->postJson($this->world->url('/inventory/barcode-update/save'), [
        'items' => [['inventory_id' => $this->inventory->id, 'barcode_number' => 'NEW-12345']],
    ])->assertOk()->assertJsonPath('data.0.barcode', 'NEW-12345');

    expect($this->inventory->fresh()->barcode)->toBe('NEW-12345')
        ->and(session(InventoryBarcodeUpdateController::SESSION_KEY))->toBeNull();
});

it('refuses a barcode that already belongs to another product and changes nothing', function (): void {
    $other = barcodeUpdateOtherInventory($this->world, 'TAKEN-1');
    $original = $this->inventory->barcode;

    $this->postJson($this->world->url('/inventory/barcode-update/save'), [
        'items' => [['inventory_id' => $this->inventory->id, 'barcode_number' => 'TAKEN-1']],
    ])->assertStatus(422)
        ->assertJsonPath('data.0.inventory_id', $this->inventory->id);

    expect($this->inventory->fresh()->barcode)->toBe($original)
        ->and($other->fresh()->barcode)->toBe('TAKEN-1');
});

it('refuses the same new barcode for two different products', function (): void {
    $other = barcodeUpdateOtherInventory($this->world, 'OTHER-1');

    $this->postJson($this->world->url('/inventory/barcode-update/save'), [
        'items' => [
            ['inventory_id' => $this->inventory->id, 'barcode_number' => 'SHARED-9'],
            ['inventory_id' => $other->id, 'barcode_number' => 'SHARED-9'],
        ],
    ])->assertStatus(422)->assertJsonCount(2, 'data');
});

it('rejects barcodes with spaces or symbols', function (): void {
    $this->postJson($this->world->url('/inventory/barcode-update/save'), [
        'items' => [['inventory_id' => $this->inventory->id, 'barcode_number' => 'bad code!']],
    ])->assertStatus(422)->assertJsonValidationErrors('items.0.barcode_number');
});
