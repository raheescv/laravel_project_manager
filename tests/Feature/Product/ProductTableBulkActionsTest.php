<?php

use App\Livewire\Product\Table;
use App\Models\Brand;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;

/** Puts the product on a completed sale, so it counts as "used in sales". */
function sellProductForBulkDelete(PosWorld $world, Product $product): void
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
 * The product list's floating bulk bar: shown only with a selection, and able
 * to flip the "is selling" flag on every selected product at once.
 */
beforeEach(function (): void {
    Queue::fake();
    $this->world = PosWorld::create();
    foreach (['product.edit', 'product.delete'] as $permission) {
        $this->world->user->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
    }
    $this->actingAs($this->world->user);
    session(['branch_id' => $this->world->branch->id]);
});

it('shows the floating bulk bar only when products are selected', function (): void {
    Livewire::test(Table::class)
        ->assertDontSeeHtml('product-bulk-bar"')
        ->set('selected', [$this->world->product->id])
        ->assertSeeHtml('class="product-bulk-bar"')
        ->assertSee('Mark as not selling');
});

it('marks the selected products as not selling and back', function (): void {
    $product = $this->world->product;
    $product->update(['is_selling' => true]);

    Livewire::test(Table::class)
        ->set('selected', [$product->id])
        ->call('updateSelling', false)
        ->assertSet('selected', [])
        ->assertDispatched('success');

    expect((bool) $product->fresh()->is_selling)->toBeFalse();

    Livewire::test(Table::class)
        ->set('selected', [$product->id])
        ->call('updateSelling', true);

    expect((bool) $product->fresh()->is_selling)->toBeTrue();
});

it('refuses a bulk selling update with nothing selected', function (): void {
    Livewire::test(Table::class)
        ->call('updateSelling', false)
        ->assertDispatched('error');

    expect((bool) Product::find($this->world->product->id)->is_selling)->toBeTrue();
});

it('no longer offers delete in the top toolbar', function (): void {
    Livewire::test(Table::class)
        ->assertDontSeeHtml('title="Delete Selected"');
});

it('forbids a bulk selling update without edit permission', function (): void {
    $this->world->user->revokePermissionTo('product.edit');

    Livewire::test(Table::class)
        ->set('selected', [$this->world->product->id])
        ->call('updateSelling', false)
        ->assertForbidden();
});

it('marks the selected products as favorite and back', function (): void {
    $product = $this->world->product;
    $product->update(['is_favorite' => true]);

    Livewire::test(Table::class)
        ->set('selected', [$product->id])
        ->assertSee('Remove from favorites')
        ->call('updateFavorite', false)
        ->assertSet('selected', [])
        ->assertDispatched('success');

    expect((bool) $product->fresh()->is_favorite)->toBeFalse();

    Livewire::test(Table::class)
        ->set('selected', [$product->id])
        ->call('updateFavorite', true);

    expect((bool) $product->fresh()->is_favorite)->toBeTrue();
});

it('forbids a bulk favorite update without edit permission', function (): void {
    $this->world->user->revokePermissionTo('product.edit');

    Livewire::test(Table::class)
        ->set('selected', [$this->world->product->id])
        ->call('updateFavorite', true)
        ->assertForbidden();
});

it('bulk deletes a whole family by removing the variants before the head', function (): void {
    $head = $this->world->product;
    $head->update(['size' => '41']);
    $variants = collect(['42', '43'])->map(fn (string $size) => Product::factory()->variantOf($head, $size)->create());

    Livewire::test(Table::class)
        ->set('selected', [$head->id, ...$variants->pluck('id')->all()])
        ->call('delete')
        ->assertSet('selected', [])
        ->assertDispatched('success')
        ->assertNotDispatched('warning');

    expect(Product::find($head->id))->toBeNull()
        ->and(Product::whereIn('id', $variants->pluck('id'))->count())->toBe(0);
});

it('skips a head whose variants were not selected and still deletes the rest', function (): void {
    $head = $this->world->product;
    $head->update(['size' => '41']);
    $keptVariant = Product::factory()->variantOf($head, '42')->create();
    $deletedVariant = Product::factory()->variantOf($head, '43')->create();

    Livewire::test(Table::class)
        ->set('selected', [$head->id, $deletedVariant->id])
        ->call('delete')
        ->assertDispatched('success')
        ->assertDispatched('warning');

    expect(Product::find($deletedVariant->id))->toBeNull()
        ->and(Product::find($head->id))->not->toBeNull()
        ->and(Product::find($keptVariant->id))->not->toBeNull();
});

