<?php

use App\Helpers\RentOutTransactionHelper;
use App\Livewire\RentOut\Tabs\ServicePaymentModal;
use App\Models\Configuration;
use App\Models\JournalEntry;
use App\Models\User;
use App\Support\TenantCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

/**
 * A rent-out service charge is billed to the customer and credited to income.
 * The bug these tests pin down is a charge posting both legs against the same
 * account — the customer on either side — which nets to nothing and never
 * recognises the revenue the category select was chosen for.
 */

/** Both legs of a transaction's journal, debit first. */
function rsjEntries(int $paymentId): array
{
    $journalId = DB::table('rent_out_transactions')->where('id', $paymentId)->value('journal_id');

    return JournalEntry::withoutGlobalScopes()
        ->whereNull('deleted_at')   // withoutGlobalScopes() also drops the soft-delete scope
        ->where('journal_id', $journalId)
        ->orderByDesc('debit')
        ->get()
        ->all();
}

beforeEach(function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $this->tenantId = $user->tenant_id;
    session(['branch_id' => 1]);

    $account = fn (string $name, string $type) => DB::table('accounts')->insertGetId([
        'tenant_id' => $this->tenantId, 'name' => $name.' '.Str::random(6), 'account_type' => $type,
    ]);

    $this->customerId = $account('Owner Unit', 'asset');
    $this->categoryId = $account('Consultancy Fees', 'income');
    $this->cardId = $account('Card', 'asset');

    $groupId = DB::table('property_groups')->insertGetId([
        'tenant_id' => $this->tenantId, 'branch_id' => 1, 'name' => 'Group '.Str::random(6),
    ]);
    $buildingId = DB::table('property_buildings')->insertGetId([
        'tenant_id' => $this->tenantId, 'branch_id' => 1, 'property_group_id' => $groupId, 'name' => 'Tower '.Str::random(6),
    ]);
    $typeId = DB::table('property_types')->insertGetId([
        'tenant_id' => $this->tenantId, 'name' => 'Studio '.Str::random(6),
    ]);
    $propertyId = DB::table('properties')->insertGetId([
        'tenant_id' => $this->tenantId,
        'branch_id' => 1,
        'property_group_id' => $groupId,
        'property_building_id' => $buildingId,
        'property_type_id' => $typeId,
        'number' => '9201',
        'ownership' => 'Owner',
    ]);

    $this->rentOutId = DB::table('rent_outs')->insertGetId([
        'tenant_id' => $this->tenantId,
        'branch_id' => 1,
        'property_id' => $propertyId,
        'property_group_id' => $groupId,
        'property_building_id' => $buildingId,
        'property_type_id' => $typeId,
        'account_id' => $this->customerId,
        'agreement_type' => 'lease',
        'start_date' => '2026-01-01',
        'end_date' => '2026-12-31',
    ]);

    $this->helper = new RentOutTransactionHelper();
    $this->form = [
        'date' => '2026-08-13',
        'amount' => 250,
        'category' => (string) $this->categoryId,
        'account_id' => (string) $this->cardId,
        'remark' => 'Consultancy',
    ];
});

it('bills a pay-later service to the customer and credits the chosen category', function () {
    $response = $this->helper->storeServicePayLater($this->rentOutId, $this->form);

    expect($response['success'])->toBeTrue();

    [$debit, $credit] = rsjEntries($response['data']->id);

    expect((int) $debit->account_id)->toBe($this->customerId)
        ->and((float) $debit->debit)->toBe(250.0)
        ->and((int) $credit->account_id)->toBe($this->categoryId)
        ->and((float) $credit->credit)->toBe(250.0)
        // Each leg names the other, and the two are never the same account.
        ->and((int) $debit->counter_account_id)->toBe($this->categoryId)
        ->and((int) $credit->counter_account_id)->toBe($this->customerId);
});

