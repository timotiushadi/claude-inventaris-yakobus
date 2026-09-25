<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Penghitung nomor aset (BR-12, BR-13, DD-02, DD-27, NFR-06; checkpoint
     * 4.1). Satu baris per **tenant + Kategori Induk**, diambil dengan
     * `SELECT ... FOR UPDATE` di dalam transaksi (ADR-0007 D-06).
     *
     * `master_category_id` menunjuk Kategori Induk (level 1), bukan
     * Sub-kategori: hanya Kategori Induk yang punya kode 3 digit (BR-03), dan
     * kode itu yang tercetak di nomor aset. Penghitung per Sub-kategori akan
     * menghasilkan nomor kembar antar Sub-kategori dalam satu induk.
     * Keputusan pemilik proyek, 25 September 2026 (checkpoint 4.1).
     *
     * Baris ini tidak pernah dihapus atau dikurangi -- nomor yang sudah terbit
     * lalu batal menjadi nomor kosong permanen (BR-12).
     */
    public function up(): void
    {
        Schema::create('asset_number_counters', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('master_category_id')->constrained('master_categories')->restrictOnDelete();
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'master_category_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('asset_number_counters');
    }
};
