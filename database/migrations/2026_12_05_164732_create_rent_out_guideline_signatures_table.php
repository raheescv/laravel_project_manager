<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The owner's signature under a hand-over guideline document (Building Rules,
 * Owner Guidelines) — one per booking and document.
 *
 * The wording is tenant-wide and can be revised in Settings at any time, so the
 * row keeps a copy of exactly what was signed (`content`) together with the
 * owner details printed on its cover (`cover`). A signed booking keeps printing
 * that copy; an unsigned one prints the current wording.
 */
return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('rent_out_guideline_signatures', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->foreignId('rent_out_id')->constrained('rent_outs')->cascadeOnDelete();
            $table->string('document');
            $table->string('signer_name')->nullable();
            $table->string('signature_path');
            $table->json('content');
            $table->json('cover')->nullable();
            $table->unsignedBigInteger('signed_by')->nullable();
            $table->timestamp('signed_at');
            $table->timestamps();

            $table->unique(['rent_out_id', 'document'], 'rog_sig_rent_out_document_uq');
            $table->index(['tenant_id', 'rent_out_id'], 'rog_sig_tenant_rent_out_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rent_out_guideline_signatures');
    }
};
