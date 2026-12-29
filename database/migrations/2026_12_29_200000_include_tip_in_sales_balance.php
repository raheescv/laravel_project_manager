<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    /**
     * The tip is owed on top of grand_total and collected in `paid`, so a fully
     * paid tipped sale has to come out at zero rather than at minus the tip.
     */
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->decimal('balance', 16, 2)->storedAs('grand_total + tip - paid')->change();
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->decimal('balance', 16, 2)->storedAs('grand_total - paid')->change();
        });
    }
};
