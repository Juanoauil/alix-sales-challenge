<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * ADR-1: header-detail schema — sales holds one row per sale.
     * ADR-4: UNIQUE(client_id, sale_date, daily_sequence) — defense-in-depth backstop.
     * ADR-9: no deleted_at — sales are append-only.
     * ADR-10: daily_sequence per (client_id, sale_date).
     */
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('client_id');
            $table->date('sale_date');
            $table->unsignedInteger('daily_sequence');
            $table->decimal('total', 10, 2);
            $table->timestamps();

            // FK → clients(id) ON DELETE RESTRICT
            $table->foreign('client_id')
                  ->references('id')
                  ->on('clients')
                  ->restrictOnDelete();

            // Indexes for server-side filtering (ADR-11)
            $table->index('client_id');
            $table->index('sale_date');

            // Unique backstop for daily_sequence invariant (ADR-4, ADR-10)
            $table->unique(['client_id', 'sale_date', 'daily_sequence']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sales');
    }
};
