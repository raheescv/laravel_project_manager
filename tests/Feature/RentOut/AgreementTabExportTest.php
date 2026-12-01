<?php

use App\Exports\RentOut\AgreementPaymentsExport;
use App\Exports\RentOut\AgreementPaymentTermsExport;
use App\Exports\RentOut\AgreementTabExport;
use App\Livewire\RentOut\Tabs\ChequesTab;
use App\Livewire\RentOut\Tabs\CommissionTab;
use App\Livewire\RentOut\Tabs\NotesTab;
use App\Livewire\RentOut\Tabs\PaymentTab;
use App\Livewire\RentOut\Tabs\PaymentTermsTab;
use App\Livewire\RentOut\Tabs\RoiTab;
use App\Livewire\RentOut\Tabs\SecurityTab;
use App\Livewire\RentOut\Tabs\ServicesTab;
use App\Livewire\RentOut\Tabs\TransactionsTab;
use App\Models\Account;
use App\Models\Branch;
use App\Models\Property;
use App\Models\PropertyBuilding;
use App\Models\PropertyGroup;
use App\Models\PropertyType;
use App\Models\RentOut;
use App\Models\RentOutCheque;
use App\Models\RentOutNote;
use App\Models\RentOutPaymentTerm;
use App\Models\RentOutTransaction;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantService;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Permission;

beforeEach(function (): void {
    $tenant = Tenant::create(['name' => 'EX Tenant', 'subdomain' => 'ex'.uniqid(), 'is_active' => 1]);
    app(TenantService::class)->setCurrentTenant($tenant);
    session(['tenant_id' => $tenant->id, 'branch_code' => 'E']);

    $this->user = User::create([
        'tenant_id' => $tenant->id, 'name' => 'EX User', 'type' => 'employee', 'is_admin' => 0,
        'email' => 'ex'.uniqid().'@example.test', 'password' => bcrypt('secret'),
    ]);
    $customer = Account::create(['tenant_id' => $tenant->id, 'account_type' => 'asset', 'name' => 'EX Customer']);
    $cash = Account::create(['tenant_id' => $tenant->id, 'account_type' => 'asset', 'name' => 'EX Cash']);
    $branch = Branch::create(['tenant_id' => $tenant->id, 'name' => 'EX Branch', 'code' => 'EX']);
    session(['branch_id' => $branch->id]);
    $group = PropertyGroup::create(['tenant_id' => $tenant->id, 'name' => 'EX Group']);
    $building = PropertyBuilding::create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'property_group_id' => $group->id, 'name' => 'EX Building']);
    $type = PropertyType::create(['tenant_id' => $tenant->id, 'name' => 'EX Type']);
    $property = Property::create([
        'tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'property_group_id' => $group->id,
        'property_building_id' => $building->id, 'property_type_id' => $type->id, 'number' => 'EX-101',
    ]);
    $this->rentOut = RentOut::create([
        'tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'account_id' => $customer->id,
        'salesman_id' => $this->user->id, 'property_id' => $property->id, 'property_building_id' => $building->id,
        'property_type_id' => $type->id, 'property_group_id' => $group->id, 'agreement_type' => 'lease',
        'start_date' => now()->toDateString(), 'end_date' => now()->addYear()->toDateString(), 'created_by' => $this->user->id,
    ]);

    $term = fn (string $dueDate, float $amount): RentOutPaymentTerm => RentOutPaymentTerm::create([
        'tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'rent_out_id' => $this->rentOut->id,
        'label' => 'installment', 'amount' => $amount, 'discount' => 0, 'total' => $amount, 'paid' => 0,
        'balance' => $amount, 'due_date' => $dueDate, 'status' => 'pending', 'created_by' => $this->user->id,
    ]);
    $term(now()->addMonths(2)->toDateString(), 2000);
    $term(now()->addMonth()->toDateString(), 1000);

    $transaction = fn (array $attributes): RentOutTransaction => RentOutTransaction::create([
        'tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'rent_out_id' => $this->rentOut->id,
        'date' => now()->toDateString(), 'credit' => 0, 'debit' => 0, 'account_id' => $cash->id,
        'created_by' => $this->user->id, ...$attributes,
    ]);
    $transaction(['source' => 'PaymentTerm', 'credit' => 1000]);
    $transaction(['source' => 'Service', 'credit' => 500]);
    $transaction(['source' => 'Payout', 'debit' => 300]);
    $transaction(['source' => 'PaymentTerm', 'debit' => 1000]);

    $this->actingAs($this->user);
    $this->freezeTime();
    Excel::fake();
});

it('exports the terms tab in on-screen order', function (): void {
    $this->user->givePermissionTo(Permission::findOrCreate('rent out lease.export', 'web'));

    Livewire::test(PaymentTermsTab::class, ['rentOutId' => $this->rentOut->id])
        ->assertSee('Export')
        ->call('sortBy', 'total')
        ->call('export');

    Excel::assertDownloaded('agreement-'.$this->rentOut->id.'-terms-'.now()->format('Y-m-d').'.xlsx', function (AgreementPaymentTermsExport $export): bool {
        $rows = $export->query()->get()->map(fn ($term) => $export->map($term));

        return $export->headings()[3] === 'Installment'
            && $rows->pluck(5)->all() === [1000.0, 2000.0]
            && $rows->pluck(0)->all() === [1, 2];
    });
});

