<?php

use App\Http\Controllers\SaleController;
use App\Models\Configuration;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\PosWorld;

/**
 * Each badge on the POS category rail is the number of cards that category
 * would show on the grid under the current type and search, so GET /products
 * reports them per category in X-Category-Counts.
 *
 * @see App\Actions\Sale\Pos\GetProductsAction::categoryCounts()
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    $this->actingAs($this->world->user);
    session(['branch_id' => $this->world->branch->id]);

    $this->generalId = $this->world->product->main_category_id;
    $this->drinksId = DB::table('categories')->insertGetId(['tenant_id' => $this->world->tenant->id, 'name' => 'Drinks']);

    $this->addItem = function (string $name, string $type, int $categoryId, ?int $branchId = null): Product {
        $product = $this->world->product->replicate(['barcode']);
        $product->fill(['name' => $name, 'type' => $type, 'main_category_id' => $categoryId, 'code' => 'P'.Str::upper(Str::random(8))])->save();

        DB::table('inventories')->insert([
            'tenant_id' => $this->world->tenant->id,
            'branch_id' => $branchId ?? $this->world->branch->id,
            'product_id' => $product->id,
            'quantity' => 5,
            'batch' => (string) Str::uuid(),
            'cost' => 10,
            'barcode_prefix' => '',
            'barcode_number' => (string) random_int(10000000, 99999999),
            'created_by' => $this->world->user->id,
            'updated_by' => $this->world->user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $product;
    };

    $this->countsFor = fn (string $query): array => json_decode(
        $this->getJson($this->world->url('products'.$query))->assertSuccessful()->headers->get('X-Category-Counts'),
        true,
    );
});

it('counts the cards each category shows on this branch', function (): void {
    ($this->addItem)('Orange Juice', 'product', $this->drinksId);
    ($this->addItem)('Apple Juice', 'product', $this->drinksId);
    ($this->addItem)('Mango Juice', 'product', $this->drinksId, $this->world->addBranch()->id);

    expect(($this->countsFor)(''))->toBe([(string) $this->generalId => 1, (string) $this->drinksId => 2]);
});

it('follows the product type filter', function (): void {
    ($this->addItem)('Gift Wrap', 'service', $this->drinksId);
    ($this->addItem)('Cola', 'product', $this->drinksId);

    expect(($this->countsFor)('?type=service'))->toBe([(string) $this->drinksId => 1])
        ->and(($this->countsFor)('?type=product'))->toBe([(string) $this->generalId => 1, (string) $this->drinksId => 1]);
});

it('follows the search but ignores the selected category', function (): void {
    ($this->addItem)('Orange Juice', 'product', $this->drinksId);
    ($this->addItem)('Cola', 'product', $this->drinksId);

    expect(($this->countsFor)('?search=Juice&category_id='.$this->generalId))->toBe([(string) $this->drinksId => 1]);
});

it('opens the till with every stocked category listed and counted under the default type', function (): void {
    Configuration::updateOrCreate(['key' => 'default_product_type'], ['value' => 'product']);
    ($this->addItem)('Gift Wrap', 'service', $this->drinksId);
    $emptyId = DB::table('categories')->insertGetId(['tenant_id' => $this->world->tenant->id, 'name' => 'Empty']);

    $request = Request::create('/sale/pos', 'GET', server: ['HTTP_X_INERTIA' => 'true']);
    app()->instance('request', $request);
    $categories = app(SaleController::class)->posPage()->toResponse($request)->getData(true)['props']['categories'];

    expect(array_column($categories, 'products_count', 'id'))->toEqual([$this->generalId => 1, $this->drinksId => 0])
        ->and(array_column($categories, 'id'))->not->toContain($emptyId);
});
