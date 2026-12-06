<?php

use App\Actions\Product\WeighedBarcode\ResolveAction;
use App\Actions\Sale\Pos\GetProductByBarcodeAction;
use App\Livewire\Inventory\Barcode\CartPage;
use App\Models\Configuration;
use App\Models\WeighedBarcode;
use App\Services\TenantService;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\PosWorld;

/**
 * Weighing counter labels: the barcode cart mints one barcode per product +
 * weight + total, and every scan reads that weight and total back.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create(price: 50);
    $this->actingAs($this->world->user);
    session(['branch_id' => $this->world->branch->id]);

    $this->inventoryId = DB::table('inventories')->where('product_id', $this->world->product->id)->value('id');
    $this->productBarcode = DB::table('inventories')->where('id', $this->inventoryId)->value('barcode');

    $this->resolve = fn (array $overrides = []): array => (new ResolveAction())->execute($overrides + [
        'product_id' => $this->world->product->id,
        'inventory_id' => $this->inventoryId,
        'weight' => 1.5,
        'unit_price' => 20,
        'tax' => 0,
        'total_price' => 30,
    ], $this->world->user->id);
});

it('gives the same barcode every time the same product, weight and total come back', function (): void {
    $first = ($this->resolve)();
    $again = ($this->resolve)(['weight' => '1.5000', 'total_price' => '30.00']);

    expect($first['success'])->toBeTrue()
        ->and($again['data']->id)->toBe($first['data']->id)
        ->and($again['data']->barcode)->toBe($first['data']->barcode)
        ->and(WeighedBarcode::count())->toBe(1);
});

it('mints a short in-store code without padding zeros', function (): void {
    $barcode = ($this->resolve)()['data']->barcode;

    expect($barcode)->toMatch('/^29[1-9]\d*$/')
        ->and(strlen($barcode))->toBeLessThan(13)
        ->and((int) substr($barcode, -1))->toBe(ResolveAction::checkDigit(substr($barcode, 0, -1)));
});

it('mints a new barcode when the weight or the total changes', function (): void {
    $base = ($this->resolve)()['data'];
    $heavier = ($this->resolve)(['weight' => 2, 'total_price' => 40])['data'];
    $repriced = ($this->resolve)(['total_price' => 31.5])['data'];

    expect(collect([$base->barcode, $heavier->barcode, $repriced->barcode])->unique())->toHaveCount(3);
});

it('refuses a weight of zero', function (): void {
    $response = ($this->resolve)(['weight' => 0]);

    expect($response['success'])->toBeFalse()
        ->and($response['message'])->toContain('weight')
        ->and(WeighedBarcode::count())->toBe(0);
});

it('steps around a number a product barcode already uses', function (): void {
    $pending = WeighedBarcode::factory()->create([
        'product_id' => $this->world->product->id,
        'weight' => 1.5,
        'total_price' => 30,
    ]);
    $body = WeighedBarcode::PREFIX.$pending->id;
    $taken = $body.ResolveAction::checkDigit($body);
    DB::table('inventories')->where('id', $this->inventoryId)->update(['barcode_number' => $taken]);

    $barcode = ($this->resolve)()['data']->barcode;

    expect($barcode)->not->toBe($taken)->toMatch('/^29\d+$/');
});

it('keeps one tenant from scanning another tenant\'s weighed barcode', function (): void {
    $barcode = ($this->resolve)()['data']->barcode;

    $other = PosWorld::create();
    app(TenantService::class)->setCurrentTenant($other->tenant);

    expect(WeighedBarcode::findByBarcode($barcode))->toBeNull();
});

it('prices the sale line so it comes back to the printed total', function (): void {
    $taxed = ($this->resolve)(['weight' => 0.75, 'unit_price' => 12, 'tax' => 5, 'total_price' => 9.45])['data'];
    $typed = ($this->resolve)(['weight' => 0.75, 'unit_price' => 12, 'tax' => 0, 'total_price' => 10])['data'];

    $lineTotal = fn (array $line): float => round($line['unit_price'] * $line['quantity'] * (1 + $line['tax'] / 100), 2);

    expect($taxed->saleLine())->toMatchArray(['quantity' => 0.75, 'unit_price' => 12.0, 'tax' => 5.0])
        ->and($lineTotal($taxed->saleLine()))->toBe(9.45)
        ->and($lineTotal($typed->saleLine()))->toBe(10.0);
});

describe('barcode cart', function (): void {
    beforeEach(function (): void {
        Configuration::updateOrCreate(['key' => 'print_quantity_label'], ['value' => 'weight']);
    });

    it('prints weight-mode rows with their weighed barcode and reuses it on reprint', function (): void {
        $component = Livewire::test(CartPage::class)
            ->set('cartItems', [])
            ->call('addToCart', $this->inventoryId);
        $key = array_key_first($component->get('cartItems'));

        $component->set("cartItems.{$key}.unit_price", 20)
            ->set("cartItems.{$key}.weight", 1.5)
            ->call('printBarcodes')
            ->assertHasNoErrors();

        $printed = session('print_cart_items')[$key];
        $weighed = WeighedBarcode::where('weight', 1.5)->sole();

        expect($printed['weighed_barcode'])->toBe($weighed->barcode)
            ->and($weighed->weight)->toBe(1.5)
            ->and($weighed->total_price)->toBe(30.0)
            ->and($component->instance()->weighedBarcodeFor($component->get('cartItems')[$key]))->toBe($weighed->barcode);

        $minted = WeighedBarcode::count();
        $component->call('printBarcodes');

        expect(WeighedBarcode::count())->toBe($minted)
            ->and($weighed->fresh()->print_count)->toBe(2);
    });

    it('updates the row barcode live as its weight changes, without printing', function (): void {
        $component = Livewire::test(CartPage::class)
            ->set('cartItems', [])
            ->call('addToCart', $this->inventoryId);
        $key = array_key_first($component->get('cartItems'));
        $barcodeOf = fn (): ?string => $component->instance()->weighedBarcodeFor($component->get('cartItems')[$key]);

        $component->set("cartItems.{$key}.unit_price", 20)->set("cartItems.{$key}.weight", 1.5);
        $atOneAndHalf = $barcodeOf();

        $component->set("cartItems.{$key}.weight", 2);
        $atTwo = $barcodeOf();

        $component->set("cartItems.{$key}.weight", 1.5);

        expect($atOneAndHalf)->toMatch('/^29\d+$/')
            ->and($atTwo)->toMatch('/^29\d+$/')->not->toBe($atOneAndHalf)
            ->and($barcodeOf())->toBe($atOneAndHalf)
            ->and(WeighedBarcode::where('weight', 2)->value('total_price'))->toBe(40.0)
            ->and(WeighedBarcode::sum('print_count'))->toBe(0);
    });

    it('gives a scanned weighed label its own barcode without minting one for the starting weight', function (): void {
        $weighed = ($this->resolve)(['weight' => 0.8, 'unit_price' => 20, 'total_price' => 16])['data'];

        Livewire::test(CartPage::class)
            ->set('cartItems', [])
            ->set('barcodeInput', $weighed->barcode)
            ->call('handleBarcodeScan');

        expect(WeighedBarcode::count())->toBe(1);
    });

    it('loads a scanned weighed label back as a row with its weight and MRP', function (): void {
        $weighed = ($this->resolve)(['weight' => 0.8, 'unit_price' => 20, 'total_price' => 16])['data'];

        $component = Livewire::test(CartPage::class)
            ->set('cartItems', [])
            ->set('barcodeInput', $weighed->barcode)
            ->call('handleBarcodeScan');

        $row = collect($component->get('cartItems'))->first();

        expect($row)->toMatchArray([
            'product_id' => $this->world->product->id,
            'weight' => 0.8,
            'price' => 16.0,
            'weighed_barcode' => $weighed->barcode,
        ]);
    });
});

describe('POS barcode lookup', function (): void {
    it('answers a weighed barcode with the label quantity and total', function (): void {
        $weighed = ($this->resolve)(['weight' => 1.25, 'unit_price' => 20, 'total_price' => 25])['data'];

        $result = (new GetProductByBarcodeAction())->execute($weighed->barcode, 'normal', $this->world->branch->id);

        expect($result['success'])->toBeTrue()
            ->and($result['data']['id'])->toBe($this->inventoryId)
            ->and($result['data']['barcode'])->toBe($weighed->barcode)
            ->and($result['data']['weighed'])->toMatchArray([
                'weighed_barcode_id' => $weighed->id,
                'quantity' => 1.25,
                'unit_price' => 20.0,
                'total' => 25.0,
            ]);
    });

    it('still answers a product barcode without a weighed line', function (): void {
        DB::table('products')->where('id', $this->world->product->id)->update(['barcode_number' => 'PLAIN-001']);
        $barcode = DB::table('products')->where('id', $this->world->product->id)->value('barcode');

        $result = (new GetProductByBarcodeAction())->execute($barcode, 'normal', $this->world->branch->id);

        expect($result['success'])->toBeTrue()
            ->and($result['data']['weighed'])->toBeNull();
    });
});

describe('mobile products lookup', function (): void {
    it('answers a weighed barcode with its product and the label line, priced against the product tax', function (): void {
        DB::table('products')->where('id', $this->world->product->id)->update(['tax' => 5]);
        $weighed = ($this->resolve)(['weight' => 110, 'unit_price' => 1, 'tax' => 10, 'total_price' => 121])['data'];

        $row = $this->getJson($this->world->url("/api/v1/products?in_stock_only=0&per_page=1&barcode={$weighed->barcode}"))
            ->assertSuccessful()
            ->json('data.data.0');

        expect($row['id'])->toBe($this->world->product->id)
            ->and($row['weighed'])->toMatchArray(['weighed_barcode_id' => $weighed->id, 'quantity' => 110, 'tax' => 5, 'total' => 121])
            ->and(round($row['weighed']['unit_price'] * 110 * 1.05, 2))->toBe(121.0);
    });

    it('leaves the weighed line off a plain product lookup', function (): void {
        $row = $this->getJson($this->world->url('/api/v1/products?in_stock_only=0&per_page=1&product_id='.$this->world->product->id))
            ->assertSuccessful()
            ->json('data.data.0');

        expect($row['weighed'])->toBeNull();
    });
});