it('settles the receivable on a pay-now service instead of booking the income twice', function () {
    $response = $this->helper->storeServicePayNow($this->rentOutId, $this->form);

    expect($response['success'])->toBeTrue();

    $rows = DB::table('rent_out_transactions')->where('rent_out_id', $this->rentOutId)->orderBy('id')->get();
    expect($rows)->toHaveCount(2);

    // Leg 1 recognises the income: Dr Customer, Cr Category.
    [$chargeDebit, $chargeCredit] = rsjEntries($rows[0]->id);
    expect((int) $chargeDebit->account_id)->toBe($this->customerId)
        ->and((int) $chargeCredit->account_id)->toBe($this->categoryId);

    // Leg 2 only collects it: Dr Card, Cr Customer. Crediting income here as
    // well would recognise the same revenue twice.
    [$receiptDebit, $receiptCredit] = rsjEntries($rows[1]->id);
    expect((int) $receiptDebit->account_id)->toBe($this->cardId)
        ->and((int) $receiptCredit->account_id)->toBe($this->customerId);

    $incomeCredited = JournalEntry::withoutGlobalScopes()
        ->whereIn('journal_id', $rows->pluck('journal_id'))
        ->where('account_id', $this->categoryId)
        ->sum('credit');
    expect((float) $incomeCredited)->toBe(250.0);
});

it('pays an existing service charge without billing the customer again', function () {
    $this->helper->storeServicePayLater($this->rentOutId, $this->form);

    $response = $this->helper->storeServicePayExisting($this->rentOutId, $this->form);

    expect($response['success'])->toBeTrue();

    $rows = DB::table('rent_out_transactions')->where('rent_out_id', $this->rentOutId)->orderBy('id')->get();
    expect($rows)->toHaveCount(2)
        ->and((float) $rows[1]->credit)->toBe(250.0)
        ->and((float) $rows[1]->debit)->toBe(0.0)
        ->and((int) $rows[1]->account_id)->toBe($this->cardId);

    // The receipt only settles the receivable: Dr Card, Cr Customer.
    [$receiptDebit, $receiptCredit] = rsjEntries($rows[1]->id);
    expect((int) $receiptDebit->account_id)->toBe($this->cardId)
        ->and((int) $receiptCredit->account_id)->toBe($this->customerId);

    // Income was booked once, by the original charge.
    $incomeCredited = JournalEntry::withoutGlobalScopes()
        ->whereIn('journal_id', $rows->pluck('journal_id'))
        ->where('account_id', $this->categoryId)
        ->sum('credit');
    expect((float) $incomeCredited)->toBe(250.0);

    // The category's outstanding balance is cleared.
    $balance = DB::table('rent_out_transactions')
        ->where('rent_out_id', $this->rentOutId)
        ->where('category', (string) $this->categoryId)
        ->selectRaw('sum(credit) - sum(debit) as balance')
        ->value('balance');
    expect((float) $balance)->toBe(0.0);
});

it('moves the entries when the category on a charge is changed', function () {
    $charge = $this->helper->storeServicePayLater($this->rentOutId, $this->form)['data'];

    $otherCategoryId = DB::table('accounts')->insertGetId([
        'tenant_id' => $this->tenantId, 'name' => 'Maintenance Fees '.Str::random(6), 'account_type' => 'income',
    ]);

    $response = $this->helper->update($charge->id, [
        'date' => '2026-08-14',
        'amount' => 400,
        'category' => (string) $otherCategoryId,
        'account_id' => (string) $this->cardId,
        'remark' => 'Recategorised',
    ]);

    expect($response['success'])->toBeTrue();

    $entries = rsjEntries($charge->id);
    expect($entries)->toHaveCount(2);

    [$debit, $credit] = $entries;
    expect((int) $debit->account_id)->toBe($this->customerId)
        ->and((float) $debit->debit)->toBe(400.0)
        ->and((int) $credit->account_id)->toBe($otherCategoryId)
        ->and((float) $credit->credit)->toBe(400.0);

    // The charge row stays the customer's receivable; the payment mode on the
    // modal belongs to the receipt row, not this one.
    expect((int) $response['data']->account_id)->toBe($this->customerId);
});

it('refuses to post when no income account can be resolved', function () {
    // A non-numeric category with no locked income account for the tenant
    // leaves nothing to credit — failing beats posting the customer against
    // itself, which is what the old code did.
    $response = $this->helper->storeServicePayLater(
        $this->rentOutId,
        array_merge($this->form, ['category' => 'management_fee'])
    );

    expect($response['success'])->toBeFalse()
        ->and($response['message'])->toContain('single account')
        ->and(JournalEntry::withoutGlobalScopes()->count())->toBe(0);
});

