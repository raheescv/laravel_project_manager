<?php

use App\Livewire\Settings\MaintenanceTechnicianDesignations;
use App\Models\Designation;
use App\Models\User;
use App\Support\MaintenanceOptions;
use Livewire\Livewire;
use Tests\Support\PosWorld;

/**
 * Settings → Maintenance Settings picks the designations offered as technicians;
 * every maintenance "Technician" picker then lists only those employees.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    session(['branch_id' => $this->world->branch->id]);
    $this->actingAs($this->world->user);

    $permission = config('permission.models.permission');
    $this->world->user->givePermissionTo($permission::firstOrCreate(['name' => 'maintenance.assign', 'guard_name' => 'web']));

    $this->technician = Designation::create(['tenant_id' => $this->world->tenant->id, 'name' => 'Technician']);
    $this->salesman = Designation::create(['tenant_id' => $this->world->tenant->id, 'name' => 'Salesman']);
});

function maintenanceEmployee(Designation $designation, string $name): User
{
    $employee = User::factory()->create([
        'tenant_id' => test()->world->tenant->id,
        'type' => 'employee',
        'name' => $name,
        'designation_id' => $designation->id,
        'is_active' => 1,
    ]);
    $employee->branches()->create(['branch_id' => test()->world->branch->id]);

    return $employee;
}

it('toggles a technician designation on and off with a tap', function (): void {
    Livewire::test(MaintenanceTechnicianDesignations::class)
        ->call('toggle', $this->technician->id)
        ->assertSee('lists only employees with a selected designation');
    expect(MaintenanceOptions::technicianDesignationIds())->toBe([$this->technician->id]);

    Livewire::test(MaintenanceTechnicianDesignations::class)->call('toggle', $this->technician->id);
    expect(MaintenanceOptions::technicianDesignationIds())->toBe([]);
});

it('is closed to users without the assign permission', function (): void {
    $this->actingAs(User::factory()->create(['tenant_id' => $this->world->tenant->id]));

    Livewire::test(MaintenanceTechnicianDesignations::class)->assertForbidden();
});

it('offers every user until a designation is chosen', function (): void {
    maintenanceEmployee($this->technician, 'Tom Fixer');
    maintenanceEmployee($this->salesman, 'Sam Seller');

    expect(MaintenanceOptions::technicianListUrl())->toBe(route('users::list'));
    expect(MaintenanceOptions::technicians()->pluck('name'))->toContain('Tom Fixer', 'Sam Seller');
});

it('narrows the technician pickers to the chosen designations', function (): void {
    maintenanceEmployee($this->technician, 'Tom Fixer');
    maintenanceEmployee($this->salesman, 'Sam Seller');
    MaintenanceOptions::saveTechnicianDesignationIds([$this->technician->id]);

    $url = MaintenanceOptions::technicianListUrl();
    expect($url)->toContain('type=employee')->toContain('designation_ids='.$this->technician->id);

    $names = collect($this->withSession(['branch_id' => $this->world->branch->id])
        ->getJson($this->world->url(parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY)))
        ->json('items'))->pluck('name');
    expect($names)->toContain('Tom Fixer')->not->toContain('Sam Seller');

    expect(MaintenanceOptions::technicians()->pluck('name'))->toContain('Tom Fixer')->not->toContain('Sam Seller');
});

it('keeps an already assigned technician in the server-rendered list', function (): void {
    $seller = maintenanceEmployee($this->salesman, 'Sam Seller');
    MaintenanceOptions::saveTechnicianDesignationIds([$this->technician->id]);

    expect(MaintenanceOptions::technicians([$seller->id])->pluck('name'))->toContain('Sam Seller');
});

it('loads the narrowed URL into the create and technician pages', function (): void {
    $permission = config('permission.models.permission');
    foreach (['maintenance.create', 'maintenance.technician view'] as $name) {
        $this->world->user->givePermissionTo($permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));
    }
    MaintenanceOptions::saveTechnicianDesignationIds([$this->technician->id]);

    foreach (['/property/maintenance/create', '/property/maintenance/technician'] as $path) {
        $this->withSession(['branch_id' => $this->world->branch->id])
            ->get($this->world->url($path))
            ->assertOk()
            ->assertSee('maintenanceTechnicianUrl', false)
            ->assertSee('designation_ids='.$this->technician->id, false);
    }
});
