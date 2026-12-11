<?php

use App\Exports\Templates\ProductImportTemplate;
use App\Imports\ProductImport;
use App\Imports\SaleImport;
use App\Models\Product;
use App\Notifications\ImportErrorsNotification;
use App\Support\TenantCache;
use App\Support\VariantSetup;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Support\PosWorld;

/**
 * Size / colour variants share their family's name, so imports that find a
 * product by name must never silently pick a random sibling.
 */
beforeEach(function (): void {
    Queue::fake();
    Notification::fake();
    Storage::fake('public');
    $this->world = PosWorld::create();
    TenantCache::forget('branches');
    $this->actingAs($this->world->user);
    session(['branch_id' => $this->world->branch->id]);

    $this->shoe = $this->world->product;
    $this->shoe->update(['name' => 'Running Shoe', 'size' => '41', 'color' => 'Black', 'cost' => 85, 'barcode_number' => '62910044101']);
    $this->blue = Product::factory()->variantOf($this->shoe, '42', 'Blue')->create(['barcode_number' => '62910044202']);
});

function importVariantRows(PosWorld $world, array $rows): void
{
    $path = tempnam(sys_get_temp_dir(), 'variant-import-').'.csv';
    $handle = fopen($path, 'w');
    foreach ($rows as $row) {
        fputcsv($handle, $row);
    }
    fclose($handle);

    $mappings = array_combine($rows[0], $rows[0]);
    Excel::import(new ProductImport($world->user->id, count($rows) - 1, $world->branch->id, $mappings, 'product', 'Product', $world->tenant->id, 'update'), $path);
    @unlink($path);
}

it('updates the sibling the row\'s size and colour point at', function (): void {
    importVariantRows($this->world, [
        ['name', 'size', 'color', 'cost', 'mrp'],
        ['Running Shoe', '42', 'blue', '99', '150'],
    ]);

    expect((float) $this->blue->fresh()->cost)->toBe(99.0)
        ->and((float) $this->shoe->fresh()->cost)->toBe(85.0)
        ->and(Product::where('name', 'Running Shoe')->count())->toBe(2);
});

it('updates the sibling the row\'s barcode points at', function (): void {
    importVariantRows($this->world, [
        ['name', 'barcode', 'cost', 'mrp'],
        ['Running Shoe', '62910044202', '77', '150'],
    ]);

    expect((float) $this->blue->fresh()->cost)->toBe(77.0)
        ->and((float) $this->shoe->fresh()->cost)->toBe(85.0);
});

it('leaves the whole family alone when a name alone cannot say which variant', function (): void {
    importVariantRows($this->world, [
        ['name', 'cost', 'mrp'],
        ['Running Shoe', '11', '150'],
    ]);

    expect((float) $this->blue->fresh()->cost)->toBe((float) $this->shoe->cost)
        ->and((float) $this->shoe->fresh()->cost)->toBe(85.0)
        ->and(Product::where('name', 'Running Shoe')->count())->toBe(2);

    Notification::assertSentTo($this->world->user, ImportErrorsNotification::class);
});

it('makes the sale import pick a variant by size and colour, and refuse to guess', function (): void {
    $import = new SaleImport($this->world->user->id, 1, $this->world->branch->id);
    $byName = Closure::bind(fn (string $name, array $row) => $this->getProductIdByName($name, $row), $import, SaleImport::class);

    expect($byName('Running Shoe', ['size' => '42', 'color' => 'BLUE']))->toBe($this->blue->id)
        ->and($byName('Running Shoe', ['barcode' => '62910044101']))->toBe($this->shoe->id)
        ->and(fn () => $byName('Running Shoe', []))->toThrow(Exception::class, 'matches 2 variants');
});

