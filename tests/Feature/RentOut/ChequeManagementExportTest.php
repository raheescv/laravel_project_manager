<?php

use App\Exports\RentOut\ChequeExport;
use App\Livewire\RentOut\ChequeManagementTable;
use App\Models\Account;
use App\Models\Branch;
use App\Models\Property;
use App\Models\PropertyBuilding;
use App\Models\PropertyGroup;
use App\Models\PropertyType;
use App\Models\RentOut;
use App\Models\RentOutCheque;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantService;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Permission;

/**
 * The Cheque Management Excel must hold exactly the rows the screen matches.
 * The export used to rebuild its own query and read the multi-select status
 * filter as a single value, so with the default "Uncleared + Submitted" every
 * Submitted cheque was missing from the sheet.
 */
beforeEach(function (): void {
    $tenant = Tenant::create(['name' => 'CM Tenant', 'subdomain' => 'cm'.uniqid(), 'is_active' => 1]);
    app(TenantService::class)->setCurrentTenant($tenant);
    session(['tenant_id' => $tenant->id, 'branch_code' => 'M']);

    $this->user = User::create([
        'tenant_id' => $tenant->id, 'name' => 'CM User', 'type' => 'employee', 'is_admin' => 0,
        'email' => 'cm'.uniqid().'@example.test', 'password' => bcrypt('secret'),
    ]);
    $this->user->givePermissionTo(Permission::findOrCreate('rent out cheque.export', 'web'));
    $customer = Account::create(['tenant_id' => $tenant->id, 'account_type' => 'asset', 'name' => 'CM Customer']);
    $branch = Branch::create(['tenant_id' => $tenant->id, 'name' => 'CM Branch', 'code' => 'CM']);
    session(['branch_id' => $branch->id]);
    $type = PropertyType::create(['tenant_id' => $tenant->id, 'name' => 'CM Type']);

    $makeRentOut = function (string $groupName, string $ownership) use ($tenant, $branch, $type, $customer): RentOut {
        $group = PropertyGroup::create(['tenant_id' => $tenant->id, 'name' => $groupName]);
        $building = PropertyBuilding::create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'property_group_id' => $group->id, 'name' => $groupName.' Tower']);
        $property = Property::create([
            'tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'property_group_id' => $group->id,
            'property_building_id' => $building->id, 'property_type_id' => $type->id,
            'number' => $groupName.'-101', 'ownership' => $ownership,
        ]);

        return RentOut::create([
            'tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'account_id' => $customer->id,
            'salesman_id' => $this->user->id, 'property_id' => $property->id, 'property_building_id' => $building->id,
            'property_type_id' => $type->id, 'property_group_id' => $group->id, 'agreement_type' => 'rental',
            'start_date' => now()->startOfMonth()->toDateString(), 'end_date' => now()->addYear()->toDateString(),
            'created_by' => $this->user->id,
        ]);
    };

    $this->marina = $makeRentOut('Marina Lusail', 'Owner A');
    $this->other = $makeRentOut('Other Project', 'Owner B');

    $this->makeCheque = fn (RentOut $rentOut, string $status, ?string $date = null): RentOutCheque => RentOutCheque::create([
        'tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'rent_out_id' => $rentOut->id,
        'cheque_no' => (string) random_int(1000000, 9999999), 'bank_name' => 'CM Bank',
        'amount' => 1000, 'date' => $date ?? now()->toDateString(), 'status' => $status,
    ]);

    $this->actingAs($this->user);
});

it('exports every status the filter selects, not just the first', function (): void {
    $uncleared = ($this->makeCheque)($this->marina, 'uncleared');
    $submitted = ($this->makeCheque)($this->marina, 'submitted');
    ($this->makeCheque)($this->marina, 'cleared');
    ($this->makeCheque)($this->other, 'submitted');

    Excel::fake();

    Livewire::test(ChequeManagementTable::class)
        ->call('resetFilters')
        ->set('filterGroup', (string) $this->marina->property_group_id)
        ->call('download');

    Excel::assertDownloaded('cheque-management-'.now()->format('Y-m-d').'.xlsx', function (ChequeExport $export) use ($uncleared, $submitted): bool {
        return $export->query()->pluck('rent_out_cheques.id')->sort()->values()->all()
            === collect([$uncleared->id, $submitted->id])->sort()->values()->all();
    });
});

it('exports the same rows the table shows', function (): void {
    foreach (['uncleared', 'submitted', 'bounce', 'cleared'] as $status) {
        ($this->makeCheque)($this->marina, $status);
        ($this->makeCheque)($this->other, $status);
    }

    Excel::fake();

    $component = Livewire::test(ChequeManagementTable::class)
        ->set('filterStatus', ['submitted', 'bounce', 'cleared'])
        ->set('filterGroup', (string) $this->marina->property_group_id)
        ->set('dateFrom', '')
        ->set('dateTo', '');

    $onScreen = $component->viewData('data')->pluck('id')->sort()->values()->all();
    $component->call('download');

    expect($onScreen)->toHaveCount(3);
    Excel::assertDownloaded('cheque-management-'.now()->format('Y-m-d').'.xlsx', function (ChequeExport $export) use ($onScreen): bool {
        return $export->query()->pluck('rent_out_cheques.id')->sort()->values()->all() === $onScreen;
    });
});

it('applies every ownership picked in the multi-select', function (): void {
    $marinaCheque = ($this->makeCheque)($this->marina, 'uncleared');
    $otherCheque = ($this->makeCheque)($this->other, 'uncleared');

    $ids = Livewire::test(ChequeManagementTable::class)
        ->set('filterOwnership', ['Owner A', 'Owner B'])
        ->viewData('data')->pluck('id')->sort()->values()->all();

    expect($ids)->toBe(collect([$marinaCheque->id, $otherCheque->id])->sort()->values()->all());
});

it('streams every cheque exactly once when many share a date', function (): void {
    $ids = collect(range(1, 7))
        ->map(fn () => ($this->makeCheque)($this->marina, 'uncleared', now()->startOfMonth()->toDateString())->id)
        ->sort()->values()->all();

    Excel::fake();

    Livewire::test(ChequeManagementTable::class)
        ->call('sortBy', 'date')
        ->call('download');

    Excel::assertDownloaded('cheque-management-'.now()->format('Y-m-d').'.xlsx', function (ChequeExport $export) use ($ids): bool {
        $streamed = [];
        $export->query()->chunk(2, function ($chunk) use (&$streamed): void {
            array_push($streamed, ...$chunk->pluck('id')->all());
        });
        sort($streamed);

        return $streamed === $ids;
    });
});
