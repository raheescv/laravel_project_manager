<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('api_clients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 100);
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        // The projects each client may read.
        Schema::create('api_client_property_group', function (Blueprint $table) {
            $table->foreignId('api_client_id')->constrained('api_clients')->cascadeOnDelete();
            $table->foreignId('property_group_id')->constrained('property_groups')->cascadeOnDelete();
            $table->primary(['api_client_id', 'property_group_id']);
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('api_client_property_group');
        Schema::dropIfExists('api_clients');
    }
};
