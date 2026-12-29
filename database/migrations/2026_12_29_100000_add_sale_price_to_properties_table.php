<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('properties', 'sale_price')) {
            return;
        }

        Schema::table('properties', function (Blueprint $table) {
            $table->decimal('sale_price', 16, 2)->nullable()->after('rent');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('properties', 'sale_price')) {
            return;
        }

        Schema::table('properties', function (Blueprint $table) {
            $table->dropColumn('sale_price');
        });
    }
};
