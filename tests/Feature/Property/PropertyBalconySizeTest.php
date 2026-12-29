<?php

use App\Events\FileImportCompleted;
use App\Events\FileImportProgress;
use App\Exports\PropertyExport;
use App\Imports\PropertyImport;
use App\Livewire\Property\Property\Page;
use App\Livewire\Property\Property\Table;
use App\Livewire\RentOut\Page as RentOutPage;
use App\Models\Property;
use App\Models\PropertyBuilding;
use App\Models\PropertyGroup;
use App\Models\PropertyType;
use App\Services\TenantService;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\Support\PosWorld;

/**
 * A unit's balcony size is entered on the property form and follows the unit
 * through the list, export, import and booking unit details.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    session(['branch_id' => $this->world->branch->id]);
    $this->actingAs($this->world->user);
    foreach (['property.create', 'property.edit', 'property.view'] as $permission) {
        $this->world->user->givePermissionTo(config('permission.models.permission')::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
    }

    $tenantId = $this->world->tenant->id;
    $group = PropertyGroup::create(['tenant_id' => $tenantId, 'name' => 'BS Group']);
    $building = PropertyBuilding::create([
        'tenant_id' => $tenantId, 'branch_id' => $this->world->branch->id,
        'property_group_id' => $group->id, 'name' => 'BS Tower',
    ]);
    $type = PropertyType::create(['tenant_id' => $tenantId, 'name' => 'BS 1 BHK']);

    $this->property = Property::create([
        'tenant_id' => $tenantId, 'branch_id' => $this->world->branch->id,
        'property_group_id' => $group->id, 'property_building_id' => $building->id,
        'property_type_id' => $type->id, 'number' => 'BS-101', 'size' => 108.96, 'balcony_size' => 14.25,
    ]);
});

it('saves the balcony size of a new unit', function (): void {
    Livewire::test(Page::class)
        ->assertSee('Balcony Size')
        ->set('formData.number', 'BS-102')
        ->set('formData.property_building_id', $this->property->property_building_id)
        ->set('formData.property_type_id', $this->property->property_type_id)
        ->set('formData.rent', '0')
        ->set('formData.balcony_size', '9.5')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('success');

    expect(Property::where('number', 'BS-102')->firstOrFail()->balcony_size)->toBe('9.50');
});

it('updates and clears the balcony size of an existing unit', function (string $input, ?string $stored): void {
    Livewire::test(Page::class, ['table_id' => $this->property->id])
        ->assertSet('formData.balcony_size', '14.25')
        ->set('formData.balcony_size', $input)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('success');

    expect($this->property->refresh()->balcony_size)->toBe($stored);
})->with([
    'changed' => ['20', '20.00'],
    'cleared' => ['', null],
]);

it('rejects an invalid balcony size', function (string $input): void {
    Livewire::test(Page::class, ['table_id' => $this->property->id])
        ->set('formData.balcony_size', $input)
        ->call('save')
        ->assertHasErrors('formData.balcony_size');

    expect($this->property->refresh()->balcony_size)->toBe('14.25');
})->with(['text' => 'large', 'negative' => '-1']);

it('shows the balcony size in the list, export and booking unit details', function (): void {
    Livewire::test(Table::class)
        ->assertDontSee('14.25')
        ->set('columns.balcony_size', true)
        ->assertSee('14.25');

    $export = new PropertyExport();
    expect(array_combine($export->headings(), $export->map($this->property->refresh()))['Balcony Size'])->toBe('14.25');

    Livewire::test(RentOutPage::class, ['type' => 'Booking', 'agreementType' => 'lease'])
        ->set('rent_outs.property_id', $this->property->id)
        ->assertSeeInOrder(['Balcony size', '14.25 sq.m']);
});

it('shows the balcony size on the property page', function (): void {
    Livewire::test('property.property.view', ['id' => $this->property->id])
        ->assertSeeInOrder(['Balcony size', '14.25']);
});

it('imports the balcony size', function (): void {
    Event::fake([FileImportProgress::class, FileImportCompleted::class]);
    app(TenantService::class)->setCurrentTenant($this->world->tenant);

    $import = new PropertyImport($this->world->user->id, 1, $this->world->branch->id, [
        'number' => 'number', 'property_building_id' => 'building', 'property_type_id' => 'type', 'balcony_size' => 'balcony_size',
    ]);
    $import->collection(collect([collect(['number' => 'BS-103', 'building' => 'BS Tower', 'type' => 'BS 1 BHK', 'balcony_size' => '7.75'])]));

    expect(Property::where('number', 'BS-103')->firstOrFail()->balcony_size)->toBe('7.75');
});

it('carries the sale price through the form, import and export', function (): void {
    Livewire::test(Page::class, ['table_id' => $this->property->id])
        ->set('formData.sale_price', '-1')->call('save')->assertHasErrors('formData.sale_price')
        ->set('formData.sale_price', '1250000')->call('save')->assertHasNoErrors()->assertDispatched('success');

    $export = new PropertyExport();
    expect(array_combine($export->headings(), $export->map($this->property->refresh()))['Sale Price'])->toBe('1250000.00');

    Event::fake([FileImportProgress::class, FileImportCompleted::class]);
    app(TenantService::class)->setCurrentTenant($this->world->tenant);
    (new PropertyImport($this->world->user->id, 1, $this->world->branch->id, [
        'number' => 'number', 'property_building_id' => 'building', 'property_type_id' => 'type', 'sale_price' => 'sale_price', 'upload_type' => 'upload_type',
    ]))->collection(collect([collect(['number' => 'BS-101', 'building' => 'BS Tower', 'type' => 'BS 1 BHK', 'sale_price' => '990000', 'upload_type' => 'update'])]));

    expect($this->property->refresh()->sale_price)->toBe('990000.00');
});
