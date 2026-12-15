<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    /**
     * The balcony part of a service charge. `amount` stays the total, so a charge
     * raised before this (or on a unit with no balcony) reads exactly as it did.
     */
    public function up(): void
    {
        Schema::table('rent_out_services', function (Blueprint $table) {
            $table->decimal('balcony_size', 12, 2)->nullable()->after('per_day_price');
            $table->decimal('balcony_per_square_meter_price', 12, 2)->nullable()->after('balcony_size');
            $table->decimal('balcony_per_day_price', 12, 2)->nullable()->after('balcony_per_square_meter_price');
            $table->decimal('balcony_amount', 16, 2)->nullable()->after('balcony_per_day_price');
        });
    }

    public function down(): void
    {
        Schema::table('rent_out_services', function (Blueprint $table) {
            $table->dropColumn(['balcony_size', 'balcony_per_square_meter_price', 'balcony_per_day_price', 'balcony_amount']);
        });
    }
};
