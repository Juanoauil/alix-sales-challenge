<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * ADR-2: two nullable FKs (product_id + service_id) with CHECK constraint enforcing XOR.
     * ADR-5: snapshot columns (item_name, unit_price, subtotal).
     * ADR-9: no deleted_at — line items live/die with their parent sale.
     */
    public function up(): void
    {
        Schema::create('sale_items', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('service_id')->nullable();
            $table->string('item_name', 255);            // ADR-5: snapshot
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 10, 2);        // ADR-5: snapshot
            $table->decimal('subtotal', 10, 2);          // ADR-5: quantity * unit_price frozen
            $table->timestamps();

            // FK → sales(id) ON DELETE CASCADE — items subordinate to sale
            $table->foreign('sale_id')
                  ->references('id')
                  ->on('sales')
                  ->cascadeOnDelete();

            // FK → products(id) ON DELETE SET NULL — snapshot survives hard-delete (ADR-5)
            $table->foreign('product_id')
                  ->references('id')
                  ->on('products')
                  ->nullOnDelete();

            // FK → services(id) ON DELETE SET NULL — symmetric with product_id
            $table->foreign('service_id')
                  ->references('id')
                  ->on('services')
                  ->nullOnDelete();

            // Indexes for eager-loading and Rule (b) JOIN query
            $table->index('sale_id');
            $table->index('product_id');
            $table->index('service_id');
        });

        // ADR-2: XOR constraint — exactly one of product_id / service_id must be non-null.
        // Laravel schema builder has no fluent helper for multi-column CHECK; raw SQL required.
        DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_xor_product_service CHECK ((product_id IS NOT NULL AND service_id IS NULL) OR (product_id IS NULL AND service_id IS NOT NULL))');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sale_items');
    }
};
