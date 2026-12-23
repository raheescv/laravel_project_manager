<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The profile switch that puts an employee or user on the daily "New Card - To be
 * Issued" email (yesterday's student registrations, for the branches they are assigned to).
 */
return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('new_card_report_email')->default(false)->after('pre_order_report_email');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('new_card_report_email');
        });
    }
};
