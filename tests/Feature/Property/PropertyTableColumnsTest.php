<?php

use App\Exports\PropertyExport;
use App\Livewire\Property\Property\Table;
use App\Models\Property;
use App\Models\PropertyBuilding;
use App\Models\PropertyGroup;
use App\Models\PropertyType;
use App\Models\UserPreference;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Support\PosWorld;

/**
 * Every unit field can be switched on from the property list's Columns menu;
 * the extra ones stay hidden until the user opts in.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    session(['branch_id' => $this->world->branch->id]);
    $this->actingAs($this->world->user);

    $tenantId = $this->world->tenant->id;
    $group = PropertyGroup::create(['tenant_id' => $tenantId, 'name' => 'PTC Group']);
    $building = PropertyBuilding::create([
        'tenant_id' => $tenantId, 'branch_id' => $this->world->branch->id,
        'property_group_id' => $group->id, 'name' => 'PTC Tower',
    ]);
    $type = PropertyType::create(['tenant_id' => $tenantId, 'name' => 'PTC 2 BHK']);

    Property::create([
        'tenant_id' => $tenantId, 'branch_id' => $this->world->branch->id,
        'property_group_id' => $group->id, 'property_building_id' => $building->id,
        'property_type_id' => $type->id, 'number' => 'PTC-101', 'code' => 'CODE-PTC-101',
        'kahramaa' => 'KH-PTC-101', 'btu_number' => 'BTU-PTC-101', 'size' => 125.5,
        'remark' => 'Corner unit facing the park',
    ]);
});

it('hides the extra property fields by default', function (): void {
    Livewire::test(Table::class)
        ->assertSee('PTC-101')
        ->assertSee('Gas Meter No')
        ->assertDontSee('CODE-PTC-101')
        ->assertDontSee('KH-PTC-101')
        ->assertDontSee('Corner unit facing the park');
});

it('shows an extra property field once the user switches it on', function (): void {
    Livewire::test(Table::class)
        ->set('columns.code', true)
        ->set('columns.kahramaa', true)
        ->set('columns.btu_number', true)
        ->set('columns.size', true)
        ->set('columns.remark', true)
        ->assertSee(['CODE-PTC-101', 'KH-PTC-101', 'BTU-PTC-101', '125.50', 'Corner unit facing the park']);

    expect(UserPreference::getValue('property.table.columns'))
        ->toMatchArray(['code' => true, 'kahramaa' => true, 'water_number' => false]);
});

it('renders with every column switched on', function (): void {
    Livewire::test(Table::class)
        ->set('columns', array_fill_keys(array_keys((new Table())->columnLabels), true))
        ->assertOk()
        ->assertSee(['PTC-101', 'CODE-PTC-101', 'Created At']);
});

it('exports every property field for the listed properties', function (): void {
    $this->freezeTime();
    Excel::fake();
    $this->world->user->givePermissionTo(config('permission.models.permission')::firstOrCreate(['name' => 'property.export', 'guard_name' => 'web']));

    Livewire::test(Table::class)
        ->call('export')
        ->assertOk();

    Excel::assertDownloaded('properties_'.now()->timestamp.'.xlsx', function (PropertyExport $export): bool {
        $rows = $export->query()->get();
        $exported = array_combine($export->headings(), $export->map($rows->first()));

        return $rows->pluck('number')->all() === ['PTC-101']
            && count($export->headings()) === count($export->map($rows->first()))
            && $exported['Branch'] === $this->world->branch->name
            && $exported['Code'] === 'CODE-PTC-101'
            && $exported['Group'] === 'PTC Group'
            && $exported['Building'] === 'PTC Tower'
            && $exported['Kahramaa'] === 'KH-PTC-101'
            && $exported['Size'] === '125.50'
            && $exported['Remark'] === 'Corner unit facing the park';
    });
});
