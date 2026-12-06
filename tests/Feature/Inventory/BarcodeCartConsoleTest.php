<?php

use App\Http\Controllers\BarcodeController;
use App\Livewire\Inventory\Barcode\CartPage;
use App\Models\Configuration;
use App\Models\Purchase;
use App\Support\BarcodeFonts;
use App\Support\BarcodeLabel;
use App\Support\BarcodeTemplateConfiguration;
use App\Support\TenantCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;

/**
 * Print cart rows carry their own MRP, and their weight when the sale setting
 * "Quantity Label In Print" is Weight; the template decides row-per-scan.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create(price: 50);
    $this->actingAs($this->world->user);
    session(['branch_id' => $this->world->branch->id]);

    $this->inventoryId = DB::table('inventories')->where('product_id', $this->world->product->id)->value('id');
    $this->barcode = DB::table('inventories')->where('id', $this->inventoryId)->value('barcode');

    $this->useCurrency = function (string $code, string $symbol): void {
        foreach (['currency_code' => $code, 'base_currency_code' => $code, 'currency_symbol' => $symbol] as $key => $value) {
            Configuration::updateOrCreate(['key' => $key], ['value' => $value]);
            TenantCache::forget($key);
        }
    };
    ($this->useCurrency)('RS', 'ر.ق');

    $this->printWeights = fn () => Configuration::updateOrCreate(['key' => 'print_quantity_label'], ['value' => 'weight']);

    $this->useTemplate = function (string $type): void {
        BarcodeTemplateConfiguration::saveConfiguration([
            'default_template' => 'shop',
            'templates' => [
                'shop' => ['name' => 'Shop', 'type' => $type, 'settings' => ['type' => $type]],
            ],
        ]);
    };
});

it('drops the print cart keys an earlier build saved on templates', function (): void {
    $jewellery = BarcodeTemplateConfiguration::normalizeSettings(['fields' => ['weight' => ['visible' => true]], 'cart' => ['separate_rows' => true]], 'jewellery_tag');
    $standard = BarcodeTemplateConfiguration::normalizeSettings(['weight' => ['visible' => true], 'elements' => ['weight' => ['top' => 1]]], 'standard');

    expect($jewellery['fields'])->not->toHaveKey('weight')
        ->and($jewellery)->not->toHaveKey('cart')
        ->and($standard)->not->toHaveKey('weight')
        ->and($standard['elements'])->not->toHaveKey('weight');
});

it('adds to the existing row when separate rows is off', function (): void {
    ($this->useTemplate)('standard');

    $component = Livewire::test(CartPage::class)
        ->set('cartItems', [])
        ->set('barcodeInput', $this->barcode)->call('handleBarcodeScan')
        ->set('barcodeInput', $this->barcode)->call('handleBarcodeScan');

    expect($component->get('cartItems'))->toHaveCount(1)
        ->and($component->get("cartItems.inventory_{$this->inventoryId}.quantity"))->toBe(2);
});

it('adds a new row per scan when the console switch is on, and remembers it', function (): void {
    ($this->useTemplate)('standard');

    $component = Livewire::test(CartPage::class)
        ->set('cartItems', [])
        ->set('separateRows', true)
        ->set('barcodeInput', $this->barcode)->call('handleBarcodeScan')
        ->set('barcodeInput', $this->barcode)->call('handleBarcodeScan');

    $rows = $component->get('cartItems');
    expect($rows)->toHaveCount(2)
        ->and(collect($rows)->pluck('inventory_id')->unique()->all())->toBe([$this->inventoryId])
        ->and(collect($rows)->pluck('quantity')->all())->toBe([1, 1]);

    Livewire::test(CartPage::class)->assertSet('separateRows', true);
});

it('asks for a weight per row when quantities print as weight and rows are custom filled', function (): void {
    ($this->printWeights)();
    ($this->useTemplate)('jewellery_tag');
    $key = "inventory_{$this->inventoryId}";

    Livewire::test(CartPage::class)
        ->set('autoFill', false)
        ->set('cartItems', [])
        ->call('addToCart', $this->inventoryId)
        ->call('printBarcodes')
        ->assertDispatched('error')
        ->assertNotDispatched('label-print')
        ->set("cartItems.{$key}.weight", '4.2567')
        ->assertSet("cartItems.{$key}.weight", 4.257)
        ->set("cartItems.{$key}.price", '99')
        ->call('printBarcodes')
        ->assertDispatched('label-print', url: route('inventory::barcode::cart::print', ['template' => 'shop']));

    expect(session('print_cart_items')[$key])->toMatchArray(['weight' => 4.257]);
});

it('prints without a weight when quantities print as qty', function (): void {
    ($this->useTemplate)('standard');

    Livewire::test(CartPage::class)
        ->set('cartItems', [])
        ->call('addToCart', $this->inventoryId)
        ->call('printBarcodes')
        ->assertDispatched('label-print');
});

it('lets every row edit its MRP and falls back to the product MRP when cleared', function (): void {
    ($this->useTemplate)('standard');
    $key = "inventory_{$this->inventoryId}";
    $mrp = round((float) $this->world->product->mrp, 2);

    Livewire::test(CartPage::class)
        ->set('cartItems', [])
        ->call('addToCart', $this->inventoryId)
        ->assertSet("cartItems.{$key}.price", $mrp)
        ->set("cartItems.{$key}.price", '123.456')
        ->assertSet("cartItems.{$key}.price", 123.46)
        ->set("cartItems.{$key}.price", '')
        ->assertSet("cartItems.{$key}.price", $mrp);
});

it('duplicates a row as a new piece without its weight', function (): void {
    ($this->printWeights)();
    ($this->useTemplate)('jewellery_tag');
    $key = "inventory_{$this->inventoryId}";

    $component = Livewire::test(CartPage::class)
        ->set('cartItems', [])
        ->set('autoFill', false)
        ->call('addToCart', $this->inventoryId)
        ->set("cartItems.{$key}.weight", 3)
        ->call('duplicateRow', $key);

    expect(collect($component->get('cartItems'))->pluck('weight')->all())->toEqual([3, null]);
});

it('prints the row MRP and its weight on the jewellery qty line', function (): void {
    ($this->printWeights)();
    $settings = BarcodeTemplateConfiguration::normalizeSettings([], 'jewellery_tag');

    $html = view('inventory.barcode-cart-print', [
        'settings' => $settings,
        'company_name' => 'Shop',
        'company_logo' => '',
        'cartItems' => [
            'a' => ['item_type' => 'inventory', 'inventory_id' => $this->inventoryId, 'quantity' => 1, 'price' => 99, 'weight' => 4.25],
            'b' => ['item_type' => 'inventory', 'inventory_id' => $this->inventoryId, 'quantity' => 1, 'price' => 120.5, 'weight' => 5.1],
        ],
    ])->render();

    expect($html)->toContain('RS 99.00')->toContain('RS 120.50')
        ->toContain('Wt 4.250 g')->toContain('Wt 5.100 g')
        ->not->toContain('Qty 1');
});

it('replaces a legacy QR price prefix on a jewellery tag with the Settings currency', function (): void {
    $settings = BarcodeTemplateConfiguration::normalizeSettings(['fields' => ['price' => ['prefix' => 'QR']]], 'jewellery_tag');

    expect($settings['fields']['price']['prefix'])->toBe('')
        ->and(BarcodeLabel::fieldValue('price', $settings['fields']['price'], $this->world->product, 1, null, ['price' => 10]))->toBe('RS 10.00');
});

it('prints the amount before tax, the tax and the total on a jewellery tag', function (): void {
    ($this->printWeights)();
    $settings = BarcodeTemplateConfiguration::normalizeSettings(['fields' => [
        'amount' => ['visible' => true],
        'tax' => ['visible' => true, 'prefix' => 'GST'],
        'price' => ['prefix' => 'Total'],
    ]], 'jewellery_tag');

    $html = view('inventory.barcode-cart-print', [
        'settings' => $settings,
        'company_name' => 'Shop',
        'company_logo' => '',
        'cartItems' => [
            'a' => ['item_type' => 'inventory', 'inventory_id' => $this->inventoryId, 'quantity' => 1, 'price' => 1030, 'weight' => 20, 'tax' => 3],
        ],
    ])->render();

    expect($html)->toContain('Wt 20.000 g')
        ->toContain('Amount 1,000.00')
        ->toContain('GST 3% 30.00')
        ->toContain('Total RS 1,030.00');
});

it('fits the jewellery tag text lines into the wing', function (): void {
    $settings = ['wing_width' => 20, 'height' => 13, 'inner_padding' => 1.5];
    $line = fn (string $value, int $size, bool $bold = false): array => ['field' => ['font_size' => $size, 'bold' => $bold], 'value' => $value];

    $roomy = BarcodeLabel::fitFontSizes($settings, ['product_name' => $line('RING', 7, true), 'price' => $line('RS 99.00', 8, true)]);
    expect($roomy)->toBe(['product_name' => 7.0, 'price' => 8.0]);

    $lines = [
        'product_name' => $line('RING SILVER 925', 7, true),
        'qty' => $line('Wt 20.000 g', 6),
        'amount' => $line('Amount 1,000.00', 6),
        'tax' => $line('GST 3% 30.00', 6),
        'price' => $line('Total RS 1,030.00', 8, true),
        'size' => $line('Size 12', 6),
    ];
    $sizes = BarcodeLabel::fitFontSizes($settings, $lines);
    $contentPx = (20 - 3) * 96 / 25.4;
    $stackPx = array_sum(array_map(fn (float $size): float => $size * 1.15, $sizes));

    expect($sizes['price'] * 0.6 * mb_strlen('Total RS 1,030.00'))->toBeLessThanOrEqual($contentPx + 0.5)
        ->and($stackPx)->toBeLessThanOrEqual((13 - 3) * 96 / 25.4 + 0.5)
        ->and(min($sizes))->toBeGreaterThanOrEqual(4.0);
});

it('resets a jewellery tag to name, weight, amount, tax and MRP, sized to fit', function (): void {
    $settings = BarcodeTemplateConfiguration::normalizeSettings([], 'jewellery_tag');

    expect(array_keys(BarcodeLabel::orderedFields($settings)))->toBe(['product_name', 'qty', 'amount', 'tax', 'price'])
        ->and($settings['fields']['price']['prefix'])->toBe('MRP')
        ->and(BarcodeLabel::fieldValue('tax', $settings['fields']['tax'], $this->world->product, 1, null, ['price' => 50, 'tax' => 0]))->toBe('');

    $lines = collect(BarcodeLabel::orderedFields($settings))->map(fn (array $field): array => ['field' => $field, 'value' => 'Amount 1,000.00'])->all();
    $lines['price']['value'] = 'Total RS 1,030.00';
    $lines['product_name']['value'] = 'RING';
    $fitted = BarcodeLabel::fitFontSizes($settings, $lines);

    expect(array_sum(array_map(fn (float $size): float => $size * 1.15, $fitted)))
        ->toBeLessThanOrEqual(((float) $settings['height'] - 2 * (float) $settings['inner_padding']) * 96 / 25.4);
});

it('prints the row value as its qty, not as grams, when quantities print as qty', function (): void {
    $settings = BarcodeTemplateConfiguration::normalizeSettings([], 'jewellery_tag');

    $html = view('inventory.barcode-cart-print', [
        'settings' => $settings,
        'company_name' => 'Shop',
        'company_logo' => '',
        'cartItems' => [
            'a' => ['item_type' => 'inventory', 'inventory_id' => $this->inventoryId, 'quantity' => 1, 'price' => 99, 'weight' => 4.25],
        ],
    ])->render();

    expect($html)->toContain('RS 99.00')->toContain('Qty 4.25')->not->toContain('4.250 g');
});

it('prints the weight, the Settings currency and physical alignment on a standard sticker', function (): void {
    ($this->printWeights)();
    $this->world->product->update(['name_arabic' => 'ثوب سويسري 3.5 متر']);
    ($this->useCurrency)('AED', 'د.إ');
    $settings = BarcodeTemplateConfiguration::normalizeSettings([
        'qty' => ['visible' => true],
        'price' => ['align' => 'left'],
        'price_arabic' => ['align' => 'right'],
        'product_name_arabic' => ['char_limit' => 40],
    ], 'standard');

    $html = view('inventory.barcode-cart-print', [
        'settings' => $settings,
        'company_name' => 'Shop',
        'company_logo' => '',
        'cartItems' => [
            'a' => ['item_type' => 'inventory', 'inventory_id' => $this->inventoryId, 'quantity' => 1, 'price' => 77, 'weight' => 2.5],
        ],
    ])->render();

    expect($html)->toContain('77.00')->toContain('Wt 2.500 g')
        ->toContain('content: "AED";')->toContain('content: "د.إ";')->not->toContain('"QR')
        ->and(substr_count($html, 'margin-inline-end: 0.3em;'))->toBe(2)
        ->and($html)->toContain('justify-content: right')->toContain('justify-content: left')
        ->not->toContain('justify-content: flex-end')->not->toContain('justify-content: flex-start')
        ->toContain('dir="rtl">ثوب سويسري 3.5 متر</bdi>')->not->toContain('<bdo');
});

it('prints the barcode number as text in the label font, not the barcode image bitmap font', function (string $view): void {
    $settings = BarcodeTemplateConfiguration::normalizeSettings(['barcode' => ['font_family' => '', 'font_size' => 13]], 'standard');

    $html = view($view, [
        'settings' => $settings,
        'product' => $this->world->product,
        'barcode' => $this->barcode,
        'conversionFactor' => 1,
        'company_name' => 'Shop',
        'company_logo' => '',
        'cartItems' => [
            'a' => ['item_type' => 'inventory', 'inventory_id' => $this->inventoryId, 'quantity' => 1, 'price' => 99],
        ],
    ])->render();

    expect($html)->toContain('<div class="barcode-value">'.$this->barcode.'</div>')
        ->toMatch('/\.barcode-value \{[^}]*font-size: 13px;[^}]*font-family: '.preg_quote(BarcodeFonts::elementStack($settings, 'barcode'), '/').';/');
})->with(['single label' => 'inventory.barcode', 'print cart' => 'inventory.barcode-cart-print']);

it('prints purchase stickers through the template label view, one per purchased unit', function (): void {
    $purchase = Purchase::create([
        'tenant_id' => $this->world->tenant->id,
        'invoice_no' => 'PUR-'.uniqid(),
        'branch_id' => $this->world->branch->id,
        'account_id' => $this->world->accounts['general_customer'],
        'date' => now()->toDateString(),
        'gross_amount' => 30,
        'total' => 30,
        'status' => 'completed',
        'created_by' => $this->world->user->id,
        'updated_by' => $this->world->user->id,
    ]);
    $purchase->items()->create([
        'product_id' => $this->world->product->id,
        'unit_id' => $this->world->product->unit_id,
        'unit_price' => 10,
        'quantity' => 3,
        'created_by' => $this->world->user->id,
        'updated_by' => $this->world->user->id,
    ]);

    $this->world->user->givePermissionTo(Permission::firstOrCreate(['name' => 'purchase.barcode print', 'guard_name' => 'web']));

    $rendered = null;
    View::composer('inventory.barcode-cart-print', function ($view) use (&$rendered): void {
        $rendered = $view->getData();
    });

    $this->get($this->world->url("/purchase/barcode-print/{$purchase->id}"))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    expect($rendered['cartItems'])->toEqual([
        ['item_type' => 'inventory', 'inventory_id' => $this->inventoryId, 'quantity' => 3],
    ]);
});

it('draws the barcode bars as vector SVG so printer drivers print them solid', function (): void {
    $svg = BarcodeLabel::barsSvg('5010000053', 'C128', 4, 30);

    expect($svg)->toStartWith('<svg viewBox="0 0 ')
        ->toContain('preserveAspectRatio="none"')
        ->toContain('shape-rendering="crispEdges"')
        ->toContain('<rect ')
        ->not->toContain('<text')
        ->not->toContain('<?xml');
});

it('follows Quantity Label In Print for the qty caption', function (): void {
    expect(BarcodeLabel::quantityCaption())->toBe('Qty');

    ($this->printWeights)();

    expect(BarcodeLabel::quantityCaption())->toBe('Weight')
        ->and(BarcodeLabel::rowValues([], ['price' => '10', 'weight' => '1.5']))->toBe(['price' => 10.0, 'weight' => 1.5, 'qty' => null, 'tax' => null, 'mfg_date' => null, 'exp_date' => null]);
});

it('shows each cart row with its product category', function (): void {
    ($this->useTemplate)('standard');

    $component = Livewire::test(CartPage::class)
        ->set('cartItems', [])
        ->call('addToCart', $this->inventoryId);

    expect($component->get("cartItems.inventory_{$this->inventoryId}.category_name"))->toBe('General');
    $component->assertSeeHtml('<span class="bcx-cart__category">General</span>');
});

it('lets the label count be typed, keeping it at least one', function (): void {
    ($this->useTemplate)('standard');
    $key = "inventory_{$this->inventoryId}";

    Livewire::test(CartPage::class)
        ->set('cartItems', [])
        ->call('addToCart', $this->inventoryId)
        ->assertSeeHtml('wire:model.blur="cartItems.'.$key.'.quantity"')
        ->set("cartItems.{$key}.quantity", '25')
        ->assertSet("cartItems.{$key}.quantity", 25)
        ->set("cartItems.{$key}.quantity", '0')
        ->assertSet("cartItems.{$key}.quantity", 1)
        ->set("cartItems.{$key}.quantity", '')
        ->assertSet("cartItems.{$key}.quantity", 1);

    expect(session('cart_items')[$key]['quantity'])->toBe(1);
});

it('drops a row stub that a late edit recreates after the row was removed', function (): void {
    ($this->useTemplate)('standard');
    $key = "inventory_{$this->inventoryId}";

    Livewire::test(CartPage::class)
        ->set('cartItems', [])
        ->call('addToCart', $this->inventoryId)
        ->call('removeFromCart', $key)
        ->set("cartItems.{$key}.mfg_date", '2026-11-02')
        ->assertSet('cartItems', []);

    expect(session('cart_items'))->toBe([]);
});

it('opens the cart past row stubs an earlier build saved to the session', function (): void {
    ($this->useTemplate)('standard');
    $key = "inventory_{$this->inventoryId}";

    Livewire::test(CartPage::class)
        ->set('cartItems', [])
        ->call('addToCart', $this->inventoryId);

    session(['cart_items' => session('cart_items') + ['inventory_999999' => ['mfg_date' => '2026-11-02']]]);

    expect(array_keys(Livewire::test(CartPage::class)->get('cartItems')))->toBe([$key]);
});

it('stacks cart rows into captioned cards sooner when the template adds date columns', function (): void {
    ($this->useTemplate)('standard');

    $narrow = Livewire::test(CartPage::class)
        ->set('cartItems', [])
        ->call('addToCart', $this->inventoryId)
        ->assertSeeHtml('data-label="Labels"')
        ->assertDontSeeHtml('data-label="Exp Date"');

    preg_match('/@container bcx-stage \\(max-width: (\\d+)px\\)/', $narrow->html(), $plain);

    BarcodeTemplateConfiguration::saveConfiguration([
        'default_template' => 'shop',
        'templates' => [
            'shop' => ['name' => 'Shop', 'type' => 'standard', 'settings' => [
                'type' => 'standard',
                'mfg_date' => ['visible' => true],
                'exp_date' => ['visible' => true],
            ]],
        ],
    ]);

    $dated = Livewire::test(CartPage::class)
        ->set('cartItems', [])
        ->call('addToCart', $this->inventoryId)
        ->assertSeeHtml('data-label="Mfg Date"')
        ->assertSeeHtml('data-label="Exp Date"');

    preg_match('/@container bcx-stage \\(max-width: (\\d+)px\\)/', $dated->html(), $withDates);

    expect((int) $withDates[1])->toBe((int) $plain[1] + 2 * 164);
});

it('titles cart rows with the category when Item Label In Print is Category', function (): void {
    ($this->useTemplate)('standard');
    Configuration::updateOrCreate(['key' => 'print_item_label'], ['value' => 'category']);

    Livewire::test(CartPage::class)
        ->set('cartItems', [])
        ->call('addToCart', $this->inventoryId)
        ->assertSeeHtml('title="General">General</div>')
        ->assertSeeHtml('<span class="bcx-cart__category">'.$this->world->product->name.'</span>');
});

it('fills in the category for cart rows saved before it was carried', function (): void {
    session(['cart_items' => [
        "inventory_{$this->inventoryId}" => ['item_type' => 'inventory', 'inventory_id' => $this->inventoryId, 'product_id' => $this->world->product->id, 'name' => 'Old row', 'barcode' => $this->barcode, 'mrp' => 50, 'quantity' => 1],
    ]]);

    expect(Livewire::test(CartPage::class)->get("cartItems.inventory_{$this->inventoryId}.category_name"))->toBe('General');
});

it('follows Item Label In Print for the name line on the label', function (): void {
    $product = $this->world->product;
    $render = fn (): string => view('inventory.barcode-cart-print', [
        'settings' => BarcodeTemplateConfiguration::normalizeSettings([], 'jewellery_tag'),
        'company_name' => 'Shop',
        'company_logo' => '',
        'cartItems' => ['a' => ['item_type' => 'inventory', 'inventory_id' => $this->inventoryId, 'quantity' => 1, 'price' => 50]],
    ])->render();

    expect(BarcodeLabel::itemName($product))->toBe($product->name)
        ->and($render())->toContain($product->name);

    Configuration::updateOrCreate(['key' => 'print_item_label'], ['value' => 'category']);

    expect(BarcodeLabel::itemName($product))->toBe('General')
        ->and(BarcodeLabel::itemNameArabic($product))->toBe('')
        ->and($render())->toContain('>General</span>')->toContain('jt-line--wrap')->not->toContain($product->name);
});

it('previews the category name in the template designer when Item Label In Print is Category', function (): void {
    ($this->useTemplate)('jewellery_tag');
    Configuration::updateOrCreate(['key' => 'print_item_label'], ['value' => 'category']);

    $html = app(BarcodeController::class)
        ->preview(Request::create('/', 'GET', ['template' => 'shop', 'product_id' => $this->world->product->id]))
        ->render();

    expect($html)->toContain('>General</span>')->not->toContain($this->world->product->name);
});

it('auto fills new rows with the product MRP and 1 g, and remembers the switch', function (): void {
    ($this->printWeights)();
    ($this->useTemplate)('jewellery_tag');
    $key = "inventory_{$this->inventoryId}";

    Livewire::test(CartPage::class)
        ->set('cartItems', [])
        ->call('addToCart', $this->inventoryId)
        ->assertSet("cartItems.{$key}.price", round((float) $this->world->product->mrp, 2))
        ->assertSet("cartItems.{$key}.weight", 1.0)
        ->call('printBarcodes')
        ->assertDispatched('label-print');

    Livewire::test(CartPage::class)->set('autoFill', false);

    expect(Configuration::where('key', 'barcode_cart_auto_fill')->value('value'))->toBe('0')
        ->and(Livewire::test(CartPage::class)->get('autoFill'))->toBeFalse();
});

it('starts custom filled rows blank and asks for the MRP before printing', function (): void {
    ($this->useTemplate)('jewellery_tag');
    $key = "inventory_{$this->inventoryId}";

    Livewire::test(CartPage::class)
        ->set('autoFill', false)
        ->set('cartItems', [])
        ->call('addToCart', $this->inventoryId)
        ->assertSet("cartItems.{$key}.price", null)
        ->call('printBarcodes')
        ->assertDispatched('error')
        ->assertNotDispatched('label-print')
        ->set("cartItems.{$key}.price", '')
        ->assertSet("cartItems.{$key}.price", null)
        ->set("cartItems.{$key}.price", '80')
        ->set("cartItems.{$key}.weight", '1')
        ->call('printBarcodes')
        ->assertDispatched('label-print');
});

it('applies the fill switch to rows already in the cart', function (): void {
    ($this->printWeights)();
    ($this->useTemplate)('jewellery_tag');
    $mrp = round((float) $this->world->product->mrp, 2);

    $component = Livewire::test(CartPage::class)
        ->set('separateRows', true)
        ->set('cartItems', [])
        ->call('addToCart', $this->inventoryId)
        ->call('addToCart', $this->inventoryId);
    [$first, $second] = array_keys($component->get('cartItems'));

    $component->set("cartItems.{$second}.weight", '2.5')->set("cartItems.{$second}.price", '75')
        ->set('autoFill', false)
        ->assertSet("cartItems.{$first}.price", null)
        ->assertSet("cartItems.{$first}.weight", null)
        ->assertSet("cartItems.{$second}.price", 75.0)
        ->assertSet("cartItems.{$second}.weight", 2.5)
        ->set('autoFill', true)
        ->assertSet("cartItems.{$first}.price", $mrp)
        ->assertSet("cartItems.{$first}.weight", 1.0)
        ->assertSet("cartItems.{$second}.price", 75.0);
});

it('fills the MRP and weight of every row at once', function (): void {
    ($this->printWeights)();
    ($this->useTemplate)('jewellery_tag');

    $component = Livewire::test(CartPage::class)
        ->set('autoFill', false)
        ->set('separateRows', true)
        ->set('cartItems', [])
        ->call('addToCart', $this->inventoryId)
        ->call('addToCart', $this->inventoryId)
        ->set('fillPrice', '250')
        ->set('fillWeight', '3.5')
        ->call('fillAllRows')
        ->assertDispatched('success');

    expect(collect($component->get('cartItems'))->map(fn (array $row): array => [$row['price'], $row['weight']])->values()->all())
        ->toEqual([[250.0, 3.5], [250.0, 3.5]]);
});

it('starts the unit price at the product MRP and adds the product tax to the MRP', function (): void {
    $this->world = PosWorld::create(price: 50, tax: 10);
    session(['branch_id' => $this->world->branch->id]);
    $inventoryId = DB::table('inventories')->where('product_id', $this->world->product->id)->value('id');
    ($this->printWeights)();
    ($this->useTemplate)('jewellery_tag');
    $key = "inventory_{$inventoryId}";
    $mrp = round((float) $this->world->product->mrp, 2);

    $component = Livewire::test(CartPage::class)
        ->set('cartItems', [])
        ->call('addToCart', $inventoryId)
        ->assertSet("cartItems.{$key}.unit_price", $mrp)
        ->assertSet("cartItems.{$key}.tax", 10.0)
        ->assertSet("cartItems.{$key}.price", round($mrp * 1.1, 2))
        ->set("cartItems.{$key}.weight", '2');

    expect($component->get("cartItems.{$key}.price"))->toBe(round($mrp * 2 * 1.1, 2));
});

it('works out the MRP from unit price, weight and tax', function (): void {
    ($this->printWeights)();
    ($this->useTemplate)('jewellery_tag');
    $key = "inventory_{$this->inventoryId}";

    $component = Livewire::test(CartPage::class)
        ->set('cartItems', [])
        ->call('addToCart', $this->inventoryId)
        ->assertSee('Unit Price')
        ->assertSee('Tax %')
        ->set("cartItems.{$key}.unit_price", '300')
        ->set("cartItems.{$key}.weight", '2.5')
        ->set("cartItems.{$key}.tax", '5');

    expect($component->get("cartItems.{$key}.price"))->toBe(787.5);

    $component->set("cartItems.{$key}.price", '800');
    expect($component->get("cartItems.{$key}.price"))->toBe(800.0);

    $component->set("cartItems.{$key}.weight", '1');
    expect($component->get("cartItems.{$key}.price"))->toBe(315.0);
});

it('works out the MRP from unit price and tax per piece when quantities print as qty', function (): void {
    ($this->useTemplate)('standard');
    $key = "inventory_{$this->inventoryId}";

    $component = Livewire::test(CartPage::class)
        ->set('cartItems', [])
        ->call('addToCart', $this->inventoryId)
        ->set("cartItems.{$key}.tax", '10')
        ->set("cartItems.{$key}.unit_price", '100');

    expect($component->get("cartItems.{$key}.price"))->toBe(110.0);
});

it('fills the unit price and tax of every row and works out each MRP', function (): void {
    ($this->printWeights)();
    ($this->useTemplate)('jewellery_tag');

    $component = Livewire::test(CartPage::class)
        ->set('separateRows', true)
        ->set('cartItems', [])
        ->call('addToCart', $this->inventoryId)
        ->call('addToCart', $this->inventoryId);

    $keys = array_keys($component->get('cartItems'));
    $component->set("cartItems.{$keys[1]}.weight", '2')
        ->set('fillUnitPrice', '200')
        ->set('fillTax', '5')
        ->call('fillAllRows')
        ->assertDispatched('success');

    expect(collect($component->get('cartItems'))->pluck('price')->sort()->values()->all())->toEqual([210.0, 420.0]);
});

it('hides the MRP columns when the template prints no price', function (): void {
    BarcodeTemplateConfiguration::saveConfiguration([
        'default_template' => 'plain',
        'templates' => [
            'plain' => ['name' => 'Plain', 'type' => 'jewellery_tag', 'settings' => [
                'type' => 'jewellery_tag',
                'fields' => ['price' => ['visible' => false], 'qty' => ['visible' => false]],
            ]],
        ],
    ]);

    Livewire::test(CartPage::class)
        ->set('autoFill', false)
        ->set('cartItems', [])
        ->call('addToCart', $this->inventoryId)
        ->assertDontSeeHtml('<th class="bcx-cart__num">MRP</th>')
        ->assertDontSeeHtml('<th class="bcx-cart__num">Weight</th>')
        ->assertDontSee('Fill all rows')
        ->call('printBarcodes')
        ->assertDispatched('label-print');
});

it('keeps the Weight column for the MRP when the template does not print the weight', function (): void {
    ($this->printWeights)();
    BarcodeTemplateConfiguration::saveConfiguration([
        'default_template' => 'gold',
        'templates' => [
            'gold' => ['name' => 'Gold', 'type' => 'jewellery_tag', 'settings' => [
                'type' => 'jewellery_tag',
                'weight_calculation' => true,
                'fields' => ['qty' => ['visible' => false]],
            ]],
        ],
    ]);
    $key = "inventory_{$this->inventoryId}";

    expect(BarcodeTemplateConfiguration::resolveSettings('gold')['settings'])->not->toHaveKey('weight_calculation');

    $component = Livewire::test(CartPage::class)
        ->set('cartItems', [])
        ->call('addToCart', $this->inventoryId)
        ->assertSeeHtml('<th class="bcx-cart__num">Weight</th>')
        ->assertSet("cartItems.{$key}.weight", 1.0)
        ->set("cartItems.{$key}.unit_price", '1000')
        ->set("cartItems.{$key}.weight", '2.5')
        ->set("cartItems.{$key}.tax", '3');

    expect($component->get("cartItems.{$key}.price"))->toBe(2575.0);

    $component->call('printBarcodes')->assertDispatched('label-print');

    $html = view('inventory.barcode-cart-print', [
        'settings' => BarcodeTemplateConfiguration::resolveSettings('gold')['settings'],
        'company_name' => 'Shop',
        'company_logo' => '',
        'cartItems' => session('print_cart_items'),
    ])->render();

    expect($html)->toContain('RS 2,575.00')->not->toContain('Wt 2.500 g');
});

it('renders the console with weight and MRP columns in weight mode', function (): void {
    ($this->printWeights)();
    ($this->useTemplate)('jewellery_tag');

    Livewire::test(CartPage::class)
        ->set('cartItems', [])
        ->call('addToCart', $this->inventoryId)
        ->assertSee('MRP')
        ->assertSee('Weight')
        ->assertSee('Labels')
        ->assertSee('Label proof')
        ->assertSee('Separate row per scan');
});

it('opens the print cart full window with a way back to inventory', function (): void {
    $permission = config('permission.models.permission');
    $this->world->user->givePermissionTo($permission::firstOrCreate(['name' => 'inventory.barcode cart', 'guard_name' => 'web']));

    $this->get(route('inventory::barcode::cart::index'))
        ->assertOk()
        ->assertSee('standalone-body', false)
        ->assertSee('href="'.route('inventory::index').'"', false)
        ->assertDontSee('breadcrumb-item', false)
        ->assertSee('const messageOf = (e) => (Array.isArray(e) ? e[0] : e)?.message', false);
});

it('asks for the mfg and exp date per row only when the template prints them', function (): void {
    ($this->useTemplate)('standard');
    $key = "inventory_{$this->inventoryId}";

    Livewire::test(CartPage::class)
        ->set('cartItems', [])
        ->call('addToCart', $this->inventoryId)
        ->assertDontSeeHtml('<th class="bcx-cart__num">Exp Date</th>')
        ->call('printBarcodes')
        ->assertDispatched('label-print');

    BarcodeTemplateConfiguration::saveConfiguration([
        'default_template' => 'shop',
        'templates' => [
            'shop' => ['name' => 'Shop', 'type' => 'standard', 'settings' => [
                'type' => 'standard',
                'mfg_date' => ['visible' => true],
                'exp_date' => ['visible' => true],
            ]],
        ],
    ]);

    Livewire::test(CartPage::class)
        ->set('cartItems', [])
        ->call('addToCart', $this->inventoryId)
        ->assertSeeHtml('<th class="bcx-cart__num">Mfg Date</th>')
        ->assertSeeHtml('<th class="bcx-cart__num">Exp Date</th>')
        ->call('printBarcodes')
        ->assertDispatched('error', ['message' => 'Enter the Mfg Date for every row (1 missing).'])
        ->assertNotDispatched('label-print')
        ->set("cartItems.{$key}.mfg_date", '2026-11-02')
        ->set("cartItems.{$key}.exp_date", 'not a date')
        ->assertSet("cartItems.{$key}.exp_date", null)
        ->set("cartItems.{$key}.exp_date", '2026-11-01')
        ->call('printBarcodes')
        ->assertDispatched('error', ['message' => 'The Exp Date is before the Mfg Date on 1 row(s).'])
        ->assertNotDispatched('label-print')
        ->set("cartItems.{$key}.exp_date", '2026-11-05')
        ->call('printBarcodes')
        ->assertDispatched('label-print');

    expect(session('print_cart_items')[$key])->toMatchArray(['mfg_date' => '2026-11-02', 'exp_date' => '2026-11-05']);
});

it('fills the mfg and exp date of every row at once', function (): void {
    BarcodeTemplateConfiguration::saveConfiguration([
        'default_template' => 'shop',
        'templates' => [
            'shop' => ['name' => 'Shop', 'type' => 'jewellery_tag', 'settings' => [
                'type' => 'jewellery_tag',
                'fields' => ['price' => ['visible' => false], 'qty' => ['visible' => false], 'exp_date' => ['visible' => true]],
            ]],
        ],
    ]);

    $component = Livewire::test(CartPage::class)
        ->set('cartItems', [])
        ->set('separateRows', true)
        ->call('addToCart', $this->inventoryId)
        ->call('addToCart', $this->inventoryId)
        ->assertSee('Fill all rows')
        ->assertDontSeeHtml('<th class="bcx-cart__num">Mfg Date</th>')
        ->set('fillExpDate', '2026-12-31')
        ->call('fillAllRows')
        ->assertSet('fillExpDate', '');

    expect(collect($component->get('cartItems'))->pluck('exp_date')->all())->toBe(['2026-12-31', '2026-12-31']);
});

it('prints the row dates on a standard sticker in the template format', function (): void {
    $settings = BarcodeTemplateConfiguration::normalizeSettings([
        'mfg_date' => ['visible' => true],
        'exp_date' => ['visible' => true, 'prefix' => 'Best before', 'format' => 'd M Y'],
    ], 'standard');

    $render = fn (array $item): string => view('inventory.barcode-cart-print', [
        'settings' => $settings,
        'company_name' => 'Shop',
        'company_logo' => '',
        'cartItems' => ['a' => ['item_type' => 'inventory', 'inventory_id' => $this->inventoryId, 'quantity' => 1, 'price' => 11] + $item],
    ])->render();

    expect($render(['mfg_date' => '2026-11-02', 'exp_date' => '2026-11-05']))
        ->toContain('<span>Mfg Date: 02 - 11 - 2026</span>')
        ->toContain('<span>Best before 05 Nov 2026</span>')
        ->and($render([]))->not->toContain('Mfg Date:')->not->toContain('Best before');
});

it('prints the row dates on a jewellery tag and samples them in the designer preview', function (): void {
    $settings = BarcodeTemplateConfiguration::normalizeSettings(['fields' => ['mfg_date' => ['visible' => true], 'exp_date' => ['visible' => true]]], 'jewellery_tag');

    $html = view('inventory.barcode-cart-print', [
        'settings' => $settings,
        'company_name' => 'Shop',
        'company_logo' => '',
        'cartItems' => ['a' => ['item_type' => 'inventory', 'inventory_id' => $this->inventoryId, 'quantity' => 1, 'price' => 11, 'mfg_date' => '2026-11-02', 'exp_date' => '2026-11-05']],
    ])->render();

    expect($html)->toContain('Mfg 02-11-2026')->toContain('Exp 05-11-2026');

    ($this->useTemplate)('standard');
    $configuration = BarcodeTemplateConfiguration::getConfiguration();
    $configuration['templates']['shop']['settings']['mfg_date']['visible'] = true;
    BarcodeTemplateConfiguration::saveConfiguration($configuration);

    $preview = app(BarcodeController::class)
        ->preview(Request::create('/', 'GET', ['template' => 'shop']), $this->inventoryId)
        ->render();

    expect($preview)->toContain('<span>Mfg Date: '.now()->format('d - m - Y').'</span>');
});

it('gives each row a Qty and its own barcode when the template prints Qty', function (): void {
    BarcodeTemplateConfiguration::saveConfiguration([
        'default_template' => 'shop',
        'templates' => ['shop' => ['name' => 'Shop', 'type' => 'standard', 'settings' => ['type' => 'standard', 'qty' => ['visible' => true]]]],
    ]);
    $key = "inventory_{$this->inventoryId}";

    $component = Livewire::test(CartPage::class)
        ->set('cartItems', [])
        ->call('addToCart', $this->inventoryId)
        ->assertSet("cartItems.{$key}.weight", 1.0)
        ->set("cartItems.{$key}.unit_price", '12')
        ->set("cartItems.{$key}.tax", '0')
        ->set("cartItems.{$key}.weight", '5')
        ->assertSet("cartItems.{$key}.price", 60.0);

    $barcode = $component->get('cartItems')[$key]['weighed_barcode'];
    expect($barcode)->toMatch('/^29\d+$/');

    $component->set("cartItems.{$key}.weight", '2');
    expect($component->get('cartItems')[$key]['weighed_barcode'])->not->toBe($barcode);
});
