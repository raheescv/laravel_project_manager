<?php

use App\Exports\CustomerReportExport;
use App\Livewire\Report\Customer\CustomerItems;
use App\Livewire\Report\Customer\CustomerLocation;
use App\Livewire\Report\Customer\CustomerSaleItems;
use App\Livewire\Report\Customer\CustomerSales;
use App\Livewire\Report\Customer\CustomerTailoring;
use App\Livewire\Report\Customer\CustomerTailoringItems;
use App\Livewire\Report\Customer\CustomerVisitHistory;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;

/**
 * /report/customer — every tab downloads its own Excel file holding the same
 * rows the tab shows for the current filters.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    $this->user = $this->world->user;
    $this->user->givePermissionTo(Permission::findOrCreate('report.customer', 'web'));
    $this->actingAs($this->user);
    session(['branch_id' => $this->world->branch->id]);

    DB::table('accounts')->where('id', $this->world->accounts['general_customer'])->update(['name' => 'Walk In Customer', 'nationality' => 'Qatar', 'model' => 'customer']);

    $saleId = DB::table('sales')->insertGetId([
        'tenant_id' => $this->world->tenant->id,
        'invoice_no' => 'INV-EXPORT-1',
        'branch_id' => $this->world->branch->id,
        'account_id' => $this->world->accounts['general_customer'],
        'date' => now()->toDateString(),
        'status' => 'completed',
        'created_by' => $this->user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('sale_items')->insert([
        'tenant_id' => $this->world->tenant->id,
        'sale_id' => $saleId,
        'employee_id' => $this->user->id,
        'inventory_id' => 0,
        'product_id' => $this->world->product->id,
        'unit_id' => $this->world->product->unit_id,
        'unit_price' => 50,
        'quantity' => 2,
        'discount' => 0,
        'tax' => 0,
        'created_by' => $this->user->id,
        'updated_by' => $this->user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    Excel::fake();
});

it('downloads each tab as its own sheet', function (string $component, string $method, string $fileName, string $sheetTitle, string $expectedCell): void {
    Livewire::test($component)->call($method);

    Excel::assertDownloaded($fileName.now()->timestamp.'.xlsx', function (CustomerReportExport $export) use ($sheetTitle, $expectedCell): bool {
        $cells = collect($export->array())->flatten()->map(fn ($cell): string => (string) $cell);

        return $export->title() === $sheetTitle
            && count($export->rows) === 1
            && $export->totals[0] === 'Total'
            && $cells->contains($expectedCell);
    });
})->with([
    'visit summary' => [CustomerVisitHistory::class, 'export', 'Customer_Visit_Summary_', 'Visit Summary', 'New'],
    'items by product' => [CustomerItems::class, 'exportProducts', 'Customer_Items_Products_Wise_', 'Products Wise', 'Walk In Customer'],
    'items by employee' => [CustomerItems::class, 'exportEmployees', 'Customer_Items_Employee_Wise_', 'Employee Wise', 'Walk In Customer'],
    'sales' => [CustomerSales::class, 'export', 'Customer_Sales_', 'Sales', 'INV-EXPORT-1'],
    'sale items' => [CustomerSaleItems::class, 'export', 'Customer_Sale_Items_', 'Sale Items', 'INV-EXPORT-1'],
    'nationality wise' => [CustomerLocation::class, 'export', 'Customer_Nationality_Wise_', 'Nationality Wise', 'Qatar'],
]);

it('exports the rows matching the filters, not just the visible page', function (): void {
    Livewire::test(CustomerSales::class)
        ->call('filterChanged', now()->subYear()->toDateString(), now()->subYear()->toDateString())
        ->call('export');

    Excel::assertDownloaded('Customer_Sales_'.now()->timestamp.'.xlsx', fn (CustomerReportExport $export): bool => $export->rows === []);
});

it('refuses the tailoring exports without the tailoring order permission', function (string $component): void {
    Livewire::test($component)->call('export')->assertForbidden();
})->with([
    'tailoring' => [CustomerTailoring::class],
    'tailoring items' => [CustomerTailoringItems::class],
]);

it('downloads the tailoring tabs with the tailoring order permission', function (string $component, string $fileName): void {
    $this->user->givePermissionTo(Permission::findOrCreate('tailoring order.view', 'web'));

    Livewire::test($component)->call('export');

    Excel::assertDownloaded($fileName.now()->timestamp.'.xlsx');
})->with([
    [CustomerTailoring::class, 'Customer_Tailoring_'],
    [CustomerTailoringItems::class, 'Customer_Tailoring_Items_'],
]);

it('shows an Excel button on every tab', function (): void {
    $this->user->givePermissionTo(Permission::findOrCreate('tailoring order.view', 'web'));

    $this->get($this->world->url(route('report::customer', [], false)))
        ->assertOk()
        ->assertSee('wire:click="export"', false)
        ->assertSee('wire:click="exportProducts"', false)
        ->assertSee('wire:click="exportEmployees"', false);
});
