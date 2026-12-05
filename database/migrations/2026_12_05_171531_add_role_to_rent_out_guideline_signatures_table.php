<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A guideline document can carry more than the owner's signature: the Key
 * Handover Form is also signed by the handover representative. One row per
 * booking, document and signatory; existing rows are the owner's.
 */
return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('rent_out_guideline_signatures', function (Blueprint $table) {
            $table->string('role')->default('owner')->after('document');
        });

        Schema::table('rent_out_guideline_signatures', function (Blueprint $table) {
            $table->unique(['rent_out_id', 'document', 'role'], 'rog_sig_rent_out_document_role_uq');
            $table->dropUnique('rog_sig_rent_out_document_uq');
        });
    }

    public function down(): void
    {
        Schema::table('rent_out_guideline_signatures', function (Blueprint $table) {
            $table->unique(['rent_out_id', 'document'], 'rog_sig_rent_out_document_uq');
            $table->dropUnique('rog_sig_rent_out_document_role_uq');
            $table->dropColumn('role');
        });
    }
};
