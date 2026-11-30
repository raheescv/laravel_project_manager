<?php

use App\Actions\RentOut\ExtendAction;
use App\Actions\RentOut\UpdateExtendAction;
use App\Actions\RentOut\VacateAction;
use App\Enums\Property\PropertyStatus;
use App\Enums\RentOut\RentOutStatus;
use App\Models\Property;
use App\Models\RentOut;
use App\Models\RentOutExtend;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * An agreement's lifecycle status follows its dates: whenever the end date or
 * vacate date changes, Occupied / Vacated / Expired is re-derived.
 */
beforeEach(function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $this->tenantId = $user->tenant_id;
    session(['branch_id' => 1]);

    $customerId = DB::table('accounts')->insertGetId([
        'tenant_id' => $this->tenantId, 'name' => 'Tenant '.Str::random(6), 'account_type' => 'asset',
    ]);
    $groupId = DB::table('property_groups')->insertGetId([
        'tenant_id' => $this->tenantId, 'branch_id' => 1, 'name' => 'Group '.Str::random(6),
    ]);
    $buildingId = DB::table('property_buildings')->insertGetId([
        'tenant_id' => $this->tenantId, 'branch_id' => 1, 'property_group_id' => $groupId, 'name' => 'Tower '.Str::random(6),
    ]);
    $typeId = DB::table('property_types')->insertGetId([
        'tenant_id' => $this->tenantId, 'name' => 'Studio '.Str::random(6),
    ]);
    $this->propertyId = DB::table('properties')->insertGetId([
        'tenant_id' => $this->tenantId,
        'branch_id' => 1,
        'property_group_id' => $groupId,
        'property_building_id' => $buildingId,
        'property_type_id' => $typeId,
        'number' => '101',
        'ownership' => 'Owner',
        'status' => PropertyStatus::Occupied->value,
    ]);

    $this->makeRentOut = fn (array $attributes) => DB::table('rent_outs')->insertGetId(array_merge([
        'tenant_id' => $this->tenantId,
        'branch_id' => 1,
        'property_id' => $this->propertyId,
        'property_group_id' => $groupId,
        'property_building_id' => $buildingId,
        'property_type_id' => $typeId,
        'account_id' => $customerId,
        'agreement_type' => 'rental',
        'rent' => 5000,
        'start_date' => now()->subYear()->toDateString(),
        'end_date' => now()->addYear()->toDateString(),
        'status' => RentOutStatus::Occupied->value,
    ], $attributes));
});

function rentOutStatus(int $id): RentOutStatus
{
    return RentOut::withoutGlobalScopes()->findOrFail($id)->status;
}

it('reopens a vacated agreement when the vacate date moves into the future', function () {
    $id = ($this->makeRentOut)([
        'status' => RentOutStatus::Vacated->value,
        'vacate_date' => now()->subDay()->toDateString(),
    ]);
    DB::table('properties')->where('id', $this->propertyId)->update(['status' => PropertyStatus::Vacant->value]);

    $result = (new VacateAction())->execute($id, now()->addMonth()->toDateString());

    expect($result['success'])->toBeTrue()
        ->and(rentOutStatus($id))->toBe(RentOutStatus::Occupied)
        ->and(Property::withoutGlobalScopes()->find($this->propertyId)->status)->toBe(PropertyStatus::Occupied);
});

it('reopens a vacated agreement when the vacate date is cleared', function () {
    $id = ($this->makeRentOut)([
        'status' => RentOutStatus::Vacated->value,
        'vacate_date' => now()->subDay()->toDateString(),
    ]);

    (new VacateAction())->execute($id, null);

    expect(rentOutStatus($id))->toBe(RentOutStatus::Occupied);
});

it('marks the agreement expired when the vacate date is cleared after the end date passed', function () {
    $id = ($this->makeRentOut)([
        'status' => RentOutStatus::Vacated->value,
        'end_date' => now()->subMonth()->toDateString(),
        'vacate_date' => now()->subMonth()->toDateString(),
    ]);

    (new VacateAction())->execute($id, null);

    expect(rentOutStatus($id))->toBe(RentOutStatus::Expired);
});

it('keeps an agreement occupied when a future vacate date changes', function () {
    $id = ($this->makeRentOut)(['vacate_date' => now()->addMonths(2)->toDateString()]);

    (new VacateAction())->execute($id, now()->addMonths(3)->toDateString());

    expect(rentOutStatus($id))->toBe(RentOutStatus::Occupied);
});

it('reactivates an expired agreement when it is extended', function () {
    $id = ($this->makeRentOut)([
        'status' => RentOutStatus::Expired->value,
        'end_date' => now()->subDay()->toDateString(),
    ]);

    $result = (new ExtendAction())->execute([
        'rent_out_id' => $id,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addYear()->toDateString(),
        'rent_amount' => 5000,
        'payment_mode' => 'cash',
    ]);

    expect($result['success'])->toBeTrue($result['message'])
        ->and(rentOutStatus($id))->toBe(RentOutStatus::Occupied);
});

it('expires the agreement when its latest extension is corrected to an end date in the past', function () {
    $id = ($this->makeRentOut)([]);
    $extend = RentOutExtend::withoutGlobalScopes()->create([
        'tenant_id' => $this->tenantId,
        'branch_id' => 1,
        'rent_out_id' => $id,
        'start_date' => now()->subYear()->toDateString(),
        'end_date' => now()->addYear()->toDateString(),
        'rent_amount' => 5000,
        'payment_mode' => 'cash',
    ]);

    $result = (new UpdateExtendAction())->execute([
        'start_date' => now()->subYear()->toDateString(),
        'end_date' => now()->subDay()->toDateString(),
        'rent_amount' => 5000,
        'payment_mode' => 'cash',
    ], $extend->id);

    expect($result['success'])->toBeTrue($result['message'])
        ->and(rentOutStatus($id))->toBe(RentOutStatus::Expired);
});

it('leaves bookings and cancelled agreements alone when dates change', function (RentOutStatus $status) {
    $id = ($this->makeRentOut)(['status' => $status->value]);

    RentOut::withoutGlobalScopes()->findOrFail($id)->update(['end_date' => now()->subDay()->toDateString()]);

    expect(rentOutStatus($id))->toBe($status);
})->with([RentOutStatus::Booked, RentOutStatus::Cancelled]);