it('builds the sample sheet from the variant setup and imports it back as one family with stock per variant', function (): void {
    VariantSetup::save(['option' => 'Flavour', 'designs' => ['Vanilla', 'Chocolate', 'Lemon'], 'size_option' => 'Size', 'sizes' => ['S', 'M'], 'colours' => false]);

    $template = new ProductImportTemplate();
    $headings = $template->headings();
    $rows = $template->array();
    $flavour = array_search('flavour', $headings, true);
    $size = array_search('size', $headings, true);

    expect($flavour)->not->toBeFalse()
        ->and($headings)->not->toContain('design')
        ->and(array_map(fn (array $row) => [$row[0], $row[$flavour], $row[$size]], $rows))->toBe([
            ['Sample Product', '', ''],
            ['Sample Variant Product', 'Vanilla', 'S'],
            ['Sample Variant Product', 'Vanilla', 'M'],
            ['Sample Variant Product', 'Chocolate', 'S'],
            ['Sample Variant Product', 'Chocolate', 'M'],
        ]);

    Excel::store($template, 'sample.xlsx', 'public');
    $mappings = array_combine($headings, $headings);
    $mappings['design'] = 'flavour';
    $import = new ProductImport($this->world->user->id, count($rows), $this->world->branch->id, $mappings, 'product', 'Product', $this->world->tenant->id, 'skip');
    Excel::import($import, Storage::disk('public')->path('sample.xlsx'));
    $drafts = $import->createOpeningStockDrafts();

    $head = Product::whereNull('parent_id')->where('name', 'Sample Variant Product')->sole();
    $family = Product::where('id', $head->id)->orWhere('parent_id', $head->id)->orderBy('id')->get();

    expect($family->map(fn (Product $product) => $product->variantName())->all())->toBe(['Vanilla / S', 'Vanilla / M', 'Chocolate / S', 'Chocolate / M'])
        ->and($family->pluck('variant_option')->unique()->all())->toBe(['Flavour'])
        ->and(Product::where('name', 'Sample Product')->sole()->parent_id)->toBeNull()
        ->and($drafts[$this->world->branch->id]->items()->whereIn('product_id', $family->pluck('id'))->pluck('quantity', 'product_id')->map(fn ($quantity) => (float) $quantity)->values()->all())
        ->toBe([12.0, 8.0, 15.0, 5.0]);

    $again = new ProductImport($this->world->user->id, count($rows), $this->world->branch->id, $mappings, 'product', 'Product', $this->world->tenant->id, 'update');
    Excel::import($again, Storage::disk('public')->path('sample.xlsx'));

    expect(Product::where('name', 'Sample Variant Product')->count())->toBe(4);
});

it('adds a new size to an existing family and sizes a plain product instead of duplicating it', function (): void {
    $plain = Product::factory()->create(array_merge($this->shoe->only(Product::VARIANT_SHARED_FIELDS), ['name' => 'Linen Shirt', 'size' => null, 'color' => null, 'is_selling' => true, 'barcode_number' => '62910099001']));

    importVariantRows($this->world, [
        ['name', 'size', 'color', 'cost', 'mrp'],
        ['Running Shoe', '43', 'Black', '85', '150'],
        ['Linen Shirt', 'M', '', '30', '60'],
        ['Linen Shirt', 'L', '', '30', '60'],
    ]);

    expect(Product::where('parent_id', $this->shoe->id)->get()->map(fn (Product $p) => $p->variantName())->sort()->values()->all())->toBe(['42 / Blue', '43 / Black'])
        ->and($plain->fresh()->size)->toBe('M')
        ->and(Product::where('parent_id', $plain->id)->pluck('size')->all())->toBe(['L']);
});

it('adds a sample family for a category setup to the template, filed under that category', function (): void {
    VariantSetup::save(['sizes' => ['S', 'M']]);
    $coloring = \App\Models\Category::create(['name' => 'Hair Coloring']);
    VariantSetup::saveForCategory($coloring->id, ['size_option' => 'Hair Length', 'sizes' => ['Short', 'Medium', 'Long', 'Extra Long']]);

    $template = new ProductImportTemplate();
    $headings = $template->headings();
    $length = array_search('hair_length', $headings, true);
    $size = array_search('size', $headings, true);
    $category = array_search('main_category', $headings, true);
    $hairRows = array_values(array_filter($template->array(), fn (array $row) => $row[0] === 'Sample Hair Coloring'));

    expect($length)->not->toBeFalse()
        ->and(array_map(fn (array $row) => [$row[$category], $row[$length], $row[$size]], $hairRows))->toBe([
            ['Hair Coloring', 'Short', ''], ['Hair Coloring', 'Medium', ''], ['Hair Coloring', 'Long', ''], ['Hair Coloring', 'Extra Long', ''],
        ])
        ->and(count(array_filter($template->array(), fn (array $row) => $row[0] === 'Sample Variant Product')))->toBe(2);

    Excel::store($template, 'sample.xlsx', 'public');
    $mappings = array_combine($headings, $headings);
    $mappings['size'] = 'hair_length';
    $import = new ProductImport($this->world->user->id, count($template->array()), $this->world->branch->id, $mappings, 'product', 'Product', $this->world->tenant->id, 'skip');
    Excel::import($import, Storage::disk('public')->path('sample.xlsx'));

    $head = Product::whereNull('parent_id')->where('name', 'Sample Hair Coloring')->sole();
    expect($head->variant_size_option)->toBe('Hair Length')
        ->and($head->main_category_id)->toBe($coloring->id)
        ->and(Product::where('parent_id', $head->id)->orderBy('id')->pluck('size')->all())->toBe(['Medium', 'Long', 'Extra Long']);
});
