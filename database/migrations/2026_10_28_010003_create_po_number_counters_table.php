<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Penghitung nomor PO per tenant + jenis + tahun (ADR-0007 bagian 3, DD-48, G-194),
     * checkpoint 6.5a. Diambil dengan `SELECT ... FOR UPDATE` di dalam transaksi (pola
     * `asset_number_counters`); `last_number` hanya naik, nomor yang gugur menjadi lubang
     * permanen.
     */
    public function up(): void
    {
        Schema::create('po_number_counters', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->string('po_type', 20);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'po_type', 'year'], 'pnc_tenant_type_year_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('po_number_counters');
    }
};