it('skips a product already used in sales and still deletes the rest', function (): void {
    $used = $this->world->product;
    sellProductForBulkDelete($this->world, $used);
    $unused = Product::factory()->create(['tenant_id' => $this->world->tenant->id, 'unit_id' => $this->world->product->unit_id, 'department_id' => $this->world->product->department_id, 'main_category_id' => $this->world->product->main_category_id, 'name' => 'Unused Product']);

    Livewire::test(Table::class)
        ->set('selected', [$used->id, $unused->id])
        ->call('delete')
        ->assertDispatched('success')
        ->assertDispatched('warning');

    expect(Product::find($used->id))->not->toBeNull()
        ->and(Product::find($unused->id))->toBeNull();
});

it('still lets a product already used in sales be updated', function (): void {
    $used = $this->world->product;
    sellProductForBulkDelete($this->world, $used);

    Livewire::test(Table::class)
        ->set('selected', [$used->id])
        ->call('updateSelling', false)
        ->assertDispatched('success');

    expect((bool) $used->fresh()->is_selling)->toBeFalse();
});

it('shows the linked brand even when the legacy brand text column is filled', function (): void {
    $brand = Brand::query()->create(['tenant_id' => $this->world->tenant->id, 'name' => 'Linked Brand']);
    $this->world->product->update(['brand_id' => $brand->id]);
    Product::retrieved(fn (Product $product) => $product->setRawAttributes([...$product->getAttributes(), 'brand' => 'Legacy Text'], true));

    Livewire::test(Table::class)
        ->assertOk()
        ->assertSee('Linked Brand');
});

it('select all picks only the filtered products, so delete leaves the rest', function (): void {
    $attributes = ['tenant_id' => $this->world->tenant->id, 'unit_id' => $this->world->product->unit_id, 'department_id' => $this->world->product->department_id, 'main_category_id' => $this->world->product->main_category_id];
    $brand = Brand::query()->create(['tenant_id' => $this->world->tenant->id, 'name' => 'Filtered Brand']);
    $branded = Product::factory()->create([...$attributes, 'brand_id' => $brand->id, 'name' => 'Branded One']);
    $brandedToo = Product::factory()->create([...$attributes, 'brand_id' => $brand->id, 'name' => 'Branded Two']);
    $other = Product::factory()->create([...$attributes, 'name' => 'Unbranded']);

    $component = Livewire::test(Table::class)
        ->set('brand_id', $brand->id)
        ->set('selectAll', true);

    expect(collect($component->get('selected'))->map(fn ($id) => (int) $id)->sort()->values()->all())
        ->toBe(collect([$branded->id, $brandedToo->id])->sort()->values()->all());

    $component->call('delete')->assertDispatched('success');

    expect(Product::find($branded->id))->toBeNull()
        ->and(Product::find($brandedToo->id))->toBeNull()
        ->and(Product::find($other->id))->not->toBeNull()
        ->and(Product::find($this->world->product->id))->not->toBeNull();
});

it('keeps a select all selection in step with the filters', function (): void {
    $attributes = ['tenant_id' => $this->world->tenant->id, 'unit_id' => $this->world->product->unit_id, 'department_id' => $this->world->product->department_id, 'main_category_id' => $this->world->product->main_category_id];
    $brand = Brand::query()->create(['tenant_id' => $this->world->tenant->id, 'name' => 'Filtered Brand']);
    $branded = Product::factory()->create([...$attributes, 'brand_id' => $brand->id, 'name' => 'Branded One']);
    Product::factory()->create([...$attributes, 'name' => 'Unbranded']);

    $component = Livewire::test(Table::class)
        ->set('selectAll', true)
        ->set('brand_id', $brand->id);

    expect(collect($component->get('selected'))->map(fn ($id) => (int) $id)->all())->toBe([$branded->id]);

    $component->call('clearFilter', 'brand_id');

    expect(count($component->get('selected')))->toBe(Product::query()->product()->count());
});
