<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the product list (/product) and its search box.
 *
 * The search box matches every word against six text columns with LIKE '%word%',
 * which no B-tree can seek, so each keystroke scanned every full (≈400 byte) product
 * row twice — once for the total, once for the page. `search_text` joins those six
 * columns into one virtual column, and `idx_products_search` carries it together with
 * everything the search reads (tenant, soft delete, type, family, price, cost), so the
 * scan walks one slim covering index instead of the table. Words are split on
 * whitespace, so joining with a space can never let one word match across two columns.
 *
 * The other indexes match the list's WHERE shapes: the default "one row per family"
 * list and each dropdown filter are all equality checks, so the index also returns the
 * rows already in id order and the page needs no filesort.
 */
return new class() extends Migration
{
    /** Joined text of the columns the product list searches; short identifiers first. */
    private const SEARCH_TEXT_EXPRESSION = "LEFT(CONCAT_WS(' ', `code`, `barcode`, `name`, `color`, `variant_value`, `name_arabic`), 700)";

    /**
     * [index name, columns]
     *
     * @var array<int, array{0: string, 1: array<int, string>}>
     */
    private array $indexes = [
        ['idx_products_search', ['tenant_id', 'deleted_at', 'type', 'parent_id', 'search_text', 'mrp', 'cost']],
        ['idx_products_list_heads', ['tenant_id', 'type', 'deleted_at', 'parent_id']],
        ['idx_products_list_department', ['tenant_id', 'department_id', 'type', 'deleted_at', 'parent_id']],
        ['idx_products_list_main_category', ['tenant_id', 'main_category_id', 'type', 'deleted_at', 'parent_id']],
        ['idx_products_list_sub_category', ['tenant_id', 'sub_category_id', 'type', 'deleted_at', 'parent_id']],
        ['idx_products_list_brand', ['tenant_id', 'brand_id', 'type', 'deleted_at', 'parent_id']],
        ['idx_products_list_unit', ['tenant_id', 'unit_id', 'type', 'deleted_at', 'parent_id']],
        ['idx_products_tenant_color', ['tenant_id', 'color', 'deleted_at', 'parent_id']],
    ];

    public function up(): void
    {
        if (! Schema::hasColumn('products', 'search_text')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->string('search_text', 700)->nullable()->virtualAs(self::SEARCH_TEXT_EXPRESSION);
            });
        }

        foreach ($this->indexes as [$name, $columns]) {
            if (! $this->indexExists($name)) {
                Schema::table('products', fn (Blueprint $table) => $table->index($columns, $name));
            }
        }
    }

    public function down(): void
    {
        foreach ($this->indexes as [$name]) {
            if ($this->indexExists($name)) {
                Schema::table('products', fn (Blueprint $table) => $table->dropIndex($name));
            }
        }

        if (Schema::hasColumn('products', 'search_text')) {
            Schema::table('products', fn (Blueprint $table) => $table->dropColumn('search_text'));
        }
    }

    private function indexExists(string $name): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', 'products')
            ->where('index_name', $name)
            ->exists();
    }
};
