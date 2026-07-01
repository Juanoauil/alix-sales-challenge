<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Business rule change: services must always be tied to a product,
     * so a service can only be sold while its product has stock.
     *
     * Backfill legacy services (required_product_id NULL) with the lowest
     * non-trashed product id before enforcing NOT NULL, otherwise the
     * ALTER TABLE fails on existing rows.
     */
    public function up(): void
    {
        $fallbackId = DB::table('products')
            ->whereNull('deleted_at')
            ->min('id');

        if ($fallbackId !== null) {
            DB::table('services')
                ->whereNull('required_product_id')
                ->update(['required_product_id' => $fallbackId]);
        }

        Schema::table('services', function (Blueprint $table) {
            $table->foreignId('required_product_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->foreignId('required_product_id')->nullable()->change();
        });
    }
};
