<?php

use App\Livewire\Service\Table;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;

/** Puts the product on a completed sale, so it counts as "used in sales". */
function sellProduct(PosWorld $world, Product $product): void
{
    $saleId = DB::table('sales')->insertGetId([
        'tenant_id' => $world->tenant->id,
        'branch_id' => $world->branch->id,
        'account_id' => $world->accounts['general_customer'],
        'customer_name' => 'Walk-in Customer',
        'invoice_no' => 'INV-USED-'.$product->id,
        'date' => now()->toDateString(),
        'gross_amount' => 50,
        'status' => 'completed',
        'created_by' => $world->user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('sale_items')->insert([
        'tenant_id' => $world->tenant->id,
        'sale_id' => $saleId,
        'employee_id' => $world->user->id,
        'inventory_id' => (int) $product->inventories()->value('id'),
        'product_id' => $product->id,
        'unit_id' => $product->unit_id,
        'unit_price' => 50,
        'quantity' => 1,
        'discount' => 0,
        'tax' => 0,
        'created_by' => $world->user->id,
        'updated_by' => $world->user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * The service list's floating bulk bar: shown only with a selection, and able
 * to flip the "is selling" and "is favorite" flags on every selected service.
 */
beforeEach(function (): void {
    Queue::fake();
    $this->world = PosWorld::create();
    foreach (['service.edit', 'service.delete'] as $permission) {
        $this->world->user->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
    }
    $this->actingAs($this->world->user);
    session(['branch_id' => $this->world->branch->id]);

    $this->service = $this->world->product;
    $this->service->update(['type' => 'service', 'is_selling' => true, 'is_favorite' => true]);
});

it('shows the floating bulk bar only when services are selected', function (): void {
    Livewire::test(Table::class)
        ->assertDontSeeHtml('class="service-bulk-bar"')
        ->assertDontSeeHtml('title="Delete Selected"')
        ->set('selected', [$this->service->id])
        ->assertSeeHtml('class="service-bulk-bar"')
        ->assertSee('Mark as not selling')
        ->assertSee('Remove from favorites');
});

it('marks the selected services as not selling and back', function (): void {
    Livewire::test(Table::class)
        ->set('selected', [$this->service->id])
        ->call('updateSelling', false)
        ->assertSet('selected', [])
        ->assertDispatched('success');

    expect((bool) $this->service->fresh()->is_selling)->toBeFalse();

    Livewire::test(Table::class)
        ->set('selected', [$this->service->id])
        ->call('updateSelling', true);

    expect((bool) $this->service->fresh()->is_selling)->toBeTrue();
});

it('marks the selected services as not favorite and back', function (): void {
    Livewire::test(Table::class)
        ->set('selected', [$this->service->id])
        ->call('updateFavorite', false)
        ->assertSet('selected', [])
        ->assertDispatched('success');

    expect((bool) $this->service->fresh()->is_favorite)->toBeFalse();

    Livewire::test(Table::class)
        ->set('selected', [$this->service->id])
        ->call('updateFavorite', true);

    expect((bool) $this->service->fresh()->is_favorite)->toBeTrue();
});

it('refuses a bulk update with nothing selected', function (): void {
    Livewire::test(Table::class)
        ->call('updateFavorite', false)
        ->assertDispatched('error');

    expect((bool) $this->service->fresh()->is_favorite)->toBeTrue();
});

it('forbids a bulk update without service edit permission', function (): void {
    $this->world->user->revokePermissionTo('service.edit');

    Livewire::test(Table::class)
        ->set('selected', [$this->service->id])
        ->call('updateSelling', false)
        ->assertForbidden();
});

it('skips a service already used in sales and still deletes the rest', function (): void {
    sellProduct($this->world, $this->service);
    $unused = Product::factory()->create(['tenant_id' => $this->world->tenant->id, 'unit_id' => $this->world->product->unit_id, 'department_id' => $this->world->product->department_id, 'main_category_id' => $this->world->product->main_category_id, 'type' => 'service', 'name' => 'Unused Service']);

    Livewire::test(Table::class)
        ->set('selected', [$this->service->id, $unused->id])
        ->call('delete')
        ->assertSet('selected', [])
        ->assertDispatched('success')
        ->assertDispatched('warning');

    expect(Product::find($this->service->id))->not->toBeNull()
        ->and(Product::find($unused->id))->toBeNull();
});

it('select all picks only the filtered services, so delete leaves the rest', function (): void {
    $attributes = ['tenant_id' => $this->world->tenant->id, 'unit_id' => $this->service->unit_id, 'department_id' => $this->service->department_id, 'main_category_id' => $this->service->main_category_id, 'type' => 'service'];
    $haircut = Product::factory()->create([...$attributes, 'name' => 'Haircut Classic']);
    $haircutKids = Product::factory()->create([...$attributes, 'name' => 'Haircut Kids']);
    $facial = Product::factory()->create([...$attributes, 'name' => 'Facial Gold']);

    $component = Livewire::test(Table::class)
        ->set('search', 'Haircut')
        ->set('selectAll', true);

    expect(collect($component->get('selected'))->map(fn ($id) => (int) $id)->sort()->values()->all())
        ->toBe(collect([$haircut->id, $haircutKids->id])->sort()->values()->all());

    $component->call('delete')->assertDispatched('success');

    expect(Product::find($haircut->id))->toBeNull()
        ->and(Product::find($haircutKids->id))->toBeNull()
        ->and(Product::find($facial->id))->not->toBeNull()
        ->and(Product::find($this->service->id))->not->toBeNull();
});

it('narrows a select all selection when the filter changes', function (): void {
    $attributes = ['tenant_id' => $this->world->tenant->id, 'unit_id' => $this->service->unit_id, 'department_id' => $this->service->department_id, 'main_category_id' => $this->service->main_category_id, 'type' => 'service'];
    $haircut = Product::factory()->create([...$attributes, 'name' => 'Haircut Classic']);
    Product::factory()->create([...$attributes, 'name' => 'Facial Gold']);

    $component = Livewire::test(Table::class)
        ->set('selectAll', true)
        ->set('search', 'Haircut');

    expect(collect($component->get('selected'))->map(fn ($id) => (int) $id)->all())->toBe([$haircut->id]);
});
