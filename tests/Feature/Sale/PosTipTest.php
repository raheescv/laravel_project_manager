<?php

use App\Actions\Sale\UpdateAction;
use App\Helpers\SaleHelper;
use App\Http\Controllers\SaleController;
use App\Models\Configuration;
use App\Models\JournalEntry;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Support\TipsPayable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\PosWorld;

/**
 * Settings → Sale → Enable Tip on the web POS. As on mobile, the tip is stored in
 * its own column, stays out of the grand total and is collected with the payment.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    $this->actingAs($this->world->user);
    session(['branch_id' => $this->world->branch->id]);
});

/** @return array<string, mixed> */
function posTipPageProps(?int $saleId = null): array
{
    $request = Request::create('/sale/pos', 'GET', server: ['HTTP_X_INERTIA' => 'true']);

    return app(SaleController::class)->posPage($saleId)->toResponse($request)->getData(true)['props'];
}

function submitTippedPosSale(PosWorld $world, array $overrides = []): TestResponse
{
    $inventoryId = DB::table('inventories')
        ->where('product_id', $world->product->id)
        ->where('branch_id', $world->branch->id)
        ->value('id');

    return test()->withSession(['branch_id' => $world->branch->id])->postJson($world->url('/pos/submit'), array_merge([
        'id' => null,
        'date' => today()->toDateString(),
        'employee_id' => $world->user->id,
        'sale_type' => 'normal',
        'account_id' => $world->accounts['general_customer'],
        'customer_mobile' => null,
        'other_discount' => 0,
        'round_off' => 0,
        'tip' => 5,
        'gross_amount' => 50,
        'item_discount' => 0,
        'tax_amount' => 0,
        'total' => 50,
        'grand_total' => 50,
        'items' => [[
            'inventory_id' => $inventoryId,
            'product_id' => $world->product->id,
            'unit_id' => $world->product->unit_id,
            'employee_id' => $world->user->id,
            'unit_price' => 50,
            'quantity' => 1,
            'conversion_factor' => 1,
            'discount' => 0,
            'tax' => 0,
        ]],
        'comboOffers' => [],
        'payment_method' => $world->accounts['cash'],
        'custom_payment_data' => ['payments' => []],
        'send_to_whatsapp' => false,
        'notes' => null,
        'status' => 'completed',
    ], $overrides));
}

it('tells the POS whether tips are enabled', function (?string $setting, bool $expected): void {
    if ($setting === null) {
        Configuration::where('key', 'enable_tip')->delete();
    } else {
        Configuration::updateOrCreate(['key' => 'enable_tip'], ['value' => $setting]);
    }

    expect(posTipPageProps()['tipEnabled'])->toBe($expected);
})->with([
    'on' => ['yes', true],
    'off' => ['no', false],
    'never saved' => [null, true],
]);

it('collects the tip with the payment and keeps it out of the grand total', function (): void {
    $saleId = submitTippedPosSale($this->world)->assertSuccessful()->json('sale_id');
    $sale = Sale::withoutGlobalScopes()->find($saleId);

    expect((float) $sale->tip)->toBe(5.0)
        ->and((float) $sale->grand_total)->toBe(50.0)
        ->and((float) $sale->paid)->toBe(55.0)
        ->and((float) $sale->balance)->toBe(0.0)
        ->and((float) SalePayment::withoutGlobalScopes()->where('sale_id', $saleId)->sum('amount'))->toBe(55.0);
});

it('reopens a tipped sale with its tip and the button that paid it', function (): void {
    $saleId = submitTippedPosSale($this->world)->assertSuccessful()->json('sale_id');

    $saleData = posTipPageProps($saleId)['saleData'];

    expect((float) $saleData['tip'])->toBe(5.0)
        ->and($saleData['payment_method'])->toBe($this->world->accounts['cash']);
});

it('keeps the tip on a draft without taking a payment', function (): void {
    $saleId = submitTippedPosSale($this->world, ['status' => 'draft'])->assertSuccessful()->json('sale_id');

    expect((float) Sale::withoutGlobalScopes()->find($saleId)->tip)->toBe(5.0)
        ->and(SalePayment::withoutGlobalScopes()->where('sale_id', $saleId)->count())->toBe(0);
});

it('refuses a negative tip', function (): void {
    submitTippedPosSale($this->world, ['tip' => -1])->assertUnprocessable()->assertJsonValidationErrors('tip');
});

it('prints the tip on the receipt with no negative balance', function (): void {
    $saleId = submitTippedPosSale($this->world)->assertSuccessful()->json('sale_id');

    expect((new SaleHelper())->saleInvoice($saleId))
        ->toContain('<b>Tip (')
        ->not->toContain('<b>Balance (');
});

/** Net debit (positive) or credit (negative) standing on an account. */
function posTipLedgerNet(int $accountId): float
{
    $entries = JournalEntry::where('account_id', $accountId)->get();

    return round((float) $entries->sum('debit') - (float) $entries->sum('credit'), 2);
}

it('holds a paid tip in Tips Payable and leaves the customer settled', function (): void {
    submitTippedPosSale($this->world)->assertSuccessful();

    expect(posTipLedgerNet(TipsPayable::accountId()))->toBe(-5.0)
        ->and(posTipLedgerNet($this->world->accounts['general_customer']))->toBe(0.0)
        ->and(posTipLedgerNet($this->world->accounts['cash']))->toBe(55.0)
        ->and(posTipLedgerNet($this->world->accounts['sale']))->toBe(-50.0);
});

it('charges the tip to the customer on a credit sale', function (): void {
    $saleId = submitTippedPosSale($this->world, ['payment_method' => 'credit'])->assertSuccessful()->json('sale_id');

    expect((float) Sale::withoutGlobalScopes()->find($saleId)->balance)->toBe(55.0)
        ->and(posTipLedgerNet($this->world->accounts['general_customer']))->toBe(55.0)
        ->and(posTipLedgerNet(TipsPayable::accountId()))->toBe(-5.0);
});

it('takes the tip back out of Tips Payable when the sale is cancelled', function (): void {
    $saleId = submitTippedPosSale($this->world)->assertSuccessful()->json('sale_id');

    $response = (new UpdateAction())->execute(['status' => 'cancelled'], $saleId, $this->world->user->id);

    expect($response['success'])->toBeTrue()
        ->and(posTipLedgerNet(TipsPayable::accountId()))->toBe(0.0);
});

it('posts no tip entry on a sale without one', function (): void {
    submitTippedPosSale($this->world, ['tip' => 0])->assertSuccessful();

    expect(posTipLedgerNet(TipsPayable::accountId()))->toBe(0.0);
});
