<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Penghitung nomor perpindahan `{KODE_TENANT_ASAL}-BP-{tahun}-{4 digit}`
     * (ADR-0012 butir 10, G-153), checkpoint 5.5a. Satu baris per tenant asal +
     * tahun, diambil dengan `SELECT ... FOR UPDATE` di dalam transaksi (pola
     * `asset_number_counters`). Baris tidak pernah dihapus atau dikurangi: nomor
     * yang sudah commit lalu batal menjadi nomor kosong permanen.
     */
    public function up(): void
    {
        Schema::create('inter_tenant_transfer_counters', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'year'], 'itt_counters_tenant_year_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inter_tenant_transfer_counters');
    }
};
