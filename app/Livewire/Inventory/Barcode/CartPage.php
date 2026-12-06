<?php

namespace App\Livewire\Inventory\Barcode;

use App\Actions\Product\WeighedBarcode\ResolveAction;
use App\Models\Configuration;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Unit;
use App\Models\WeighedBarcode;
use App\Support\BarcodeLabel;
use App\Support\BarcodeTemplateConfiguration;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Component;

class CartPage extends Component
{
    public $selectedProductId = '';

    public $barcodeInput = '';

    public $quantity = 1;

    public $cartItems = [];

    public $searchQuery = '';

    public $products = [];

    public $showProductList = false;

    public $selectedUnitId = '';

    /**
     * The label template the batch prints with. Its `cart` switches decide
     * whether rows carry their own price, grams instead of a count, and a new
     * row per scan.
     */
    public string $templateKey = '';

    public string $selectedRowKey = '';

    /**
     * Console switch: scanning an item already in the cart adds a new row for
     * it instead of raising that row's label count. Saved per tenant.
     */
    public bool $separateRows = false;

    /**
     * Console switch: on (Auto), a new row starts with the product MRP and, in
     * weight mode, 1 g; off (Custom), both start blank and every row must be
     * filled in before printing. Saved per tenant.
     */
    public bool $autoFill = true;

    /**
     * Console switch: on, the scanner and search boxes list only inventory
     * rows with stock above zero; off, out-of-stock rows are listed too.
     * Saved per tenant.
     */
    public bool $inStockOnly = true;

    /**
     * Set while a scanned weighed label is loading, so the row isn't given a
     * barcode for its starting values before the label's own are applied.
     */
    private bool $holdWeighedSync = false;

    public $fillPrice = '';

    public $fillWeight = '';

    public $fillUnitPrice = '';

    public $fillTax = '';

    public $fillMfgDate = '';

    public $fillExpDate = '';

    protected $listeners = [
        'productSelected' => 'addToCart',
        // 'barcodeScanned' => 'handleBarcodeScan'
    ];

    public function mount()
    {
        // Initialize cart from session if exists
        $this->cartItems = array_map(fn (array $item): array => $item + [
            'price' => $this->mrpPrice($item),
            'weight' => null,
            'unit_price' => $this->mrpPrice($item),
            'tax' => 0,
            'mfg_date' => null,
            'exp_date' => null,
        ], array_filter(session('cart_items', []), $this->isCartRow(...)));
        $this->cartItems = $this->withCategoryNames($this->cartItems);
        $this->cartItems = $this->sortCartItemsByProductId($this->cartItems);

        $templates = $this->templates();
        $savedTemplateKey = (string) session('barcode_cart_template', '');
        $this->templateKey = isset($templates[$savedTemplateKey])
            ? $savedTemplateKey
            : BarcodeTemplateConfiguration::getConfiguration()['default_template'];

        $this->separateRows = Configuration::where('key', 'barcode_cart_separate_rows')->value('value') === '1';
        $this->autoFill = Configuration::where('key', 'barcode_cart_auto_fill')->value('value') !== '0';
        $this->inStockOnly = Configuration::where('key', 'barcode_cart_in_stock_only')->value('value') !== '0';

        // Set default quantity
        $this->quantity = 1;

        $this->syncWeighedBarcodes();
        session(['cart_items' => $this->cartItems]);
    }

    /**
     * @return array<string, array{name: string, type: string}>
     */
    #[Computed]
    public function templates(): array
    {
        return collect(BarcodeTemplateConfiguration::getConfiguration()['templates'])
            ->map(fn (array $template): array => ['name' => $template['name'], 'type' => $template['type']])
            ->all();
    }

    /**
     * `separate_rows` from the console switch, `weight_mode` from the sale
     * setting "Quantity Label In Print": with Weight, every row takes its grams.
     *
     * `category_name` from "Item Label In Print": rows are titled with the
     * name their label prints.
     *
     * `price_column` shows the Unit Price, Tax and MRP inputs only when the
     * chosen template prints a price. `weight_column` follows weight mode
     * alone: the grams work out the MRP, so the column stays even when the
     * template's Weight line is switched off and only printing drops it.
     *
     * `mfg_date_column` / `exp_date_column` show the date inputs only when the
     * chosen template prints that date. Dates are typed per row at print time
     * and never saved on the product.
     *
     * @return array{separate_rows: bool, auto_fill: bool, weight_mode: bool, category_name: bool, price_column: bool, weight_column: bool, mfg_date_column: bool, exp_date_column: bool}
     */
    #[Computed]
    public function cartSettings(): array
    {
        $settings = BarcodeTemplateConfiguration::resolveSettings($this->templateKey)['settings'];
        $weightMode = BarcodeLabel::usesWeight();
        $dates = BarcodeLabel::printsDates($settings);

        return [
            'separate_rows' => $this->separateRows,
            'auto_fill' => $this->autoFill,
            'weight_mode' => $weightMode,
            'category_name' => BarcodeLabel::usesCategoryName(),
            'price_column' => BarcodeLabel::printsPrice($settings),
            'weight_column' => $weightMode || (bool) ($settings['qty']['visible'] ?? $settings['fields']['qty']['visible'] ?? false),
            'mfg_date_column' => $dates['mfg_date'],
            'exp_date_column' => $dates['exp_date'],
        ];
    }

