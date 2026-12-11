<?php

use App\Livewire\Settings\VariantConfiguration;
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
