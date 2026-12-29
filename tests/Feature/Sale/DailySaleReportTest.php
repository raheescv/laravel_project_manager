<?php

use App\Exports\DailySaleReportExport;
use App\Livewire\Report\Sale\DailySaleReport;
use App\Models\Product;
use App\Models\User;
use App\Support\Sale\DailySaleReport as Report;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\PosWorld;

/**
 * /report/daily_sale — the day per user or branch: value, item quantity and
 * mode of payment. These pin the netting, that payments plus credit equal the
 * sales, the item columns, the filters and the exports.
 *
 * @see App\Support\Sale\DailySaleReport
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    $this->tenantId = $this->world->tenant->id;
    $this->cash = $this->world->cashAccountId;
    $this->fawran = $this->world->addPaymentMethod('Fawran');
    $this->today = now()->toDateString();

    $user = $this->world->user;
    $this->actingAs($user);
    session(['branch_id' => $this->world->branch->id]);
    DB::table('user_has_branches')->insert(['user_id' => $user->id, 'branch_id' => $this->world->branch->id, 'created_at' => now(), 'updated_at' => now()]);
    $user->givePermissionTo(Permission::firstOrCreate(['name' => 'report.daily sale', 'guard_name' => 'web']));

    $this->product = fn (string $name, float $price): Product => Product::create([
        'tenant_id' => $this->tenantId,
        'type' => 'product',
        'name' => $name,
        'code' => 'P'.Str::upper(Str::random(6)),
        'unit_id' => $this->world->product->unit_id,
        'department_id' => $this->world->product->department_id,
        'main_category_id' => $this->world->product->main_category_id,
        'mrp' => $price,
        'tax' => 0,
        'created_by' => $user->id,
        'updated_by' => $user->id,
    ]);

    $stamps = ['created_at' => now(), 'updated_at' => now()];

    // A completed sale or return: [product, quantity] lines, [method id, amount, date?] payments.
    $this->bill = function (string $kind, User $by, array $lines, array $payments, array $extra = []) use ($stamps): int {
        $isSale = $kind === 'sale';
        $amount = collect($lines)->sum(fn ($line) => $line[0]->mrp * $line[1]);
        $id = DB::table("{$kind}s")->insertGetId(array_merge([
            'tenant_id' => $this->tenantId,
            'branch_id' => $this->world->branch->id,
            'account_id' => $this->world->accounts['general_customer'],
            'date' => $this->today,
            'gross_amount' => $amount,
            'paid' => collect($payments)->sum(fn ($payment) => $payment[1]),
            'status' => 'completed',
            'created_by' => $by->id,
        ], $isSale ? ['invoice_no' => 'INV'.Str::upper(Str::random(8))] : ['total' => $amount], $extra, $stamps));

        foreach ($lines as [$product, $quantity]) {
            DB::table("{$kind}_items")->insert([
                'tenant_id' => $this->tenantId, "{$kind}_id" => $id, 'employee_id' => $by->id, 'inventory_id' => 0,
                'product_id' => $product->id, 'unit_id' => $product->unit_id, 'unit_price' => $product->mrp,
                'quantity' => $quantity, 'discount' => 0, 'tax' => 0, 'created_by' => $by->id, 'updated_by' => $by->id,
            ] + $stamps);
        }
        foreach ($payments as $payment) {
            DB::table("{$kind}_payments")->insert([
                "{$kind}_id" => $id, 'payment_method_id' => $payment[0], 'amount' => $payment[1],
                'date' => $payment[2] ?? $extra['date'] ?? $this->today, 'created_by' => $by->id, 'updated_by' => $by->id,
            ] + $stamps);
        }

        return $id;
    };

    $person = fn (string $name) => User::factory()->create(['tenant_id' => $this->tenantId, 'default_branch_id' => $this->world->branch->id, 'name' => $name]);
    $this->alkhor = $person('Alkhor Shop');
    $this->nizam = $person('Nizam');

    $this->milk = ($this->product)('RAW MILK 1 Liter', 10);
    $this->gaymer = ($this->product)('GAYMER 150gm', 5);
    $this->bigGaymer = ($this->product)('GAYMER 500GM', 20);

    // Alkhor: 3 milk + 2 gaymer = 40, 25 cash + 10 Fawran, 5 on credit. One milk (10) refunded in cash.
    ($this->bill)('sale', $this->alkhor, [[$this->milk, 3], [$this->gaymer, 2]], [[$this->cash, 25], [$this->fawran, 10]]);
    ($this->bill)('sale_return', $this->alkhor, [[$this->milk, 1]], [[$this->cash, 10]]);
    // Nizam: one big gaymer = 20 plus a 2 tip, all Fawran.
    ($this->bill)('sale', $this->nizam, [[$this->bigGaymer, 1]], [[$this->fawran, 22]], ['tip' => 2]);

    $this->rows = fn ($component) => collect($component->viewData('rows'))->keyBy('name');
});

it('nets each user and balances payments plus credit against sales plus tips', function (): void {
    $component = Livewire::test(DailySaleReport::class)->assertOk()->assertSeeInOrder(['Alkhor Shop', 'Nizam']);
    $rows = ($this->rows)($component);

    expect($rows)->toHaveCount(2)
        ->and($rows['Alkhor Shop'])->toMatchArray(['bills' => 1, 'sales' => 40.0, 'returns' => 10.0, 'net' => 30.0, 'received' => 25.0, 'credit' => 5.0, 'payment_total' => 30.0])
        ->and($rows['Alkhor Shop']['payments'])->toMatchArray([$this->cash => 15.0, $this->fawran => 10.0])
        ->and($rows['Nizam'])->toMatchArray(['net' => 20.0, 'tips' => 2.0, 'received' => 22.0, 'credit' => 0.0, 'payment_total' => 22.0])
        ->and($component->viewData('totals'))->toMatchArray(['bills' => 2, 'net' => 50.0, 'tips' => 2.0, 'received' => 47.0, 'credit' => 5.0, 'payment_total' => 52.0]);
});

it('keeps a bill on credit for its own day when it is paid later', function (): void {
    $yesterday = now()->subDay()->toDateString();
    ($this->bill)('sale', $this->nizam, [[$this->milk, 1]], [[$this->cash, 10, $this->today]], ['date' => $yesterday]);

    $component = Livewire::test(DailySaleReport::class);
    expect($component->viewData('totals')['received'])->toEqual(47.0);

    $component->call('shift', -1)->assertSet('from_date', $yesterday)->assertSet('to_date', $yesterday);
    expect($component->viewData('totals'))->toMatchArray(['net' => 10.0, 'received' => 0.0, 'credit' => 10.0]);

    $component->call('setRange', '7d');
    expect($component->viewData('totals'))->toMatchArray(['net' => 60.0, 'received' => 57.0, 'credit' => 5.0]);
});

it('ignores drafts and deleted bills', function (): void {
    ($this->bill)('sale', $this->nizam, [[$this->milk, 1]], [[$this->cash, 10]], ['status' => 'draft']);
    ($this->bill)('sale', $this->nizam, [[$this->milk, 1]], [[$this->cash, 10]], ['deleted_at' => now()]);

    $totals = Livewire::test(DailySaleReport::class)->viewData('totals');

    expect($totals)->toMatchArray(['bills' => 2, 'net' => 50.0, 'received' => 47.0, 'quantity' => 5.0]);
});

it('gives products their own column and sums the rest under Other', function (): void {
    foreach (range(1, Report::TOP_ITEMS) as $number) {
        ($this->bill)('sale', $this->nizam, [[($this->product)("Best seller {$number}", 1), 50]], []);
    }

    $component = Livewire::test(DailySaleReport::class);
    $columns = collect($component->viewData('itemColumns'));

    expect($columns)->toHaveCount(Report::TOP_ITEMS + 1)
        ->and($columns->last()['label'])->toBe('Other')
        ->and($component->viewData('totals')['items']['other'])->toEqual(5.0);
});

it('adds up products under the words saved as own columns', function (): void {
    ($this->bill)('sale', $this->nizam, [[$this->world->product, 4]], []);

    $component = Livewire::test(DailySaleReport::class)
        ->set('custom_items', ' Raw Milk, gaymer ,, Raw milk, Cheese')
        ->call('saveCustomItems')
        ->assertSet('item_mode', 'custom')
        ->assertSet('custom_items', 'Raw Milk, gaymer, Cheese');

    expect(array_column($component->viewData('itemColumns'), 'label'))->toBe(['Raw Milk', 'gaymer', 'Cheese', 'Other'])
        ->and(array_values($component->viewData('totals')['items']))->toEqual([2.0, 3.0, 0.0, 4.0]);

    Livewire::test(DailySaleReport::class)->assertSet('item_mode', 'custom');
});

it('filters by user and shows by branch within the assigned branches', function (): void {
    $other = $this->world->addBranch('Hidden Branch');
    ($this->bill)('sale', $this->nizam, [[$this->milk, 9]], [[$this->cash, 90]], ['branch_id' => $other->id]);

    $component = Livewire::test(DailySaleReport::class)->set('group_by', 'branch')->assertDontSee('Hidden Branch');
    expect(($this->rows)($component)->keys()->all())->toBe(['Main Branch'])
        ->and($component->viewData('totals'))->toMatchArray(['net' => 50.0, 'received' => 47.0, 'quantity' => 5.0]);

    $component->set('branch_id', $other->id);
    expect($component->viewData('rows'))->toBe([]);

    $component->call('resetFilters')->assertSet('group_by', 'user')->set('user_id', $this->nizam->id);
    expect(($this->rows)($component)->keys()->all())->toBe(['Nizam']);
});

it('recovers from bad filter values', function (): void {
    Livewire::test(DailySaleReport::class)
        ->set('from_date', '')->assertSet('from_date', $this->today)
        ->set('to_date', now()->subDays(3)->toDateString())->assertSet('from_date', now()->subDays(3)->toDateString())
        ->set('group_by', 'nonsense')->assertSet('group_by', 'user')
        ->set('item_mode', 'nonsense')->assertSet('item_mode', 'product')
        ->assertSee('No sales for this period');
});

it('writes the three tables with matching totals to Excel', function (): void {
    $report = (new Report($this->today, $this->today))->build();
    $file = tempnam(sys_get_temp_dir(), 'daily').'.xlsx';
    file_put_contents($file, Excel::raw(new DailySaleReportExport($report, ['company' => 'Orga', 'period' => '29-Dec-2026', 'group' => 'User', 'filters' => '']), \Maatwebsite\Excel\Excel::XLSX));
    $sheet = IOFactory::load($file)->getActiveSheet();
    $cells = $sheet->toArray(null, true, false, false);
    unlink($file);

    $titles = array_column($cells, 0);
    $totals = array_values(array_filter($cells, fn ($row) => $row[0] === 'TOTAL'));

    expect($titles)->toContain('Orga – Daily Sale Report', 'Sales by User (Value)', 'Item Quantity by User', 'Sales by Mode of Payment')
        ->and(array_slice($totals[0], 0, 6))->toEqual(['TOTAL', 2, 60, -10, 50, 2])
        ->and(collect(end($totals))->filter()->last())->toEqual(52)
        ->and($sheet->getCell('E9')->getValue())->toBe('=SUM(E7:E8)')
        ->and($sheet->getCell('E9')->getOldCalculatedValue())->toEqual(50);
});

it('opens and exports for permitted users only', function (): void {
    Livewire::test(DailySaleReport::class)->call('exportExcel')->assertFileDownloaded("Daily_Sale_Report_{$this->today}.xlsx");

    $this->world->user->revokePermissionTo('report.daily sale');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    Livewire::test(DailySaleReport::class)->call('exportExcel')->assertForbidden();
    Livewire::test(DailySaleReport::class)->call('exportPdf')->assertForbidden();
    Livewire::test(DailySaleReport::class)->call('saveCustomItems')->assertForbidden();
    expect(route('report::daily_sale'))->toEndWith('/report/daily_sale')
        ->and(app('router')->getRoutes()->getByName('report::daily_sale')->gatherMiddleware())->toContain('can:report.daily sale');
});
