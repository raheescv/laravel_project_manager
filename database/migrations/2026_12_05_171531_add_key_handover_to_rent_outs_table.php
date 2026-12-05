<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The key cards handed to a sale's owner — item, quantity, reference — as
 * recorded on the Key Handover Form (Checklist tab → Owner Guidelines).
 */
return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('rent_outs', function (Blueprint $table) {
            $table->json('key_handover')->nullable()->after('handover_terms');
        });
    }

    public function down(): void
    {
        Schema::table('rent_outs', function (Blueprint $table) {
            $table->dropColumn('key_handover');
        });
    }
};
