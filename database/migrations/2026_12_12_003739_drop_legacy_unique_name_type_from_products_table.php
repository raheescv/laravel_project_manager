<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Databases moved over from the old accounts app carry a legacy unique index
 * `unique_name_type (name, type)` that no migration created. It ignores tenant_id
 * and rejects every variant, because a variant shares its head's name.
 *
 * Head and standalone names stay unique per tenant through
 * product_tenant_head_name_type_index (tenant_id, head_name, type).
 */
return new class() extends Migration
{
    public function up(): void
    {
        if ($this->hasIndex('unique_name_type')) {
            Schema::table('products', fn (Blueprint $table) => $table->dropUnique('unique_name_type'));
        }
    }

    /** Not restored: it would fail as soon as a family with variants exists. */
    public function down(): void {}

    private function hasIndex(string $name): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', 'products')
            ->where('index_name', $name)
            ->exists();
    }
};
