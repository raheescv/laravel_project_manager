<?php

use App\Actions\RentOut\Cheque\UpdateStatusAction;
use App\Models\Account;
use App\Models\Branch;
use App\Models\Property;
use App\Models\PropertyBuilding;
use App\Models\PropertyGroup;
use App\Models\PropertyType;
use App\Models\RentOut;
use App\Models\RentOutCheque;
use App\Models\RentOutPaymentTerm;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantService;

/**
 * Clearing a cheque auto-pays a term only when the match is unambiguous.
 * Two terms on the cheque's date used to resolve to whichever row came first,
 * which posted a 250,000 cheque as 17,356.60 against the wrong term.
 */
beforeEach(function (): void {
    $tenant = Tenant::create(['name' => 'CQ Tenant', 'subdomain' => 'cq'.uniqid(), 'is_active' => 1]);
    app(TenantService::class)->setCurrentTenant($tenant);
    session(['tenant_id' => $tenant->id, 'branch_code' => 'C']);

    $user = User::create([
        'tenant_id' => $tenant->id, 'name' => 'CQ User', 'type' => 'employee', 'is_admin' => 1,
        'email' => 'cq'.uniqid().'@example.test', 'password' => bcrypt('secret'),
    ]);
    $customer = Account::create(['tenant_id' => $tenant->id, 'account_type' => 'asset', 'name' => 'CQ Customer']);
    $branch = Branch::create(['tenant_id' => $tenant->id, 'name' => 'CQ Branch', 'code' => 'CQ']);
    session(['branch_id' => $branch->id]);
    $group = PropertyGroup::create(['tenant_id' => $tenant->id, 'name' => 'CQ Group']);
    $building = PropertyBuilding::create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'property_group_id' => $group->id, 'name' => 'CQ Building']);
    $type = PropertyType::create(['tenant_id' => $tenant->id, 'name' => 'CQ Type']);
    $property = Property::create([
        'tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'property_group_id' => $group->id,
        'property_building_id' => $building->id, 'property_type_id' => $type->id, 'number' => 'CQ-101',
    ]);
    $this->rentOut = RentOut::create([
        'tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'account_id' => $customer->id,
        'salesman_id' => $user->id, 'property_id' => $property->id, 'property_building_id' => $building->id,
        'property_type_id' => $type->id, 'property_group_id' => $group->id, 'agreement_type' => 'lease',
        'start_date' => '2026-01-01', 'end_date' => '2027-12-31', 'created_by' => $user->id,
    ]);

    $this->actingAs($user);

    $this->makeTerm = fn (float $amount, string $dueDate = '2026-11-28'): RentOutPaymentTerm => RentOutPaymentTerm::create([
        'tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'rent_out_id' => $this->rentOut->id,
        'amount' => $amount, 'discount' => 0, 'paid' => 0, 'due_date' => $dueDate, 'status' => 'pending',
    ]);
    $this->makeCheque = fn (float $amount, string $date = '2026-11-28'): RentOutCheque => RentOutCheque::create([
        'tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'rent_out_id' => $this->rentOut->id,
        'cheque_no' => (string) random_int(1000000, 9999999), 'bank_name' => 'CQ Bank',
        'amount' => $amount, 'date' => $date, 'status' => 'uncleared',
    ]);
});

it('matches the same-day term whose balance equals the cheque amount', function (): void {
    ($this->makeTerm)(17356.60);
    $largeTerm = ($this->makeTerm)(250000);
    $smallCheque = ($this->makeCheque)(17356.60);
    $largeCheque = ($this->makeCheque)(250000);

    $action = new UpdateStatusAction();

    expect($action->matchingTermFor($largeCheque)?->id)->toBe($largeTerm->id)
        ->and((float) $action->matchingTermFor($smallCheque)?->balance)->toBe(17356.60);
});

it('uses the only same-day term when it can absorb the whole cheque', function (): void {
    $term = ($this->makeTerm)(20000);

    expect((new UpdateStatusAction())->matchingTermFor(($this->makeCheque)(15000))?->id)->toBe($term->id);
});

it('asks for a term instead of posting part of a cheque larger than the term', function (): void {
    $smallTerm = ($this->makeTerm)(17356.60);
    $cheque = ($this->makeCheque)(250000);

    $result = (new UpdateStatusAction())->execute($cheque, 'cleared');

    expect($result['success'])->toBeTrue()
        ->and($result['has_unpaid_terms'] ?? false)->toBeTrue()
        ->and((float) $smallTerm->fresh()->paid)->toBe(0.0);
});

it('asks for a term when several same-day terms differ from the cheque amount', function (): void {
    ($this->makeTerm)(10000);
    ($this->makeTerm)(30000);

    expect((new UpdateStatusAction())->matchingTermFor(($this->makeCheque)(5000)))->toBeNull();
});
