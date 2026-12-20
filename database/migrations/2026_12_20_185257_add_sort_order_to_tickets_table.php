<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    /**
     * A card's place in its board column, highest first. Existing tickets start
     * at their id, so the board keeps today's newest-first order.
     */
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->bigInteger('sort_order')->default(0)->after('group');
            $table->index(['tenant_id', 'status', 'sort_order']);
        });

        DB::table('tickets')->update(['sort_order' => DB::raw('id')]);
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'status', 'sort_order']);
            $table->dropColumn('sort_order');
        });
    }
};
