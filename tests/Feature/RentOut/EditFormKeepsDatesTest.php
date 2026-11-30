<?php

use App\Actions\RentOut\UpdateAction;
use App\Livewire\RentOut\Page;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

/**
 * Saving the agreement editor must write back only what the user changed.
 * Dates used to round-trip through toArray()'s UTC ISO strings, so every save
 * pulled timestamps back by the UTC offset and date-only fields back a day.
 */
beforeEach(function () {
    $this->originalTimezone = date_default_timezone_get();
    config(['app.timezone' => 'Asia/Qatar']);
    date_default_timezone_set('Asia/Qatar');

    $user = User::factory()->create();
    $this->actingAs($user);
    session(['branch_id' => 1]);
    $tenantId = $user->tenant_id;

    $customerId = DB::table('accounts')->insertGetId([
        'tenant_id' => $tenantId, 'name' => 'Tenant '.Str::random(6), 'account_type' => 'asset',
    ]);
    $groupId = DB::table('property_groups')->insertGetId([
        'tenant_id' => $tenantId, 'branch_id' => 1, 'name' => 'Group '.Str::random(6),
    ]);
    $buildingId = DB::table('property_buildings')->insertGetId([
        'tenant_id' => $tenantId, 'branch_id' => 1, 'property_group_id' => $groupId, 'name' => 'Tower '.Str::random(6),
    ]);
    $typeId = DB::table('property_types')->insertGetId([
        'tenant_id' => $tenantId, 'name' => 'Studio '.Str::random(6),
    ]);
    $propertyId = DB::table('properties')->insertGetId([
        'tenant_id' => $tenantId, 'branch_id' => 1, 'property_group_id' => $groupId,
        'property_building_id' => $buildingId, 'property_type_id' => $typeId, 'number' => '101', 'ownership' => 'Owner',
    ]);

    $this->rentOutId = DB::table('rent_outs')->insertGetId([
        'tenant_id' => $tenantId,
        'branch_id' => 1,
        'property_id' => $propertyId,
        'property_group_id' => $groupId,
        'property_building_id' => $buildingId,
        'property_type_id' => $typeId,
        'account_id' => $customerId,
        'agreement_type' => 'rental',
        'booking_type' => 'new',
        'status' => 'occupied',
        'rent' => 5000,
        'collection_starting_day' => 1,
        'collection_payment_mode' => 'cash',
        'start_date' => '2025-10-01',
        'end_date' => '2035-12-31',
        'vacate_date' => '2035-12-31',
        'actual_move_in_date' => '2025-10-05',
        'submitted_at' => '2025-10-04 05:06:14',
        'completed_at' => '2025-10-22 23:30:25',
    ]);
});

afterEach(function () {
    date_default_timezone_set($this->originalTimezone);
});

it('loads dates and timestamps into the editor in local time', function () {
    Livewire::test(Page::class, ['table_id' => $this->rentOutId, 'agreementType' => 'rental'])
        ->assertSet('rent_outs.end_date', '2035-12-31')
        ->assertSet('rent_outs.vacate_date', '2035-12-31')
        ->assertSet('rent_outs.actual_move_in_date', '2025-10-05')
        ->assertSet('rent_outs.submitted_at', '2025-10-04 05:06:14')
        ->assertSet('rent_outs.completed_at', '2025-10-22 23:30:25');
});

it('changes only the end date when only the end date is edited', function () {
    $form = Livewire::test(Page::class, ['table_id' => $this->rentOutId, 'agreementType' => 'rental'])
        ->set('rent_outs.end_date', '2035-12-30')
        ->get('rent_outs');

    $result = (new UpdateAction())->execute($form, $this->rentOutId);

    $row = DB::table('rent_outs')->find($this->rentOutId);
    expect($result['success'])->toBeTrue($result['message'])
        ->and($row->end_date)->toBe('2035-12-30')
        ->and($row->vacate_date)->toBe('2035-12-31')
        ->and($row->actual_move_in_date)->toBe('2025-10-05')
        ->and($row->submitted_at)->toBe('2025-10-04 05:06:14')
        ->and($row->completed_at)->toBe('2025-10-22 23:30:25');
});
