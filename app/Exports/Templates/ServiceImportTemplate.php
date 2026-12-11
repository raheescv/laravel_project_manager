<?php

namespace App\Exports\Templates;

use App\Models\Category;
use App\Support\VariantSetup;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

/**
 * The service import's sample sheet: one plain service, then services with
 * variants built from Settings → Variant Setup — one from the setup for all
 * products, and one from the first category with its own setup (filed under
 * that category). Every variant is its own row with the family's name and its
 * own price; the layer columns carry the setup's names ("hair_length"…).
 */
class ServiceImportTemplate implements FromArray, ShouldAutoSize, WithHeadings
{
    /** The most designs and sizes a sample family uses. */
    private const SAMPLE_DESIGNS = 2;

    private const SAMPLE_SIZES = 4;

    /** @var array<int, array{name: string, main_category: string, sub_category: string, setup: array{option: string, designs: array<int, string>, size_option: string, sizes: array<int, string>, colours: bool}, columns: array{design: string, size: string}}> */
    private array $families = [];

    /**
     * @param  array<string, mixed>|null  $setup  the setup for all products; null reads the tenant's
     * @param  array<int, array<string, mixed>>|null  $categorySetups  category id => setup; null reads the tenant's
     */
    public function __construct(?array $setup = null, ?array $categorySetups = null)
    {
        $global = $setup === null ? VariantSetup::current() : VariantSetup::clean($setup);
        $category = $this->sampleCategory($categorySetups ?? VariantSetup::categories());

        if (! $category || $this->hasValues($global)) {
            $this->addFamily('Sample Variant Service', 'Sample Category', '', $global);
        }
        if ($category) {
            [$model, $categorySetup] = $category;
            $parent = $model->parent_id ? Category::find($model->parent_id) : null;
            $this->addFamily('Sample '.$model->name, $parent->name ?? $model->name, $parent ? $model->name : '', $categorySetup);
        }
    }

    public function array(): array
    {
        $rows = [$this->row([
            'code' => 'SRV001',
            'name' => 'Sample Service',
            'name_arabic' => 'خدمة عينة',
            'description' => 'A service without variants: one row',
            'cost' => '100',
            'time' => '10',
        ])];

        foreach ($this->families as $familyIndex => $family) {
            foreach ($this->variantCombinations($family['setup']) as $index => [$design, $size]) {
                $rows[] = $this->row([
                    'code' => 'SRV00'.($familyIndex + 2).'-'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT),
                    'name' => $family['name'],
                    'main_category' => $family['main_category'],
                    'sub_category' => $family['sub_category'],
                    'description' => 'Same name on every row = one service with variants',
                    'cost' => (string) (50 + 10 * $index),
                    'time' => (string) (30 + 15 * $index),
                    $family['columns']['design'] => $design,
                    $family['columns']['size'] => $size,
                ]);
            }
        }

        return array_map('array_values', $rows);
    }

    public function headings(): array
    {
        return $this->baseHeadings();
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

    /**
     * Every design × size of a sample family, from the setup, or S / M / L when it lists no values.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    private function variantCombinations(array $setup): array
    {
        $designs = array_slice($setup['designs'], 0, self::SAMPLE_DESIGNS) ?: [''];
        $sizes = array_slice($setup['sizes'], 0, self::SAMPLE_SIZES) ?: [''];
        if ($designs === [''] && $sizes === ['']) {
            $sizes = ['S', 'M', 'L'];
        }

        $combinations = [];
        foreach ($designs as $design) {
            foreach ($sizes as $size) {
                $combinations[] = [$design, $size];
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
            'department' => 'General',
            'main_category' => 'Sample Category',
            'hsn_code' => '',
            'is_favorite' => '0',
        ];

        $row = [];
        foreach ($this->baseHeadings() as $heading) {
            $row[$heading] = $values[$heading] ?? $shared[$heading] ?? '';
        }

        return $row;
    }

    /** @return array<int, string> */
    private function baseHeadings(): array
    {
        $columns = array_column($this->families, 'columns');

        return [
            'code',
            'name',
            'name_arabic',
            'department',
            'main_category',
            'sub_category',
            'hsn_code',
            'description',
            'is_favorite',
            'cost',
            'time',
            ...array_values(array_unique([...array_column($columns, 'design'), ...array_column($columns, 'size')])),
        ];
    }
}
