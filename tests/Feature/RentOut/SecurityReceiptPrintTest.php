<?php

use App\Livewire\RentOut\Tabs\PaymentTab;
use App\Livewire\RentOut\Tabs\SecurityTab;
use App\Models\Account;
use App\Models\Branch;
use App\Models\Property;
use App\Models\PropertyBuilding;
use App\Models\PropertyGroup;
use App\Models\PropertyType;
use App\Models\RentOut;
use App\Models\RentOutSecurity;
use App\Models\RentOutTransaction;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantService;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

beforeEach(function (): void {
    $this->user = User::factory()->create(['type' => 'employee']);
    $tenant = Tenant::find($this->user->tenant_id);
    app(TenantService::class)->setCurrentTenant($tenant);
    session(['tenant_id' => $tenant->id, 'branch_code' => 'S']);

    $customer = Account::create(['tenant_id' => $tenant->id, 'account_type' => 'asset', 'name' => 'Essa Alkuwari']);
    $branch = Branch::create(['tenant_id' => $tenant->id, 'name' => 'SR Branch', 'code' => 'SR']);
    session(['branch_id' => $branch->id]);
    $group = PropertyGroup::create(['tenant_id' => $tenant->id, 'name' => 'SR Group']);
    $building = PropertyBuilding::create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'property_group_id' => $group->id, 'name' => 'TOWER A']);
    $type = PropertyType::create(['tenant_id' => $tenant->id, 'name' => 'SR Type']);
    $property = Property::create([
        'tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'property_group_id' => $group->id,
        'property_building_id' => $building->id, 'property_type_id' => $type->id, 'number' => '505',
    ]);
    $this->rentOut = RentOut::create([
        'tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'account_id' => $customer->id,
        'salesman_id' => $this->user->id, 'property_id' => $property->id, 'property_building_id' => $building->id,
        'property_type_id' => $type->id, 'property_group_id' => $group->id, 'agreement_type' => 'lease',
        'start_date' => now()->toDateString(), 'end_date' => now()->addYear()->toDateString(), 'created_by' => $this->user->id,
    ]);
    $this->security = RentOutSecurity::create([
        'tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'rent_out_id' => $this->rentOut->id,
        'amount' => 157140, 'payment_mode' => 'cheque', 'cheque_no' => '01000188', 'bank_name' => 'QIB',
        'type' => 'deposit', 'status' => 'submitted', 'due_date' => now()->toDateString(), 'created_by' => $this->user->id,
    ]);

    $this->actingAs($this->user);
});

it('renders the security deposit receipt voucher with cheque number and bank', function (): void {
    $this->security->load(['account', 'rentOut.customer', 'rentOut.property', 'rentOut.building']);

    $html = view('print.rentout.security-receipt', [
        'security' => $this->security,
        'rentOut' => $this->security->rentOut,
        'companyName' => 'Astra', 'companyAddress' => '', 'companyPhone' => '', 'companyEmail' => '', 'companyWebsite' => '', 'companyLogo' => null,
    ])->render();

    expect($html)
        ->toContain('Security Deposit Receipt Voucher')
        ->toContain('157,140.00')
        ->toContain('Essa Alkuwari')
        ->toContain('505 (TOWER A)')
        ->toContain('Cheque No.')
        ->toContain('01000188')
        ->toContain('QIB')
        ->toContain('Submitted');
});

it('shows the print receipt button and cheque details only with the print permission', function (): void {
    $receiptPath = route('print::rentout::security-receipt', $this->security->id, false);

    Livewire::test(SecurityTab::class, ['rentOutId' => $this->rentOut->id])
        ->assertSee('01000188')
        ->assertSee('QIB')
        ->assertDontSee($receiptPath);

    $tenantHost = 'https://'.Tenant::find($this->user->tenant_id)->subdomain.'.project_manager.test';
    $this->get($tenantHost.$receiptPath)->assertForbidden();

    $this->user->givePermissionTo(Permission::findOrCreate('rent out lease.print', 'web'));

    Livewire::test(SecurityTab::class, ['rentOutId' => $this->rentOut->id])
        ->assertSee($receiptPath);
});

it('keeps security deposit rows out of the payments received list', function (): void {
    $row = fn (string $source, float $credit, float $debit): RentOutTransaction => RentOutTransaction::create([
        'tenant_id' => $this->rentOut->tenant_id, 'branch_id' => $this->rentOut->branch_id, 'rent_out_id' => $this->rentOut->id,
        'date' => now()->toDateString(), 'credit' => $credit, 'debit' => $debit, 'source' => $source,
        'model' => $source === RentOutSecurity::SOURCE ? 'RentOutSecurity' : null, 'created_by' => $this->user->id,
    ]);
    $installment = $row('PaymentTerm', 10000, 0);
    $row(RentOutSecurity::SOURCE, 157140, 0);
    $row(RentOutSecurity::SOURCE, 157140, 0);

    Livewire::test(PaymentTab::class, ['rentOutId' => $this->rentOut->id])
        ->assertViewHas('payments', fn ($payments) => $payments->pluck('id')->all() === [$installment->id])
        ->assertViewHas('sources', fn ($sources) => ! $sources->contains(RentOutSecurity::SOURCE));
});
