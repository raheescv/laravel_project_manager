<?php

use App\Livewire\RentOut\BookingTable;
use App\Livewire\RentOut\PaymentTable;
use App\Livewire\RentOut\Report\CustomerPropertyTable;
use App\Livewire\RentOut\Table;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantService;
use Livewire\Livewire;

/**
 * Group → Building → Property filters cascade on the server. The views used to
 * send `$wire.set('filterBuilding', id)` and then `$wire.set('filterProperty', '')`
 * in the same tick, and Livewire's mergeQueuedUpdates() dropped the building
 * (every key "starts with" ''), so the Building filter never applied.
 */
beforeEach(function (): void {
    $tenant = Tenant::create(['name' => 'CF Tenant', 'subdomain' => 'cf'.uniqid(), 'is_active' => 1]);
    app(TenantService::class)->setCurrentTenant($tenant);
    session(['tenant_id' => $tenant->id, 'branch_code' => 'B']);

    $user = User::create([
        'tenant_id' => $tenant->id, 'name' => 'CF User', 'type' => 'employee', 'is_admin' => 1,
        'email' => 'cf'.uniqid().'@example.test', 'password' => bcrypt('secret'),
    ]);
    $branch = Branch::create(['tenant_id' => $tenant->id, 'name' => 'CF Branch', 'code' => 'CF']);
    session(['branch_id' => $branch->id]);

    $this->actingAs($user);
});

dataset('filter tables', [
    'sale list' => [Table::class, ['agreementType' => 'lease']],
    'sale bookings' => [BookingTable::class, ['agreementType' => 'lease']],
    'sale payments' => [PaymentTable::class, ['agreementType' => 'lease']],
    'customer property report' => [CustomerPropertyTable::class, []],
]);

it('clears the property when the building changes', function (string $component, array $params): void {
    Livewire::test($component, $params)
        ->set('filterBuilding', '1')
        ->set('filterProperty', '9')
        ->set('filterBuilding', '2')
        ->assertSet('filterBuilding', '2')
        ->assertSet('filterProperty', '');
})->with('filter tables');

it('clears building and property when the group changes', function (string $component, array $params): void {
    Livewire::test($component, $params)
        ->set('filterBuilding', '1')
        ->set('filterProperty', '9')
        ->set('filterGroup', '3')
        ->assertSet('filterGroup', '3')
        ->assertSet('filterBuilding', '')
        ->assertSet('filterProperty', '');
})->with('filter tables');

it('sends only the changed field from the cascade handlers', function (): void {
    $views = glob(resource_path('views/livewire/rent-out/{,*/}*.blade.php'), GLOB_BRACE);

    foreach ($views as $view) {
        $contents = file_get_contents($view);

        expect($contents)
            ->not->toContain("@this.set('filterBuilding', '')", $view)
            ->not->toContain("@this.set('filterProperty', '')", $view)
            ->not->toContain('el.tomSelect', $view);
    }
});
