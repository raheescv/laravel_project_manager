<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_transfers', function (Blueprint $table): void {
            $table->enum('status', ['pending', 'requested', 'dispatched', 'completed', 'rejected', 'cancelled'])->default('pending')->change();
            $table->unsignedBigInteger('received_by')->nullable()->after('response_note');
            $table->timestamp('received_at')->nullable()->after('received_by');
            $table->string('received_note')->nullable()->after('received_at');
        });

        Schema::table('inventory_transfer_items', function (Blueprint $table): void {
            $table->float('approved_quantity', 16, 2)->nullable()->after('requested_quantity');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_transfer_items', function (Blueprint $table): void {
            $table->dropColumn('approved_quantity');
        });

        Schema::table('inventory_transfers', function (Blueprint $table): void {
            $table->dropColumn(['received_by', 'received_at', 'received_note']);
            $table->enum('status', ['pending', 'requested', 'completed', 'rejected', 'cancelled'])->default('pending')->change();
        });
    }
};
