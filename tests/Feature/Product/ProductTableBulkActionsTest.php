<?php

use App\Livewire\Product\Table;
use App\Models\Product;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;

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