it('keeps the cheque details on the receipt leg of a pay-now service, not the charge', function () {
    $response = $this->helper->storeServicePayNow($this->rentOutId, array_merge($this->form, [
        'cheque_no' => '000123', 'bank_name' => 'QNB', 'cheque_date' => '2026-12-15',
    ]));

    expect($response['success'])->toBeTrue();

    [$charge, $receipt] = DB::table('rent_out_transactions')->where('rent_out_id', $this->rentOutId)->orderBy('id')->get()->all();

    expect($charge->cheque_no)->toBeNull()
        ->and($charge->bank_name)->toBeNull()
        ->and($receipt->cheque_no)->toBe('000123')
        ->and($receipt->bank_name)->toBe('QNB')
        ->and($receipt->cheque_date)->toStartWith('2026-12-15');
});

it('stores the cheque details on a pay-existing service receipt', function () {
    $this->helper->storeServicePayLater($this->rentOutId, $this->form);

    $receipt = $this->helper->storeServicePayExisting($this->rentOutId, array_merge($this->form, [
        'cheque_no' => '000456', 'bank_name' => 'Doha Bank', 'cheque_date' => null,
    ]))['data'];

    expect($receipt->cheque_no)->toBe('000456')
        ->and($receipt->bank_name)->toBe('Doha Bank');
});

it('clears the cheque details when an edit switches the payment off cheque', function () {
    $receipt = $this->helper->storeServicePayExisting($this->rentOutId, array_merge($this->form, [
        'cheque_no' => '000789', 'bank_name' => 'QIB',
    ]))['data'];

    $response = $this->helper->update($receipt->id, [
        'amount' => 250,
        'account_id' => (string) $this->cardId,
        'cheque_no' => null, 'bank_name' => null, 'cheque_date' => null,
    ]);

    expect($response['data']->cheque_no)->toBeNull()
        ->and($response['data']->bank_name)->toBeNull();
});

it('asks for the bank and cheque number when the service is paid by cheque, and saves them', function () {
    $chequeId = DB::table('accounts')->insertGetId([
        'tenant_id' => $this->tenantId, 'name' => 'Cheque '.Str::random(6), 'account_type' => 'asset', 'is_cheque' => 1,
    ]);
    Configuration::create(['tenant_id' => $this->tenantId, 'key' => 'payment_methods', 'value' => json_encode([$this->cardId, $chequeId])]);
    TenantCache::forget('payment_methods');
    auth()->user()->givePermissionTo(Permission::findOrCreate('rent out lease.payment', 'web'));

    $component = Livewire::test(ServicePaymentModal::class)
        ->call('openModal', $this->rentOutId)
        ->set('form.amount', 250)
        ->set('form.category', (string) $this->categoryId)
        ->set('form.account_id', (string) $chequeId)
        ->assertSee('Cheque No')
        ->call('payNow')
        ->assertHasErrors(['form.bank_name', 'form.cheque_no']);

    $component->set('form.bank_name', 'QNB')
        ->set('form.cheque_no', '000321')
        ->set('form.cheque_date', '2026-12-20')
        ->call('payNow')
        ->assertHasNoErrors();

    $receipt = DB::table('rent_out_transactions')->where('rent_out_id', $this->rentOutId)->where('credit', '>', 0)->first();
    expect($receipt->cheque_no)->toBe('000321')
        ->and($receipt->bank_name)->toBe('QNB')
        ->and((int) $receipt->account_id)->toBe($chequeId);
});

it('hides the cheque fields for a non-cheque payment method', function () {
    Configuration::create(['tenant_id' => $this->tenantId, 'key' => 'payment_methods', 'value' => json_encode([$this->cardId])]);
    TenantCache::forget('payment_methods');

    Livewire::test(ServicePaymentModal::class)
        ->call('openModal', $this->rentOutId)
        ->set('form.account_id', (string) $this->cardId)
        ->assertDontSee('Cheque No');
});
