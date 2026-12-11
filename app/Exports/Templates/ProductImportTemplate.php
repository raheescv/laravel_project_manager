<?php

namespace App\Exports\Templates;

use App\Models\Category;
use App\Support\ProductColours;
use App\Support\VariantSetup;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

/**
 * The product import's sample sheet: one plain product, then products with
 * variants built from Settings → Variant Setup — one from the setup for all
 * products, and one from the first category with its own setup (filed under
 * that category). Every variant is its own row with the family's name, its own
 * barcode, prices and opening stock.
 */
class ProductImportTemplate implements FromArray, ShouldAutoSize, WithHeadings
{
    /** The most designs, sizes and colours the sample family uses. */
    private const SAMPLE_DESIGNS = 2;

    private const SAMPLE_SIZES = 4;

    private const SAMPLE_COLOURS = 2;

    /** @var array<int, array{name: string, main_category: string, sub_category: string, setup: array{option: string, designs: array<int, string>, size_option: string, sizes: array<int, string>, colours: bool}, columns: array{design: string, size: string}}> */
    private array $families = [];

    /**
     * @param  array<int, string>  $branchNames  one stock column per branch; empty keeps the single `stock` column
     * @param  array<string, mixed>|null  $setup  the setup for all products; null reads the tenant's
     * @param  array<int, array<string, mixed>>|null  $categorySetups  category id => setup; null reads the tenant's
     */
    public function __construct(private array $branchNames = [], ?array $setup = null, ?array $categorySetups = null)
    {
        $global = $setup === null ? VariantSetup::current() : VariantSetup::clean($setup);
        $category = $this->sampleCategory($categorySetups ?? VariantSetup::categories());

        if (! $category || $this->hasValues($global)) {
            $this->addFamily('Sample Variant Product', 'Sample Category', '', $global);
        }
        if ($category) {
            [$model, $categorySetup] = $category;
            $parent = $model->parent_id ? Category::find($model->parent_id) : null;
            $this->addFamily('Sample '.$model->name, $parent->name ?? $model->name, $parent ? $model->name : '', $categorySetup);
        }
    }

    /**
     * The first category whose own setup lists values, with that setup.
     *
     * @param  array<int, array<string, mixed>>  $setups
     * @return array{0: Category, 1: array<string, mixed>}|null
     */
    private function sampleCategory(array $setups): ?array
    {
        foreach ($setups as $categoryId => $setup) {
            $setup = VariantSetup::clean($setup);
            $model = $this->hasValues($setup) ? Category::find($categoryId) : null;
            if ($model) {
                return [$model, $setup];
            }
        }

        return null;
    }

    private function hasValues(array $setup): bool
    {
        return $setup['designs'] !== [] || $setup['sizes'] !== [];
    }

    private function addFamily(string $name, string $mainCategory, string $subCategory, array $setup): void
    {
        $this->families[] = [
            'name' => $name,
            'main_category' => $mainCategory,
            'sub_category' => $subCategory,
            'setup' => $setup,
            'columns' => VariantSetup::columns($setup),
        ];
    }

    public function array(): array
    {
        return array_map(fn (array $row) => array_values($this->expandStock($row, $row['stock'])), $this->rows());
    }

    public function headings(): array
    {
        return array_keys($this->expandStock(array_flip($this->baseHeadings()), null));
    }

    /**
     * Swaps the `stock` key for one `stock_<branch>` key per branch, keeping its position.
     */
    private function expandStock(array $row, ?string $quantity): array
    {
        if (count($this->branchNames) < 2) {
            return $row;
        }

        $expanded = [];
        foreach ($row as $key => $value) {
            if ($key !== 'stock') {
                $expanded[$key] = $value;

                continue;
            }
            foreach ($this->branchNames as $branchName) {
                $expanded['stock_'.Str::snake(Str::lower($branchName))] = $quantity;
            }
        }

        return $expanded;
    }

