<?php

use App\Livewire\Report\Sale\OverviewReport;
use App\Models\Inventory;
use App\Models\Purchase;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\PosWorld;

beforeEach(function (): void {
    $this->world = PosWorld::create();
    $this->actingAs($this->world->user);
    session(['branch_id' => $this->world->branch->id]);
});

it('keeps date and branch selections as drafts until the report is fetched', function (): void {
    $today = date('Y-m-d');

    Livewire::test(OverviewReport::class)
        ->assertSeeHtml('data-testid="overview-report-submit"')
        ->set('filter_from_date', '2026-01-01')
        ->set('filter_to_date', '2026-01-31')
        ->set('filter_branch_id', 7)
        ->assertSet('fromDate', $today)
        ->assertSet('toDate', $today)
        ->call('fetchReport')
        ->assertHasNoErrors()
        ->assertSet('fromDate', '2026-01-01')
        ->assertSet('toDate', '2026-01-31')
        ->assertSet('branchId', 7);
});

it('rejects a to date before the from date', function (): void {
    $today = date('Y-m-d');

    Livewire::test(OverviewReport::class)
        ->set('filter_from_date', '2026-02-10')
        ->set('filter_to_date', '2026-02-01')
        ->call('fetchReport')
        ->assertHasErrors(['filter_to_date' => 'after_or_equal'])
        ->assertSet('fromDate', $today)
        ->assertSet('toDate', $today);
});

it('shows the last purchased quantity on or before the from date for each product', function (): void {
    $world = $this->world;

    $saleId = DB::table('sales')->insertGetId([
        'tenant_id' => $world->tenant->id,
        'branch_id' => $world->branch->id,
        'account_id' => $world->accounts['general_customer'],
        'customer_name' => 'Walk-in Customer',
        'invoice_no' => 'SAL-'.uniqid(),
        'date' => '2026-03-12',
        'gross_amount' => 100,
        'status' => 'completed',
        'created_by' => $world->user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('sale_items')->insert([
        'tenant_id' => $world->tenant->id,
        'sale_id' => $saleId,
        'employee_id' => $world->user->id,
        'inventory_id' => Inventory::query()->where('product_id', $world->product->id)->value('id'),
        'product_id' => $world->product->id,
        'unit_id' => $world->product->unit_id,
        'unit_price' => 50,
        'quantity' => 2,
        'discount' => 0,
        'tax' => 0,
        'created_by' => $world->user->id,
        'updated_by' => $world->user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $makePurchase = function (string $date, string $status, array $quantities) use ($world): void {
        $purchase = Purchase::create([
            'tenant_id' => $world->tenant->id,
            'invoice_no' => 'PUR-'.uniqid(),
            'branch_id' => $world->branch->id,
            'account_id' => $world->accounts['general_customer'],
            'date' => $date,
            'gross_amount' => 0,
            'total' => 0,
            'status' => $status,
            'created_by' => $world->user->id,
            'updated_by' => $world->user->id,
        ]);
        foreach ($quantities as $quantity) {
            $purchase->items()->create([
                'product_id' => $world->product->id,
                'unit_id' => $world->product->unit_id,
                'unit_price' => 10,
                'quantity' => $quantity,
                'created_by' => $world->user->id,
                'updated_by' => $world->user->id,
            ]);
        }
    };

    $makePurchase('2026-02-01', 'completed', [9]);
    $makePurchase('2026-03-01', 'completed', [3, 2]);
    $makePurchase('2026-03-05', 'draft', [7]);
    $makePurchase('2026-03-15', 'completed', [20]);

    Livewire::test(OverviewReport::class)
        ->set('filter_from_date', '2026-03-10')
        ->set('filter_to_date', '2026-03-31')
        ->call('fetchReport')
        ->assertSeeHtml('data-testid="last-purchase-qty-'.$world->product->id.'"')
        ->assertSee(Carbon::parse('2026-03-01')->diffForHumans(today(), CarbonInterface::DIFF_RELATIVE_TO_NOW))
        ->assertViewHas('products', function ($products) use ($world): bool {
            $row = $products->getCollection()->firstWhere('id', $world->product->id);

            return (float) $row->last_purchase_quantity === 5.0 && $row->last_purchase_date === '2026-03-01'
                && str_ends_with($row->last_purchase_ago, ' ago');
        });
});
