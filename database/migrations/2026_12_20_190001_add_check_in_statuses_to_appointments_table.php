<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Check-in: an appointment moves on from booked / confirmed to `arrived`
 * (the client is in the shop) and `in progress` (the service has started),
 * and keeps when each happened so the visit can be followed.
 */
return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->enum('status', ['pending', 'confirmed', 'arrived', 'in progress', 'completed', 'cancelled', 'no response'])->default('pending')->change();
            $table->dateTime('checked_in_at')->nullable()->after('status');
            $table->dateTime('started_at')->nullable()->after('checked_in_at');
        });
    }

    public function down(): void
    {
        DB::table('appointments')->whereIn('status', ['arrived', 'in progress'])->update(['status' => 'confirmed']);

        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropColumn(['checked_in_at', 'started_at']);
            $table->enum('status', ['pending', 'confirmed', 'completed', 'cancelled', 'no response'])->default('pending')->change();
        });
    }
};
