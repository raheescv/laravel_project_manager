<?php

use App\Livewire\Settings\VariantConfiguration;
use App\Models\Category;
use App\Support\VariantSetup;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;

/**
 * Settings → Product → "Variant Setup": the layer names, values and colours
 * every new product family starts its Variants tab from.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    session(['branch_id' => $this->world->branch->id]);
    $this->actingAs($this->world->user);
});

it('saves layer names and values once for every product', function (): void {
    $this->world->user->givePermissionTo(Permission::firstOrCreate(['name' => 'configuration.settings', 'guard_name' => 'web']));

    Livewire::test(VariantConfiguration::class)
        ->assertSee('Variant Setup')
        ->set('option', 'flavour')
        ->set('newDesign', 'Vanilla, Chocolate, vanilla')->call('addDesign')
        ->assertSet('designs', ['Vanilla', 'Chocolate'])
        ->set('newSize', 'S, M, L')->call('addSize')
        ->call('removeSize', 1)
        ->set('newSize', 'XL')
        ->set('colours', true)
        ->call('save')
        ->assertDispatched('success')
        ->assertSet('newSize', '');

    expect(VariantSetup::current())->toBe([
        'option' => 'Flavour',
        'designs' => ['Vanilla', 'Chocolate'],
        'size_option' => 'Size',
        'sizes' => ['S', 'L', 'XL'],
        'colours' => true,
    ]);

    Livewire::test(VariantConfiguration::class)
        ->assertSet('option', 'Flavour')
        ->assertSet('sizes', ['S', 'L', 'XL']);
});

it('refuses users without the settings permission', function (): void {
    Livewire::test(VariantConfiguration::class)
        ->call('save')
        ->assertForbidden();

    expect(VariantSetup::isConfigured())->toBeFalse();
});

it('gives a category its own setup that its products use before the one for all products', function (): void {
    $this->world->user->givePermissionTo(Permission::firstOrCreate(['name' => 'configuration.settings', 'guard_name' => 'web']));
    VariantSetup::save(['sizes' => ['S', 'M', 'L']]);
    $coloring = Category::create(['name' => 'Hair Coloring']);
    $highlights = Category::create(['name' => 'Highlights', 'parent_id' => $coloring->id]);

    Livewire::test(VariantConfiguration::class)
        ->set('newCategory', (string) $coloring->id)->call('addCategory')
        ->assertSet('scope', (string) $coloring->id)
        ->assertSet('sizes', [])
        ->assertSee('not saved')
        ->set('sizeOption', 'Hair Length')
        ->set('newSize', 'Short, Medium, Long, Extra Long')
        ->call('save')
        ->assertDispatched('success')
        ->assertSee('Hair Coloring')
        ->call('selectScope', '')
        ->assertSet('sizes', ['S', 'M', 'L'])
        ->call('selectScope', (string) $coloring->id)
        ->assertSet('sizeOption', 'Hair Length');

    $product = $this->world->product;
    expect(VariantSetup::forProduct($product)['sizes'])->toBe(['S', 'M', 'L']);

    $product->main_category_id = $coloring->id;
    expect(VariantSetup::forProduct($product))->toMatchArray(['size_option' => 'Hair Length', 'sizes' => ['Short', 'Medium', 'Long', 'Extra Long']]);

    VariantSetup::saveForCategory($highlights->id, ['sizes' => ['Half', 'Full']]);
    $product->sub_category_id = $highlights->id;
    expect(VariantSetup::forProduct($product)['sizes'])->toBe(['Half', 'Full']);

    Livewire::test(VariantConfiguration::class)
        ->call('selectScope', (string) $coloring->id)
        ->call('removeCategory')
        ->assertSet('scope', '');

    expect(array_keys(VariantSetup::categories()))->toBe([$highlights->id]);
});