    public function updatedSeparateRows(): void
    {
        unset($this->cartSettings);
        Configuration::updateOrCreate(['key' => 'barcode_cart_separate_rows'], ['value' => $this->separateRows ? '1' : '0']);
    }

    public function updatedInStockOnly(): void
    {
        Configuration::updateOrCreate(['key' => 'barcode_cart_in_stock_only'], ['value' => $this->inStockOnly ? '1' : '0']);

        $term = trim($this->searchQuery) ?: trim($this->barcodeInput);
        if (strlen($term) >= 2) {
            $this->loadProducts($term, trim($this->searchQuery) === '');
        }
    }

    /**
     * The switch applies to rows already in the cart too: Auto fills their
     * blank MRP and grams, Custom blanks the values Auto put there and keeps
     * anything typed by hand.
     */
    public function updatedAutoFill(): void
    {
        unset($this->cartSettings);
        Configuration::updateOrCreate(['key' => 'barcode_cart_auto_fill'], ['value' => $this->autoFill ? '1' : '0']);

        $autoWeight = $this->cartSettings()['weight_mode'] ? 1.0 : null;

        foreach ($this->cartItems as $rowKey => $item) {
            if ($this->autoFill) {
                $this->cartItems[$rowKey]['weight'] = ($item['weight'] ?? null) ?: $autoWeight;
                $this->cartItems[$rowKey]['price'] = is_numeric($item['price'] ?? null) ? $item['price'] : $this->autoPrice($this->cartItems[$rowKey]);

                continue;
            }

            $autoPrice = $this->autoPrice($item);

            if (is_numeric($item['price'] ?? null) && (float) $item['price'] === $autoPrice) {
                $this->cartItems[$rowKey]['price'] = null;
            }
            if ($autoWeight !== null && (float) ($item['weight'] ?? 0) === $autoWeight) {
                $this->cartItems[$rowKey]['weight'] = null;
            }
        }

        $this->persistCart();
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function mrpPrice(array $item): float
    {
        return round((float) ($item['mrp'] ?? 0) * (float) ($item['conversion_factor'] ?? 1), 2);
    }

    /**
     * The MRP Auto fill puts on a row: worked out from its unit price, else the product MRP.
     *
     * @param  array<string, mixed>  $item
     */
    private function autoPrice(array $item): float
    {
        return $this->calculatedPrice($item) ?? $this->mrpPrice($item);
    }

    /**
     * With a unit price, the MRP is worked out: unit price × weight (grams in
     * weight mode, else 1) plus tax. Without one, or before the row has its
     * grams, the MRP stays as typed.
     *
     * @param  array<string, mixed>  $item
     */
    private function calculatedPrice(array $item): ?float
    {
        if (! is_numeric($item['unit_price'] ?? null)) {
            return null;
        }

        $weight = $this->cartSettings()['weight_column'] ? (float) ($item['weight'] ?? 0) : 1.0;
        if ($weight <= 0) {
            return null;
        }

        return round((float) $item['unit_price'] * $weight * (1 + (float) ($item['tax'] ?? 0) / 100), 2);
    }

    private function recalculatePrice(string $rowKey): void
    {
        $price = $this->calculatedPrice($this->cartItems[$rowKey]);
        if ($price !== null) {
            $this->cartItems[$rowKey]['price'] = $price;
        }
    }

    public function updatedTemplateKey(): void
    {
        if (! isset($this->templates()[$this->templateKey])) {
            $this->templateKey = BarcodeTemplateConfiguration::getConfiguration()['default_template'];
        }

        unset($this->cartSettings);
        session(['barcode_cart_template' => $this->templateKey]);
        $this->syncWeighedBarcodes();
        session(['cart_items' => $this->cartItems]);
    }

    /**
     * Rows saved before the cart carried a category get theirs filled in, in one query.
     *
     * @param  array<string, array<string, mixed>>  $cartItems
     * @return array<string, array<string, mixed>>
     */
    private function withCategoryNames(array $cartItems): array
    {
        $productIds = collect($cartItems)->reject(fn (array $item): bool => array_key_exists('category_name', $item))->pluck('product_id')->unique();
        if ($productIds->isEmpty()) {
            return $cartItems;
        }

        $categoryNames = Product::with('mainCategory:id,name')->whereIn('id', $productIds)->get(['id', 'main_category_id'])
            ->mapWithKeys(fn (Product $product): array => [$product->id => $product->mainCategory?->name]);

        return array_map(fn (array $item): array => $item + ['category_name' => $categoryNames[$item['product_id']] ?? null], $cartItems);
    }

    private function sortCartItemsByProductId($cartItems)
    {
        if (empty($cartItems)) {
            return $cartItems;
        }

        uasort($cartItems, function ($a, $b) {
            return $a['product_id'] <=> $b['product_id'];
        });

        return $cartItems;
    }

    public function updatedBarcodeInput()
    {
        if (strlen(trim($this->barcodeInput)) >= 2) {
            $this->loadProducts(trim($this->barcodeInput), true);
        } else {
            $this->products = [];
        }
    }

    public function updatedSearchQuery()
    {
        if (strlen(trim($this->searchQuery)) >= 2) {
            $this->loadProducts(trim($this->searchQuery));
        } else {
            $this->products = [];
        }
    }

    // The scanner box matches barcodes only; the search box also matches product name and code
    public function loadProducts(string $term, bool $barcodeOnly = false)
    {
        $like = '%'.$term.'%';
        $products = collect();
        // Load Inventory items
        $inventories = Inventory::with('product')
            ->where(function ($query) use ($like, $barcodeOnly): void {
                $query->where('inventories.barcode', 'LIKE', $like);
                if (! $barcodeOnly) {
                    $query->orWhereHas('product', function ($q) use ($like): void {
                        $q->where('name', 'LIKE', $like)
                            ->orWhere('barcode', 'LIKE', $like)
                            ->orWhere('code', 'LIKE', $like);
                    });
                }
            })
            ->where('inventories.branch_id', session('branch_id'))
            ->when($this->inStockOnly, fn ($query) => $query->where('quantity', '>', 0))
            ->limit(10)
            ->get()
            ->map(function ($inventory) {
                return [
                    'id' => $inventory->id,
                    'product_id' => $inventory->product_id,
                    'name' => $inventory->product->name,
                    'barcode' => $inventory->barcode,
                    'mrp' => $inventory->product->mrp,
                    'size' => $inventory->product->size,
                    'quantity' => $inventory->quantity,
                    'image' => $inventory->product->thumbnail,
                    'type' => $inventory->product->type,
                    'item_type' => 'inventory',
                ];
            });

        $products = $products->merge($inventories);

        // Load ProductUnit items
        $productUnitsQuery = ProductUnit::with('product', 'subUnit')
            ->where(function ($query) use ($like, $barcodeOnly): void {
                $query->where('product_units.barcode', 'LIKE', $like);
                if (! $barcodeOnly) {
                    $query->orWhereHas('product', function ($q) use ($like): void {
                        $q->where('name', 'LIKE', $like)
                            ->orWhere('code', 'LIKE', $like);
                    });
                }
            });

        // Apply unit filter if selected
        if (! empty($this->selectedUnitId)) {
            $productUnitsQuery->where('sub_unit_id', $this->selectedUnitId);
        }

        $productUnits = $productUnitsQuery->limit(10)->get()
            ->map(function ($productUnit) {
                return [
                    'id' => $productUnit->id,
                    'product_id' => $productUnit->product_id,
                    'name' => $productUnit->product->name.' ('.($productUnit->subUnit->name ?? 'N/A').')',
                    'barcode' => $productUnit->barcode,
                    'mrp' => $productUnit->product->mrp,
                    'size' => $productUnit->product->size,
                    'quantity' => 0, // ProductUnit doesn't have quantity
                    'image' => $productUnit->product->thumbnail,
                    'type' => $productUnit->product->type,
                    'item_type' => 'product_unit',
                    'conversion_factor' => $productUnit->conversion_factor,
                    'sub_unit_name' => $productUnit->subUnit->name ?? 'N/A',
                ];
            });

        $products = $products->merge($productUnits);

        $this->products = $products->take(20)->toArray();
    }

    public function selectProduct($productId, $itemType = 'inventory')
    {
        $this->selectedProductId = $productId;
        $this->addToCart($productId, false, $itemType);
        $this->searchQuery = '';
        $this->products = [];
    }

    public function addAllInventory()
    {
        $addedCount = 0;

        // Add all Inventory items
        $inventories = Inventory::with('product')->get();
        foreach ($inventories as $inventory) {
            $this->addToCart($inventory->id, true, 'inventory'); // Suppress individual messages
            $addedCount++;
        }

        // Update session after all additions
        $this->cartItems = $this->sortCartItemsByProductId($this->cartItems);
        session(['cart_items' => $this->cartItems]);

        if ($addedCount > 0) {
            $message = "Successfully added {$addedCount} inventory item(s) to cart.";
            $this->dispatch('success', ['message' => $message]);
        } else {
            $this->dispatch('error', ['message' => 'No inventory items could be added to cart.']);
        }

        $this->searchQuery = '';
        $this->products = [];
    }

    public function addAllProductUnits()
    {
        $addedCount = 0;

        // Build query for ProductUnit items
        $productUnitsQuery = ProductUnit::with('product', 'subUnit');

        // Filter by selected unit if provided
        if (! empty($this->selectedUnitId)) {
            $productUnitsQuery->where('sub_unit_id', $this->selectedUnitId);
        }

        $productUnits = $productUnitsQuery->get();

        foreach ($productUnits as $productUnit) {
            $this->addToCart($productUnit->id, true, 'product_unit'); // Suppress individual messages
            $addedCount++;
        }

        // Update session after all additions
        $this->cartItems = $this->sortCartItemsByProductId($this->cartItems);
        session(['cart_items' => $this->cartItems]);

        if ($addedCount > 0) {
            $unitFilter = ! empty($this->selectedUnitId) ? ' (filtered by unit)' : '';
            $message = "Successfully added {$addedCount} product unit(s) to cart{$unitFilter}.";
            $this->dispatch('success', ['message' => $message]);
        } else {
            $unitFilter = ! empty($this->selectedUnitId) ? ' for the selected unit' : '';
            $this->dispatch('error', ['message' => "No product units could be added to cart{$unitFilter}."]);
        }

        $this->searchQuery = '';
        $this->products = [];
    }

    public function getUnitsProperty()
    {
        return Unit::orderBy('name')->get();
    }

    public function handleBarcodeScan()
    {
        $barcode = $this->barcodeInput;
        if (empty($barcode)) {
            return;
        }

        $weighed = WeighedBarcode::findByBarcode($barcode);
        if ($weighed) {
            $this->addWeighedToCart($weighed);
            $this->barcodeInput = '';

            return;
        }

        // First try to find in Inventory
        $inventory = Inventory::with('product')->where('barcode', $barcode)->where('branch_id', session('branch_id'))->first();
        if ($inventory) {
            $this->addToCart($inventory->id, false, 'inventory');
            $this->barcodeInput = '';
            $this->dispatch('success', ['message' => 'Product added to cart via barcode scan.']);

            return;
        }

        // Then try to find in ProductUnit
        $productUnit = ProductUnit::with('product', 'subUnit')->where('barcode', $barcode)->first();
        if ($productUnit) {
            $this->addToCart($productUnit->id, false, 'product_unit');
            $this->barcodeInput = '';
            $this->dispatch('success', ['message' => 'Product unit added to cart via barcode scan.']);

            return;
        }

        $this->dispatch('error', ['message' => 'Barcode not found.']);
    }

    public function addToCart($itemId, $suppressMessage = false, $itemType = 'inventory')
    {
        if ($itemType === 'product_unit') {
            $productUnit = ProductUnit::with('product.mainCategory', 'subUnit')->find($itemId);

            if (! $productUnit) {
                if (! $suppressMessage) {
                    $this->dispatch('error', ['message' => 'Product unit not found.']);
                }

                return;
            }

            $added = $this->putRow('product_unit_'.$productUnit->id, [
                'item_type' => 'product_unit',
                'product_unit_id' => $productUnit->id,
                'product_id' => $productUnit->product_id,
                'name' => $productUnit->product->name.' ('.($productUnit->subUnit->name ?? 'N/A').')',
                'category_name' => $productUnit->product->mainCategory?->name,
                'barcode' => $productUnit->barcode,
                'size' => $productUnit->product->size,
                'mrp' => $productUnit->product->mrp,
                'unit_price' => round((float) $productUnit->product->mrp * (float) $productUnit->conversion_factor, 2),
                'tax' => (float) $productUnit->product->tax,
                'price' => round((float) $productUnit->product->mrp * (float) $productUnit->conversion_factor, 2),
                'image' => $productUnit->product->thumbnail,
                'type' => $productUnit->product->type,
                'conversion_factor' => $productUnit->conversion_factor,
                'sub_unit_name' => $productUnit->subUnit->name ?? 'N/A',
            ], $suppressMessage);

            $this->afterAdd($added, $suppressMessage, 'Product unit added to cart successfully.');

            return;
        }

        $inventory = Inventory::with('product.mainCategory')->find($itemId);

        if (! $inventory) {
            if (! $suppressMessage) {
                $this->dispatch('error', ['message' => 'Product not available or out of stock.']);
            }

            return;
        }

        $added = $this->putRow('inventory_'.$inventory->id, [
            'item_type' => 'inventory',
            'inventory_id' => $inventory->id,
            'product_id' => $inventory->product_id,
            'name' => $inventory->product->name,
            'category_name' => $inventory->product->mainCategory?->name,
            'barcode' => $inventory->barcode,
            'size' => $inventory->product->size,
            'mrp' => $inventory->product->mrp,
            'unit_price' => round((float) $inventory->product->mrp, 2),
            'tax' => (float) $inventory->product->tax,
            'price' => round((float) $inventory->product->mrp, 2),
            'image' => $inventory->product->thumbnail,
            'type' => $inventory->product->type,
            'available_quantity' => $inventory->quantity,
        ], $suppressMessage);

        $this->afterAdd($added, $suppressMessage, 'Product added to cart successfully.');
    }

    /**
     * A scanned weighed label comes back as its own row with the weight, unit
     * price, tax and MRP it was printed with, ready to print again.
     */
    private function addWeighedToCart(WeighedBarcode $weighed): void
    {
        $quantity = $this->quantity;
        $separateRows = $this->separateRows;
        $this->separateRows = true;
        $this->holdWeighedSync = true;
        unset($this->cartSettings);

        if ($weighed->product_unit_id) {
            $this->addToCart($weighed->product_unit_id, true, 'product_unit');
        } else {
            $inventoryId = Inventory::query()
                ->where('product_id', $weighed->product_id)
                ->where('branch_id', session('branch_id'))
                ->whereNull('employee_id')
                ->value('id') ?? $weighed->inventory_id;
            $this->addToCart($inventoryId, true, 'inventory');
        }

        $this->separateRows = $separateRows;
        $this->quantity = $quantity;
        $this->holdWeighedSync = false;
        unset($this->cartSettings);

        if (! isset($this->cartItems[$this->selectedRowKey]) || (int) $this->cartItems[$this->selectedRowKey]['product_id'] !== $weighed->product_id) {
            $this->dispatch('error', ['message' => 'This product is not stocked at the current branch.']);

            return;
        }

        $this->cartItems[$this->selectedRowKey] = array_merge($this->cartItems[$this->selectedRowKey], [
            'weight' => $weighed->weight,
            'unit_price' => round($weighed->unit_price, 2),
            'tax' => $weighed->tax,
            'price' => $weighed->total_price,
            'weighed_barcode' => $weighed->barcode,
            'weighed_for' => self::weighedCombination($weighed->product_id, $weighed->weight, $weighed->total_price),
        ]);
        $this->persistCart();
        $this->dispatch('success', ['message' => 'Weighed label added to cart.']);
    }

    /**
     * The weighed barcode a row carries, while its weight and MRP still match
     * it; an edit since leaves it stale until the row is synced again.
     *
     * @param  array<string, mixed>  $item
     */
    public function weighedBarcodeFor(array $item): ?string
    {
        $totalPrice = $this->weighedTotal($item);
        if (empty($item['weighed_barcode']) || $totalPrice === null || ! is_numeric($item['weight'] ?? null)) {
            return null;
        }

        return ($item['weighed_for'] ?? null) === self::weighedCombination((int) $item['product_id'], (float) $item['weight'], $totalPrice)
            ? (string) $item['weighed_barcode']
            : null;
    }

    /**
     * The total a row's weighed barcode stands for: its MRP, or, when the
     * template prints no price, the MRP Auto fill would give it.
     *
     * @param  array<string, mixed>  $item
     */
    private function weighedTotal(array $item): ?float
    {
        if (is_numeric($item['price'] ?? null)) {
            return round((float) $item['price'], 2);
        }

        return $this->cartSettings()['price_column'] ? null : $this->autoPrice($item);
    }

    /**
     * Weight mode: as a row's weight, unit price, tax or MRP changes, it takes
     * the barcode for its new product + weight + MRP straight away (minted the
     * first time, reused after). Rows still matching their barcode cost no query.
     */
    private function syncWeighedBarcodes(): void
    {
        if ($this->holdWeighedSync || ! $this->cartSettings()['weight_column']) {
            return;
        }

        foreach ($this->cartItems as $rowKey => $item) {
            if (! $this->isCartRow($item) || $this->weighedBarcodeFor($item) !== null) {
                continue;
            }

            $response = $this->resolveWeighedBarcode($item, false);
            if ($response['success']) {
                $this->cartItems[$rowKey]['weighed_barcode'] = $response['data']->barcode;
                $this->cartItems[$rowKey]['weighed_for'] = self::weighedCombination((int) $item['product_id'], $response['data']->weight, $response['data']->total_price);
            } else {
                unset($this->cartItems[$rowKey]['weighed_barcode'], $this->cartItems[$rowKey]['weighed_for']);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{success: bool, message: string, data?: WeighedBarcode}
     */
    private function resolveWeighedBarcode(array $item, bool $printed): array
    {
        $totalPrice = $this->weighedTotal($item);
        if ($totalPrice === null || ! is_numeric($item['weight'] ?? null) || (float) $item['weight'] <= 0) {
            return ['success' => false, 'message' => 'Enter the weight and MRP for the weighed barcode.'];
        }

        return (new ResolveAction())->execute([
            'product_id' => (int) $item['product_id'],
            'inventory_id' => $item['inventory_id'] ?? null,
            'product_unit_id' => $item['product_unit_id'] ?? null,
            'weight' => (float) $item['weight'],
            'unit_price' => is_numeric($item['unit_price'] ?? null) ? (float) $item['unit_price'] : null,
            'tax' => (float) ($item['tax'] ?? 0),
            'total_price' => $totalPrice,
            'printed' => $printed,
        ], Auth::id());
    }

    private static function weighedCombination(int $productId, float $weight, float $totalPrice): string
    {
        return $productId.'|'.number_format($weight, 3, '.', '').'|'.number_format($totalPrice, 2, '.', '');
    }

    /**
     * Weight mode: every row gets the barcode for its product + grams + MRP,
     * the same one each time that combination is printed.
     *
     * @param  array<string, array<string, mixed>>  $printItems
     * @return array<string, array<string, mixed>>|null
     */
    private function withWeighedBarcodes(array $printItems): ?array
    {
        foreach ($printItems as $rowKey => $item) {
            $response = $this->resolveWeighedBarcode($item, true);

            if (! $response['success']) {
                $this->selectedRowKey = (string) $rowKey;
                $this->dispatch('error', ['message' => $response['message']]);

                return null;
            }

            $weighed = $response['data'];
            $printItems[$rowKey]['weighed_barcode'] = $weighed->barcode;
            $printItems[$rowKey]['weighed_for'] = self::weighedCombination((int) $item['product_id'], $weighed->weight, $weighed->total_price);
            $this->cartItems[$rowKey]['weighed_barcode'] = $printItems[$rowKey]['weighed_barcode'];
            $this->cartItems[$rowKey]['weighed_for'] = $printItems[$rowKey]['weighed_for'];
        }

        session(['cart_items' => $this->cartItems]);

        return $printItems;
    }

    /**
     * Put one item into the cart. With separate rows on, an item already in the
     * cart gets a new row of its own; otherwise its row's label count goes up.
     *
     * @param  array<string, mixed>  $row
     */
    private function putRow(string $itemKey, array $row, bool $suppressMessage): bool
    {
        $cart = $this->cartSettings();
        $existingKey = collect($this->cartItems)->search(fn (array $item, string $key): bool => $this->itemKey($key) === $itemKey);

        if ($existingKey !== false && ! $cart['separate_rows']) {
            $this->cartItems[$existingKey]['quantity'] += $this->quantity;
            $this->selectedRowKey = $existingKey;

            return true;
        }

        $rowKey = $existingKey === false ? $itemKey : $itemKey.'__'.Str::lower(Str::random(6));
        $this->cartItems[$rowKey] = array_merge($row, [
            'price' => null,
            'quantity' => $this->quantity,
            'weight' => $this->startingWeight(),
        ]);
        if ($cart['auto_fill']) {
            $this->cartItems[$rowKey]['price'] = $this->autoPrice($this->cartItems[$rowKey]);
        }
        $this->selectedRowKey = $rowKey;

        return true;
    }

    /**
     * The grams a new row starts with: 1 when auto filling in weight mode.
     */
    private function startingWeight(): ?float
    {
        $cart = $this->cartSettings();

        return $cart['auto_fill'] && $cart['weight_column'] ? 1.0 : null;
    }

    /**
     * The item a row belongs to: `inventory_12` for both `inventory_12` and its
     * extra rows `inventory_12__ab3kq9`.
     */
    private function itemKey(string $rowKey): string
    {
        return Str::before($rowKey, '__');
    }

    private function afterAdd(bool $added, bool $suppressMessage, string $message): void
    {
        $this->persistCart();

        if ($added && ! $suppressMessage) {
            $this->dispatch('success', ['message' => $message]);
        }

        $this->quantity = 1;
        $this->selectedProductId = '';

        if (! $suppressMessage) {
            $this->products = [];
        }
    }

    /**
     * A late wire:model write to a removed row recreates it holding only that
     * field; such a stub is not a cart row.
     */
    private function isCartRow(mixed $item): bool
    {
        return is_array($item) && isset($item['product_id']);
    }

    private function persistCart(): void
    {
        $this->syncWeighedBarcodes();
        $this->cartItems = $this->sortCartItemsByProductId($this->cartItems);
        session(['cart_items' => $this->cartItems]);
    }

    /**
     * Rows are edited in place (price, grams, count); keep each edit sane and saved.
     */
    public function updatedCartItems($value, $key): void
    {
        [$rowKey, $field] = array_pad(explode('.', (string) $key, 2), 2, null);

        if (! isset($this->cartItems[$rowKey])) {
            return;
        }

        if (! $this->isCartRow($this->cartItems[$rowKey])) {
            unset($this->cartItems[$rowKey]);
            $this->persistCart();

            return;
        }

        $row = &$this->cartItems[$rowKey];

        match ($field) {
            'price' => $row['price'] = match (true) {
                is_numeric($value) && $value >= 0 => round((float) $value, 2),
                $this->autoFill => $this->autoPrice($row),
                default => null,
            },
            'weight' => $row['weight'] = is_numeric($value) && $value > 0 ? round((float) $value, 3) : null,
            'unit_price' => $row['unit_price'] = is_numeric($value) && $value >= 0 ? round((float) $value, 2) : null,
            'tax' => $row['tax'] = is_numeric($value) && $value >= 0 ? round((float) $value, 2) : 0,
            'quantity' => $row['quantity'] = max(1, (int) $value),
            'mfg_date', 'exp_date' => $row[$field] = BarcodeLabel::rowDate($value),
            default => null,
        };

        unset($row);

        if (in_array($field, ['weight', 'unit_price', 'tax'], true)) {
            $this->recalculatePrice($rowKey);
        }
        $this->syncWeighedBarcodes();
        session(['cart_items' => $this->cartItems]);
    }

    public function selectRow(string $rowKey): void
    {
        if (isset($this->cartItems[$rowKey])) {
            $this->selectedRowKey = $rowKey;
        }
    }

    /**
     * Another row for the same item, e.g. the next piece of the same design.
     */
    public function duplicateRow(string $rowKey): void
    {
        if (! isset($this->cartItems[$rowKey])) {
            return;
        }

        $newKey = $this->itemKey($rowKey).'__'.Str::lower(Str::random(6));
        $this->cartItems[$newKey] = array_merge($this->cartItems[$rowKey], ['weight' => $this->startingWeight()]);
        $this->recalculatePrice($newKey);
        $this->selectedRowKey = $newKey;
        $this->persistCart();
    }

    /**
     * Custom fill: one MRP, weight, unit price, tax and/or date typed once,
     * applied to every row. A typed MRP wins; otherwise rows get their MRP
     * worked out again.
     */
    public function fillAllRows(): void
    {
        $price = is_numeric($this->fillPrice) && $this->fillPrice >= 0 ? round((float) $this->fillPrice, 2) : null;
        $weight = is_numeric($this->fillWeight) && $this->fillWeight > 0 && $this->cartSettings()['weight_column'] ? round((float) $this->fillWeight, 3) : null;
        $unitPrice = is_numeric($this->fillUnitPrice) && $this->fillUnitPrice >= 0 ? round((float) $this->fillUnitPrice, 2) : null;
        $tax = is_numeric($this->fillTax) && $this->fillTax >= 0 ? round((float) $this->fillTax, 2) : null;
        $dates = array_filter([
            'mfg_date' => BarcodeLabel::rowDate($this->fillMfgDate),
            'exp_date' => BarcodeLabel::rowDate($this->fillExpDate),
        ]);

        if ($price === null && $weight === null && $unitPrice === null && $tax === null && $dates === []) {
            $this->dispatch('error', ['message' => 'Enter an MRP, weight, unit price, tax or date to fill.']);

            return;
        }

        foreach ($this->cartItems as $rowKey => $item) {
            if ($price !== null) {
                $this->cartItems[$rowKey]['price'] = $price;
            }
            if ($weight !== null) {
                $this->cartItems[$rowKey]['weight'] = $weight;
            }
            if ($unitPrice !== null) {
                $this->cartItems[$rowKey]['unit_price'] = $unitPrice;
            }
            if ($tax !== null) {
                $this->cartItems[$rowKey]['tax'] = $tax;
            }
            if ($price === null && ($weight !== null || $unitPrice !== null || $tax !== null)) {
                $this->recalculatePrice($rowKey);
            }
            foreach ($dates as $field => $date) {
                $this->cartItems[$rowKey][$field] = $date;
            }
        }

        $this->fillPrice = '';
        $this->fillWeight = '';
        $this->fillUnitPrice = '';
        $this->fillTax = '';
        $this->fillMfgDate = '';
        $this->fillExpDate = '';
        $this->persistCart();
        $this->dispatch('success', ['message' => 'Filled '.count($this->cartItems).' row(s).']);
    }

    public function updateQuantity($cartKey, $newQuantity)
    {
        if ($newQuantity <= 0) {
            unset($this->cartItems[$cartKey]);
        } else {
            $this->cartItems[$cartKey]['quantity'] = $newQuantity;
        }

        $this->persistCart();
    }

    public function removeFromCart($cartKey)
    {
        unset($this->cartItems[$cartKey]);
        if ($this->selectedRowKey === $cartKey) {
            $this->selectedRowKey = '';
        }
        $this->persistCart();
        $this->dispatch('success', ['message' => 'Product removed from cart.']);
    }

    public function clearCart()
    {
        $this->cartItems = [];
        $this->selectedRowKey = '';
        session()->forget('cart_items');
        $this->dispatch('success', ['message' => 'Cart cleared successfully.']);
    }

    public function getTotalQuantity()
    {
        return collect($this->cartItems)->sum('quantity');
    }

    public function getTotalWeight(): float
    {
        return (float) collect($this->cartItems)->sum(fn (array $item): float => (float) ($item['weight'] ?? 0));
    }

    public function printBarcodes()
    {
        if (empty($this->cartItems)) {
            $this->dispatch('error', ['message' => 'Cart is empty. Please add products first.']);

            return;
        }

        $cart = $this->cartSettings();
        $printItems = $this->cartItems;

        $missingPrice = collect($printItems)->filter(fn (array $item): bool => $cart['price_column'] && ! is_numeric($item['price'] ?? null));
        if ($missingPrice->isNotEmpty()) {
            $this->selectedRowKey = (string) $missingPrice->keys()->first();
            $this->dispatch('error', ['message' => "Enter the MRP for every row ({$missingPrice->count()} missing)."]);

            return;
        }

        if ($cart['weight_column']) {
            $missing = collect($printItems)->filter(fn (array $item): bool => ! is_numeric($item['weight'] ?? null) || (float) $item['weight'] <= 0);
            if ($missing->isNotEmpty()) {
                $this->selectedRowKey = (string) $missing->keys()->first();
                $this->dispatch('error', ['message' => "Enter the weight for every row ({$missing->count()} missing)."]);

                return;
            }
        }

        foreach (BarcodeLabel::DATE_FIELDS as $field => $label) {
            if (! $cart[$field.'_column']) {
                continue;
            }

            $missing = collect($printItems)->filter(fn (array $item): bool => BarcodeLabel::rowDate($item[$field] ?? null) === null);
            if ($missing->isNotEmpty()) {
                $this->selectedRowKey = (string) $missing->keys()->first();
                $this->dispatch('error', ['message' => "Enter the {$label} for every row ({$missing->count()} missing)."]);

                return;
            }
        }

        $expiresFirst = collect($printItems)->filter(function (array $item): bool {
            $mfgDate = BarcodeLabel::rowDate($item['mfg_date'] ?? null);
            $expDate = BarcodeLabel::rowDate($item['exp_date'] ?? null);

            return $mfgDate !== null && $expDate !== null && $expDate < $mfgDate;
        });
        if ($cart['mfg_date_column'] && $cart['exp_date_column'] && $expiresFirst->isNotEmpty()) {
            $this->selectedRowKey = (string) $expiresFirst->keys()->first();
            $this->dispatch('error', ['message' => "The Exp Date is before the Mfg Date on {$expiresFirst->count()} row(s)."]);

            return;
        }

        if ($cart['weight_column']) {
            $printItems = $this->withWeighedBarcodes($printItems);
            if ($printItems === null) {
                return;
            }
        }

        session(['print_cart_items' => $printItems]);

        // The page sends the PDF to QZ Tray, or opens it when QZ Tray isn't set up
        $this->dispatch('label-print', url: route('inventory::barcode::cart::print', ['template' => $this->templateKey]));
    }

    public function render()
    {
        return view('livewire.inventory.barcode.cart-page');
    }
}
