<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    /**
     * Barcodes minted at the weighing counter: one per product + weight +
     * total. The barcode cart prints it in weight mode, and a scan at the POS
     * reads the weight and total back from here instead of the product.
     *
     * The same combination always gets the same barcode, which the unique
     * index on (tenant_id, product_id, weight, total_price) guarantees.
     */
    public function up(): void
    {
        Schema::create('weighed_barcodes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('product_id');
            $table->foreign('product_id')->references('id')->on('products')->onDelete('cascade');
            $table->unsignedBigInteger('inventory_id')->nullable();
            $table->unsignedBigInteger('product_unit_id')->nullable();
            $table->string('barcode', 32)->nullable();
            $table->decimal('weight', 12, 3);
            $table->decimal('unit_price', 16, 4)->default(0);
            $table->decimal('tax', 8, 2)->default(0);
            $table->decimal('total_price', 16, 2);
            $table->unsignedInteger('print_count')->default(0);
            $table->timestamp('last_printed_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'product_id', 'weight', 'total_price'], 'weighed_barcodes_combination_unique');
            $table->unique(['tenant_id', 'barcode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weighed_barcodes');
    }
};