    /** @return array<int, array<string, ?string>> rows keyed like baseHeadings(), in that order */
    private function rows(): array
    {
        $rows = [$this->row([
            'name' => 'Sample Product',
            'code' => 'PRD001',
            'name_arabic' => 'منتج عينة',
            'description' => 'A product without variants: one row',
            'cost' => '100',
            'mrp' => '150',
            'barcode' => '8900000000017',
            'stock' => '50',
            'image' => 'https://example.com/images/prd001-front.jpg, https://example.com/images/prd001-back.jpg',
        ])];

        foreach ($this->families as $familyIndex => $family) {
            foreach ($this->variantCombinations($family['setup']) as $index => [$design, $size, $colour]) {
                $number = str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
                $rows[] = $this->row([
                    'name' => $family['name'],
                    'code' => 'PRD00'.($familyIndex + 2).'-'.$number,
                    'name_arabic' => '',
                    'main_category' => $family['main_category'],
                    'sub_category' => $family['sub_category'],
                    'description' => 'Same name on every row = one product with variants',
                    'cost' => '40',
                    'mrp' => '65',
                    'barcode' => '8900000'.($familyIndex + 1).'011'.$number,
                    $family['columns']['design'] => $design,
                    $family['columns']['size'] => $size,
                    'color' => $colour,
                    'stock' => (string) [12, 8, 15, 5, 10, 6, 9, 4][$index % 8],
                    'image' => '',
                ]);
            }
        }

        return $rows;
    }

    /**
     * Every design × size × colour of the sample family, from the setup, or
     * S / M / L when the setup lists no values.
     *
     * @return array<int, array{0: string, 1: string, 2: string}>
     */
    private function variantCombinations(array $setup): array
    {
        $designs = array_slice($setup['designs'], 0, self::SAMPLE_DESIGNS) ?: [''];
        $sizes = array_slice($setup['sizes'], 0, self::SAMPLE_SIZES) ?: [''];
        if ($designs === [''] && $sizes === ['']) {
            $sizes = ['S', 'M', 'L'];
        }
        $colours = $setup['colours'] ? array_slice(array_values(array_unique([...array_column(ProductColours::all(), 'name'), 'Black', 'White'])), 0, self::SAMPLE_COLOURS) : [''];

        $combinations = [];
        foreach ($designs as $design) {
            foreach ($sizes as $size) {
                foreach ($colours as $colour) {
                    $combinations[] = [$design, $size, $colour];
                }
            }
        }

        return $combinations;
    }

    /**
     * @param  array<string, ?string>  $values
     * @return array<string, ?string>
     */
    private function row(array $values): array
    {
        $shared = [
            'unit' => 'PCS',
            'department' => 'General',
            'main_category' => 'Sample Category',
            'sub_category' => '',
            'hsn_code' => '',
            'tax' => '5',
            'is_selling' => 'Yes',
            'is_favorite' => 'No',
            'pattern' => '',
            'model' => '',
            'brand' => 'Sample Brand',
            'part_no' => '',
            'min_stock' => '',
            'max_stock' => '',
            'location' => '',
            'reorder_level' => '',
            'plu' => '',
        ];

        $row = [];
        foreach ($this->baseHeadings() as $heading) {
            $row[$heading] = $values[$heading] ?? $shared[$heading] ?? '';
        }

        return $row;
    }

    /**
     * Every family's layer columns, first layers before sizes, each once.
     *
     * @return array<int, string>
     */
    private function layerColumns(): array
    {
        $columns = array_column($this->families, 'columns');

        return array_values(array_unique([...array_column($columns, 'design'), ...array_column($columns, 'size')]));
    }

    private function baseHeadings(): array
    {
        return [
            'name',
            'code',
            'name_arabic',
            'unit',
            'department',
            'main_category',
            'sub_category',
            'hsn_code',
            'tax',
            'description',
            'is_selling',
            'is_favorite',
            'cost',
            'mrp',
            'barcode',
            ...$this->layerColumns(),
            'color',
            'pattern',
            'model',
            'brand',
            'part_no',
            'min_stock',
            'max_stock',
            'location',
            'reorder_level',
            'plu',
            'stock',
            'image',
        ];
    }
}