it('exports the payment tab with its filters and money out as negative', function (): void {
    $this->user->givePermissionTo(Permission::findOrCreate('rent out lease.export', 'web'));

    Livewire::test(PaymentTab::class, ['rentOutId' => $this->rentOut->id])
        ->set('filterSource', '')
        ->call('export');

    Excel::assertDownloaded('agreement-'.$this->rentOut->id.'-payments-'.now()->format('Y-m-d').'.xlsx', function (AgreementPaymentsExport $export): bool {
        $amounts = $export->query()->get()->map(fn ($row) => $export->map($row)[10])->sort()->values()->all();

        return $amounts === [-300.0, 500.0, 1000.0];
    });

    Livewire::test(PaymentTab::class, ['rentOutId' => $this->rentOut->id])
        ->set('filterSource', 'Service')
        ->call('export');

    Excel::assertDownloaded('agreement-'.$this->rentOut->id.'-payments-'.now()->format('Y-m-d').'.xlsx', function (AgreementPaymentsExport $export): bool {
        return $export->query()->pluck('source')->all() === ['Service'];
    });
});

it('hides and blocks export without the export permission', function (): void {
    Livewire::test(PaymentTermsTab::class, ['rentOutId' => $this->rentOut->id])
        ->assertDontSeeHtml('wire:click="export"')
        ->call('export')
        ->assertForbidden();

    Livewire::test(PaymentTab::class, ['rentOutId' => $this->rentOut->id])
        ->assertDontSeeHtml('wire:click="export"')
        ->call('export')
        ->assertForbidden();
});

dataset('management tabs', [
    'services' => [ServicesTab::class, 'services'],
    'roi' => [RoiTab::class, 'roi'],
    'commission' => [CommissionTab::class, 'commission'],
    'cheques' => [ChequesTab::class, 'cheques'],
    'security' => [SecurityTab::class, 'security'],
    'notes' => [NotesTab::class, 'notes'],
    'transactions' => [TransactionsTab::class, 'transactions'],
]);

it('downloads each management tab as excel', function (string $component, string $slug): void {
    $this->user->givePermissionTo(Permission::findOrCreate('rent out lease.export', 'web'));

    Livewire::test($component, ['rentOutId' => $this->rentOut->id])
        ->assertSeeHtml('wire:click="export"')
        ->call('export');

    Excel::assertDownloaded('agreement-'.$this->rentOut->id.'-'.$slug.'-'.now()->format('Y-m-d').'.xlsx', function (AgreementTabExport $export): bool {
        return $export->headings()[0] === '#';
    });
})->with('management tabs');

it('hides and blocks the management tab export without the export permission', function (string $component): void {
    Livewire::test($component, ['rentOutId' => $this->rentOut->id])
        ->assertDontSeeHtml('wire:click="export"')
        ->call('export')
        ->assertForbidden();
})->with('management tabs');

it('exports the services tab rows with a total', function (): void {
    $this->user->givePermissionTo(Permission::findOrCreate('rent out lease.export', 'web'));

    Livewire::test(ServicesTab::class, ['rentOutId' => $this->rentOut->id])->call('export');

    Excel::assertDownloaded('agreement-'.$this->rentOut->id.'-services-'.now()->format('Y-m-d').'.xlsx', function (AgreementTabExport $export): bool {
        $rows = $export->array();

        return count($rows) === 2
            && $rows[0][2] === 'Service' && $rows[0][4] === 'EX Cash' && $rows[0][5] === 500.0
            && $rows[1][4] === 'Total' && $rows[1][5] === 500.0;
    });
});

it('exports the transactions ledger with its running balance and totals', function (): void {
    $this->user->givePermissionTo(Permission::findOrCreate('rent out lease.export', 'web'));

    Livewire::test(TransactionsTab::class, ['rentOutId' => $this->rentOut->id])->call('export');

    Excel::assertDownloaded('agreement-'.$this->rentOut->id.'-transactions-'.now()->format('Y-m-d').'.xlsx', function (AgreementTabExport $export): bool {
        $rows = $export->array();
        $total = array_pop($rows);

        return count($rows) === 4
            && $total === ['', '', '', 'Total', 1300.0, 1500.0, -200.0, '']
            && end($rows)[6] === -200.0;
    });
});

it('exports cheques and notes as shown on their tabs', function (): void {
    $this->user->givePermissionTo(Permission::findOrCreate('rent out lease.export', 'web'));
    RentOutCheque::create([
        'tenant_id' => $this->rentOut->tenant_id, 'branch_id' => $this->rentOut->branch_id, 'rent_out_id' => $this->rentOut->id,
        'cheque_no' => 'CHQ-1', 'bank_name' => 'EX Bank', 'amount' => 750, 'date' => now()->toDateString(),
        'status' => 'uncleared', 'payee_name' => 'EX Customer', 'created_by' => $this->user->id,
    ]);
    RentOutNote::create(['tenant_id' => $this->rentOut->tenant_id, 'rent_out_id' => $this->rentOut->id, 'note' => 'Call the tenant', 'created_by' => $this->user->id]);

    Livewire::test(ChequesTab::class, ['rentOutId' => $this->rentOut->id])->call('export');
    Livewire::test(NotesTab::class, ['rentOutId' => $this->rentOut->id])->call('export');

    Excel::assertDownloaded('agreement-'.$this->rentOut->id.'-cheques-'.now()->format('Y-m-d').'.xlsx', function (AgreementTabExport $export): bool {
        $rows = $export->array();

        return $rows[0][1] === 'CHQ-1' && $rows[0][4] === 750.0 && $rows[1][4] === 750.0;
    });
    Excel::assertDownloaded('agreement-'.$this->rentOut->id.'-notes-'.now()->format('Y-m-d').'.xlsx', function (AgreementTabExport $export): bool {
        return $export->array() === [[1, 'Call the tenant', 'EX User', now()->format('d-m-Y H:i')]];
    });
});
