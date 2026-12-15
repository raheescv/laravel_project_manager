<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('properties', 'balcony_size')) {
            return;
        }

        Schema::table('properties', function (Blueprint $table) {
            $table->decimal('balcony_size', 10, 2)->nullable()->after('size');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('properties', 'balcony_size')) {
            return;
        }

        Schema::table('properties', function (Blueprint $table) {
            $table->dropColumn('balcony_size');
        });
    }
};
