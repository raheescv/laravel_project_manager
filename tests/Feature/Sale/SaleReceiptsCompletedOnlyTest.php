<?php

use App\Livewire\Sale\CustomerReceipt;
use App\Livewire\Sale\Receipts;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\PosWorld;

/**
 * Sale Receipts collects money owed on finished invoices only: a draft or
 * cancelled sale with an open balance must not appear in the customer list
 * or in the receipt modal opened from it.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    $this->actingAs($this->world->user);
    session(['branch_id' => $this->world->branch->id]);
});

function insertReceiptSale(PosWorld $world, string $invoiceNo, string $status, float $amount): int
{
    return DB::table('sales')->insertGetId([
        'tenant_id' => $world->tenant->id,
        'invoice_no' => $invoiceNo,
        'branch_id' => $world->branch->id,
        'account_id' => $world->accounts['general_customer'],
        'date' => now()->toDateString(),
        'status' => $status,
        'gross_amount' => $amount,
        'paid' => 0,
        'created_by' => $world->user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('counts only completed sales in the receipts list', function (): void {
    insertReceiptSale($this->world, 'INVDONE', 'completed', 100);
    insertReceiptSale($this->world, 'INVDRAFT', 'draft', 40);
    insertReceiptSale($this->world, 'INVCANCEL', 'cancelled', 25);

    $component = Livewire::test(Receipts::class);

    expect($component->viewData('data')->first()->count)->toBe(1)
        ->and((float) $component->viewData('total')['balance'])->toBe((float) DB::table('sales')->where('invoice_no', 'INVDONE')->value('balance'));
});

it('lists only completed sales in the customer receipt modal', function (): void {
    $completedId = insertReceiptSale($this->world, 'INVDONE', 'completed', 100);
    insertReceiptSale($this->world, 'INVDRAFT', 'draft', 40);

    $component = Livewire::test(CustomerReceipt::class)
        ->call('open', 'Customer', $this->world->accounts['general_customer']);

    expect(array_keys($component->get('customer_sales')))->toBe([$completedId]);
});
