<?php

use App\Actions\RentOut\StatementEntriesAction;
use App\Models\Account;
use App\Models\Branch;
use App\Models\Property;
use App\Models\PropertyBuilding;
use App\Models\PropertyGroup;
use App\Models\PropertyType;
use App\Models\RentOut;
use App\Models\RentOutPaymentTerm;
use App\Models\RentOutTransaction;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantService;

/**
 * The statement of account names every due by its category — never a bare
 * "Rent Due" on a sale — and each printed page carries the ref, unit and
 * page count so a loose page still identifies its agreement.
 */
beforeEach(function (): void {
    $this->tenant = Tenant::create(['name' => 'SOA Tenant', 'subdomain' => 'soa'.uniqid(), 'is_active' => 1]);
    app(TenantService::class)->setCurrentTenant($this->tenant);
    session(['tenant_id' => $this->tenant->id, 'branch_code' => 'S']);

    $this->user = User::create([
        'tenant_id' => $this->tenant->id, 'name' => 'SOA User', 'type' => 'employee', 'is_admin' => 1,
        'email' => 'soa'.uniqid().'@example.test', 'password' => bcrypt('secret'),
    ]);
    $this->branch = Branch::create(['tenant_id' => $this->tenant->id, 'name' => 'SOA Branch', 'code' => 'SO']);
    session(['branch_id' => $this->branch->id]);
    $group = PropertyGroup::create(['tenant_id' => $this->tenant->id, 'name' => 'SOA Group']);
    $building = PropertyBuilding::create(['tenant_id' => $this->tenant->id, 'branch_id' => $this->branch->id, 'property_group_id' => $group->id, 'name' => 'SOA Tower']);
    $type = PropertyType::create(['tenant_id' => $this->tenant->id, 'name' => 'SOA Type']);
    $customer = Account::create(['tenant_id' => $this->tenant->id, 'account_type' => 'asset', 'name' => 'SOA Customer']);
    $property = Property::create([
        'tenant_id' => $this->tenant->id, 'branch_id' => $this->branch->id, 'property_group_id' => $group->id,
        'property_building_id' => $building->id, 'property_type_id' => $type->id, 'number' => 'SOA-1101',
    ]);
    $this->cash = Account::create(['tenant_id' => $this->tenant->id, 'account_type' => 'asset', 'name' => 'SOA Cash']);
    $this->managementFee = Account::create(['tenant_id' => $this->tenant->id, 'account_type' => 'income', 'name' => 'Management Fee']);

    $this->makeRentOut = fn (string $agreementType): RentOut => RentOut::create([
        'tenant_id' => $this->tenant->id, 'branch_id' => $this->branch->id, 'account_id' => $customer->id,
        'salesman_id' => $this->user->id, 'property_id' => $property->id, 'property_building_id' => $building->id,
        'property_type_id' => $type->id, 'property_group_id' => $group->id, 'agreement_type' => $agreementType,
        'start_date' => now()->toDateString(), 'end_date' => now()->addYear()->toDateString(), 'created_by' => $this->user->id,
    ]);

    $this->addTerm = fn (RentOut $rentOut, ?string $label, int $daysAhead = 0): RentOutPaymentTerm => RentOutPaymentTerm::create([
        'tenant_id' => $this->tenant->id, 'branch_id' => $this->branch->id, 'rent_out_id' => $rentOut->id,
        'label' => $label, 'amount' => 1000, 'due_date' => now()->addDays($daysAhead)->toDateString(), 'status' => 'pending',
    ]);

    $this->addServiceRow = fn (RentOut $rentOut, string $group, float $debit, float $credit): RentOutTransaction => RentOutTransaction::create([
        'tenant_id' => $this->tenant->id, 'branch_id' => $this->branch->id, 'rent_out_id' => $rentOut->id,
        'date' => now()->addDays(5)->toDateString(), 'debit' => $debit, 'credit' => $credit, 'account_id' => $this->cash->id,
        'source' => 'Service', 'group' => $group, 'category' => (string) $this->managementFee->id,
        'payment_type' => 'Services', 'created_by' => $this->user->id,
    ]);
});

it('names a sale agreement\'s dues by category instead of rent', function (): void {
    $sale = ($this->makeRentOut)('lease');
    ($this->addTerm)($sale, null);
    ($this->addTerm)($sale, 'rent payment', 1);
    ($this->addTerm)($sale, 'down payment', 2);

    $entries = (new StatementEntriesAction())->execute($sale->load('paymentTerms'));

    expect($entries->pluck('payment_mode')->all())->toBe(['Installment Due', 'Installment Due', 'Down Payment Due']);
});

it('keeps rent due on a rental agreement', function (): void {
    $rental = ($this->makeRentOut)('rental');
    ($this->addTerm)($rental, null);

    $entries = (new StatementEntriesAction())->execute($rental->load('paymentTerms'));

    expect($entries->pluck('payment_mode')->all())->toBe(['Rent Due']);
});

it('lists service charges as category dues and their payments under that category', function (): void {
    $sale = ($this->makeRentOut)('lease');
    ($this->addServiceRow)($sale, 'Service', 500, 0);
    ($this->addServiceRow)($sale, 'Service Payment', 0, 500);

    $entries = (new StatementEntriesAction())->execute($sale->load('paymentTerms'));

    expect($entries->pluck('payment_mode')->all())->toBe(['Management Fee Due', 'SOA Cash'])
        ->and($entries->pluck('category')->all())->toBe(['', 'Management Fee'])
        ->and($entries->sum('debit'))->toBe(500.0)
        ->and($entries->sum('credit'))->toBe(500.0);
});

it('prints the ref, unit and page count in the running footer', function (): void {
    $sale = ($this->makeRentOut)('lease')->load('property', 'building');

    $html = view('print.rentout.partials.statement-footer', ['rentOut' => $sale, 'generatedAt' => now()])->render();

    expect($html)->toContain($sale->reference_no)
        ->toContain('SOA-1101')
        ->toContain('class="pageNumber"')
        ->toContain('class="totalPages"');
});

it('titles the document a statement of account with its generation date', function (): void {
    $sale = ($this->makeRentOut)('lease')->load('customer', 'property', 'building', 'group', 'type', 'paymentTerms');
    $generatedAt = now();

    $html = view('print.rentout.statement', [
        'rentOut' => $sale, 'payments' => collect(), 'fromDate' => null, 'toDate' => null, 'generatedAt' => $generatedAt,
        'companyName' => 'SOA Co', 'companyAddress' => '', 'companyPhone' => '', 'companyEmail' => '', 'companyLogo' => null,
    ])->render();

    expect($html)->toContain('Statement of Account')
        ->not->toContain('Rentout Statement')
        ->toContain(systemDate($generatedAt));
});
