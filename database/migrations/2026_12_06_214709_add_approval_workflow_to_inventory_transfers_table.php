<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_transfers', function (Blueprint $table): void {
            $table->string('type', 10)->default('send')->after('branch_id');
            $table->enum('status', ['pending', 'requested', 'completed', 'rejected', 'cancelled'])->default('pending')->change();
            $table->unsignedBigInteger('rejected_by')->nullable()->after('approved_at');
            $table->timestamp('rejected_at')->nullable()->after('rejected_by');
            $table->string('response_note')->nullable()->after('rejected_at');
        });

        Schema::table('inventory_transfer_items', function (Blueprint $table): void {
            $table->float('requested_quantity', 16, 2)->nullable()->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_transfer_items', function (Blueprint $table): void {
            $table->dropColumn('requested_quantity');
        });

        Schema::table('inventory_transfers', function (Blueprint $table): void {
            $table->dropColumn(['type', 'rejected_by', 'rejected_at', 'response_note']);
            $table->enum('status', ['pending', 'completed', 'cancelled'])->default('pending')->change();
        });
    }
};
