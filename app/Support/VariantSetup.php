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
 * Stored as JSON in the `variant_setup` configuration.
 */
final class VariantSetup
{
    public const KEY = 'variant_setup';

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
