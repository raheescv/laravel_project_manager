<?php

use App\Models\Configuration;
use App\Support\ModuleAccess;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;

/**
 * Kitchen Production belongs to the POS Module (restaurants): other systems
 * neither reach its pages nor list its permissions under Settings → Roles.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    $this->world->user->givePermissionTo(Permission::findOrCreate('kitchen production.view', 'web'));
    $this->world->user->givePermissionTo(Permission::findOrCreate('inventory.view', 'web'));
});

function setKitchenSystem(PosWorld $world, ?string $system): void
{
    $system === null
        ? Configuration::where('tenant_id', $world->tenant->id)->where('key', 'active_module')->delete()
        : Configuration::updateOrCreate(['tenant_id' => $world->tenant->id, 'key' => 'active_module'], ['value' => $system]);
}

it('is part of the POS Module only', function (?string $system, bool $expected): void {
    setKitchenSystem($this->world, $system);

    expect(ModuleAccess::kitchenProduction())->toBe($expected)
        ->and((ModuleAccess::permissionFilter())('kitchen production.view'))->toBe($expected);
})->with([
    'no system chosen' => [null, true],
    'POS Module' => ['POS Module', true],
    'Property Management Module' => ['Property Management Module', false],
    'Tailor Module' => ['Tailor Module', false],
]);

it('shows the page and menu link for a POS tenant', function (): void {
    setKitchenSystem($this->world, 'POS Module');

    $this->actingAs($this->world->user)->get($this->world->url('/kitchen-production'))
        ->assertOk()
        ->assertSee('/kitchen-production"', false);
});

it('hides the page and menu link for a Property tenant', function (): void {
    setKitchenSystem($this->world, 'Property Management Module');

    $this->actingAs($this->world->user)->get($this->world->url('/kitchen-production'))->assertNotFound();
    $this->actingAs($this->world->user)->get($this->world->url('/inventory'))
        ->assertOk()
        ->assertDontSee('/kitchen-production"', false);
});
