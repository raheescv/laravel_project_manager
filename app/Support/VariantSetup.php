<?php

namespace App\Support;

use App\Models\Configuration;
use App\Models\Product;
use Illuminate\Support\Str;

/**
 * The tenant-wide variant setup (Settings → Product → Variant Setup): what the
 * two layers are called, their usual values, and whether products come in
 * colours. Every product that has no variants yet starts its Variants tab from
 * it; each family can still rename a layer or add its own values.
 *
 * A category can have its own setup (a salon's "Hair Coloring" in Short /
 * Medium / Long / Extra Long): a product takes its sub category's, else its
 * main category's, else the one for all products.
 *
 * Stored as JSON in the `variant_setup` configuration; the category ones in
 * `variant_setup_categories`, keyed by category id.
 */
final class VariantSetup
{
    public const KEY = 'variant_setup';

    public const CATEGORY_KEY = 'variant_setup_categories';

    /** The most values one layer keeps. */
    public const MAX_VALUES = 60;

    /**
     * @return array{option: string, designs: array<int, string>, size_option: string, sizes: array<int, string>, colours: bool}
     */
    public static function current(): array
    {
        $decoded = json_decode((string) Configuration::query()->where('key', self::KEY)->value('value'), true);

        return self::clean(is_array($decoded) ? $decoded : []);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{option: string, designs: array<int, string>, size_option: string, sizes: array<int, string>, colours: bool}
     */
    public static function save(array $data): array
    {
        $setup = self::clean($data);
        Configuration::updateOrCreate(['key' => self::KEY], ['value' => json_encode($setup)]);

        return $setup;
    }

    /**
     * The setup a family starts from: its sub category's, else its main category's, else the one for all products.
     *
     * @return array{option: string, designs: array<int, string>, size_option: string, sizes: array<int, string>, colours: bool}
     */
    public static function forProduct(Product $product): array
    {
        $categories = self::categories();
        foreach ([$product->sub_category_id, $product->main_category_id] as $categoryId) {
            if ($categoryId && isset($categories[(int) $categoryId])) {
                return $categories[(int) $categoryId];
            }
        }

        return self::current();
    }

    /**
     * Every category's own setup.
     *
     * @return array<int, array{option: string, designs: array<int, string>, size_option: string, sizes: array<int, string>, colours: bool}> category id => setup
     */
    public static function categories(): array
    {
        $decoded = json_decode((string) Configuration::query()->where('key', self::CATEGORY_KEY)->value('value'), true);
        $setups = [];
        foreach (is_array($decoded) ? $decoded : [] as $categoryId => $setup) {
            if ((int) $categoryId > 0 && is_array($setup)) {
                $setups[(int) $categoryId] = self::clean($setup);
            }
        }

        return $setups;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{option: string, designs: array<int, string>, size_option: string, sizes: array<int, string>, colours: bool}
     */
    public static function saveForCategory(int $categoryId, array $data): array
    {
        $setups = self::categories();
        $setups[$categoryId] = self::clean($data);
        self::storeCategories($setups);

        return $setups[$categoryId];
    }

    public static function removeCategory(int $categoryId): void
    {
        $setups = self::categories();
        unset($setups[$categoryId]);
        self::storeCategories($setups);
    }

    /** @param  array<int, array<string, mixed>>  $setups */
    private static function storeCategories(array $setups): void
    {
        Configuration::updateOrCreate(['key' => self::CATEGORY_KEY], ['value' => json_encode((object) $setups)]);
    }

    /** Whether the setup gives a new family anything beyond the built-in defaults. */
    public static function isConfigured(?array $setup = null): bool
    {
        $setup ??= self::current();

        return $setup['designs'] !== [] || $setup['sizes'] !== [] || $setup['colours']
            || $setup['option'] !== Product::DEFAULT_VARIANT_OPTION
            || $setup['size_option'] !== Product::DEFAULT_SIZE_OPTION;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{option: string, designs: array<int, string>, size_option: string, sizes: array<int, string>, colours: bool}
     */
    public static function clean(array $data): array
    {
        return [
            'option' => self::layerName($data['option'] ?? '', Product::DEFAULT_VARIANT_OPTION),
            'designs' => self::values($data['designs'] ?? []),
            'size_option' => self::layerName($data['size_option'] ?? '', Product::DEFAULT_SIZE_OPTION),
            'sizes' => self::values($data['sizes'] ?? []),
            'colours' => filter_var($data['colours'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ];
    }

    /**
     * The spreadsheet column for a layer: its own name ("flavour") unless that name
     * already belongs to another import column ("Model", "Colour"…), then [$fallback].
     */
    public static function columnName(string $layerName, string $fallback): string
    {
        $column = Str::snake(Str::lower(self::cleanValue($layerName)));
        $taken = ['name', 'code', 'barcode', 'cost', 'mrp', 'price', 'tax', 'unit', 'department', 'brand', 'model', 'pattern', 'description', 'location', 'status', 'color', 'colour', 'image', 'stock', 'id'];

        return $column === '' || in_array($column, $taken, true) || ! preg_match('/^[a-z0-9_]+$/', $column) ? $fallback : $column;
    }

    /**
     * The template / import columns of both layers, e.g. ['design' => 'flavour', 'size' => 'size'].
     *
     * @return array{design: string, size: string}
     */
    public static function columns(?array $setup = null): array
    {
        $setup ??= self::current();
        $design = self::columnName($setup['option'], 'design');
        $design = $design === 'size' ? 'design' : $design;
        $size = self::columnName($setup['size_option'], 'size');

        return ['design' => $design, 'size' => $size === $design ? 'size' : $size];
    }

    /**
     * Every spreadsheet column a setup names its layers with ("flavour", "hair_length"…):
     * the setup for all products and every category's. A name that is a first layer
     * anywhere is never read as a size.
     *
     * @return array{design: array<int, string>, size: array<int, string>}
     */
    public static function importColumns(): array
    {
        $columns = array_map(fn (array $setup) => self::columns($setup), [self::current(), ...array_values(self::categories())]);
        $design = array_values(array_unique(array_column($columns, 'design')));

        return [
            'design' => $design,
            'size' => array_values(array_diff(array_unique(array_column($columns, 'size')), $design)),
        ];
    }

    public static function cleanValue(mixed $value): string
    {
        return Str::limit(trim(preg_replace('/[<>"&|]/', '', (string) $value)), 100, '');
    }

    private static function layerName(mixed $name, string $default): string
    {
        $name = Str::ucfirst(Str::limit(self::cleanValue($name), 40, ''));

        return $name === '' ? $default : $name;
    }

    /** @return array<int, string> trimmed, without blanks or case-insensitive repeats, in the order given */
    private static function values(mixed $values): array
    {
        $clean = [];
        $seen = [];
        foreach (is_array($values) ? $values : [] as $value) {
            $value = self::cleanValue($value);
            $normalised = Product::normaliseVariantValue($value);
            if ($value === '' || isset($seen[$normalised])) {
                continue;
            }
            $seen[$normalised] = true;
            $clean[] = $value;
        }

        return array_slice($clean, 0, self::MAX_VALUES);
    }
}
