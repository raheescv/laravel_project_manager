<?php

use App\Livewire\RentOut\Report\ServiceChargeTable;
use App\Livewire\RentOut\Tabs\ServiceChargeModal;
use App\Models\JournalEntry;
use App\Models\Property;
use App\Models\PropertyBuilding;
use App\Models\PropertyGroup;
use App\Models\PropertyType;
use App\Models\RentOutService;
use App\Models\RentOutTransaction;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\PosWorld;

/**
 * A service charge bills the unit and its balcony at their own price per sq meter,
 * and the customer is charged the two together.
 */
beforeEach(function (): void {
    $this->travelTo('2026-12-12');
    $this->world = PosWorld::create();
    session(['branch_id' => $this->world->branch->id]);
    $this->actingAs($this->world->user);
    $this->world->user->givePermissionTo(config('permission.models.permission')::firstOrCreate(['name' => 'rent out service.create', 'guard_name' => 'web']));

    $tenantId = $this->world->tenant->id;
    $branchId = $this->world->branch->id;
    $group = PropertyGroup::create(['tenant_id' => $tenantId, 'name' => 'SB Group']);
    $building = PropertyBuilding::create(['tenant_id' => $tenantId, 'branch_id' => $branchId, 'property_group_id' => $group->id, 'name' => 'SB Tower']);
    $type = PropertyType::create(['tenant_id' => $tenantId, 'name' => 'SB 1 BHK']);
    $customerId = DB::table('accounts')->insertGetId(['tenant_id' => $tenantId, 'name' => 'SB Owner', 'account_type' => 'asset']);

    $this->agreement = function (?float $balconySize) use ($tenantId, $branchId, $group, $building, $type, $customerId): int {
        $property = Property::create([
            'tenant_id' => $tenantId, 'branch_id' => $branchId, 'property_group_id' => $group->id,
            'property_building_id' => $building->id, 'property_type_id' => $type->id,
            'number' => 'SB-101', 'size' => 300.8, 'balcony_size' => $balconySize,
        ]);

        return DB::table('rent_outs')->insertGetId([
            'tenant_id' => $tenantId, 'branch_id' => $branchId, 'property_id' => $property->id,
            'property_group_id' => $group->id, 'property_building_id' => $building->id, 'property_type_id' => $type->id,
            'account_id' => $customerId, 'agreement_type' => 'lease', 'start_date' => '2026-05-25', 'end_date' => '2027-05-24',
        ]);
    };
});

it('adds the balcony to the unit charge', function (): void {
    Livewire::test(ServiceChargeModal::class)
        ->call('openModal', ($this->agreement)(200))
        ->assertSet('noOfDays', 221)
        ->assertSet('perDayPrice', 98.89)
        ->assertSet('unitAmount', 21854.69)
        ->assertSet('balconySize', 200.0)
        ->assertSet('balconyPerDayPrice', 32.88)
        ->assertSet('balconyAmount', 7266.48)
        ->assertSet('amount', 29121.17)
        ->assertSee('Balcony Size')
        ->assertSee('29,121.17')
        ->set('balconyPerSqMeterPrice', '10')
        ->assertSet('balconyPerDayPrice', 65.75)
        ->assertSet('amount', 36385.44)
        ->set('balconyPerSqMeterPrice', '')
        ->assertSet('balconyAmount', 0.0)
        ->assertSet('amount', 21854.69);
});

it('saves the balcony breakdown and posts the total to the ledger', function (): void {
    $rentOutId = ($this->agreement)(200);

    Livewire::test(ServiceChargeModal::class)
        ->call('openModal', $rentOutId)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('success');

    $service = RentOutService::where('rent_out_id', $rentOutId)->sole();
    $transaction = RentOutTransaction::where('rent_out_id', $rentOutId)->sole();
    $entries = JournalEntry::where('journal_id', $transaction->journal_id)->get();

    expect($service->balcony_size)->toBe('200.00')
        ->and($service->balcony_per_square_meter_price)->toBe('5.00')
        ->and($service->balcony_per_day_price)->toBe('32.88')
        ->and($service->balcony_amount)->toBe('7266.48')
        ->and($service->amount)->toBe('29121.17')
        ->and((float) $transaction->debit)->toBe(29121.17)
        ->and($entries)->toHaveCount(2)
        ->and(round((float) $entries->sum('debit'), 2))->toBe(29121.17)
        ->and(round((float) $entries->sum('credit'), 2))->toBe(29121.17);

    Livewire::test(ServiceChargeTable::class)
        ->assertSee('Balcony 200.00')
        ->assertSee('32.88');
});

it('charges the unit alone when it has no balcony', function (): void {
    $rentOutId = ($this->agreement)(null);

    Livewire::test(ServiceChargeModal::class)
        ->call('openModal', $rentOutId)
        ->assertSet('balconyAmount', 0.0)
        ->assertSet('amount', 21854.69)
        ->call('save')
        ->assertDispatched('success');

    $service = RentOutService::where('rent_out_id', $rentOutId)->sole();

    expect($service->amount)->toBe('21854.69')
        ->and($service->balcony_size)->toBeNull()
        ->and($service->balcony_amount)->toBeNull();
});

it('rejects a negative balcony price', function (): void {
    $rentOutId = ($this->agreement)(200);

    Livewire::test(ServiceChargeModal::class)
        ->call('openModal', $rentOutId)
        ->set('balconyPerSqMeterPrice', '-1')
        ->call('save')
        ->assertHasErrors('balconyPerSqMeterPrice');

    expect(RentOutService::where('rent_out_id', $rentOutId)->exists())->toBeFalse();
});
