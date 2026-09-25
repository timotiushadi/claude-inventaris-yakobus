<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Draft aset (DD-25, BR-122, BR-123; database-schema.md §4.2; checkpoint
     * 4.1). Struktur terpisah dari `assets`: tanpa `asset_number` dan tanpa
     * QR, sehingga draft tidak mungkin ikut terhitung di statistik atau audit.
     * Keputusan pemilik proyek 25 September 2026: draft memakai tabel
     * terpisah, bukan status pada `assets`.
     *
     * `payload` menyimpan isian wizard yang belum lengkap; `master_item_id`
     * adalah satu-satunya kolom terstruktur, supaya daftar draft dapat
     * menampilkan nama barang tanpa membuka payload. Notifikasi draft yang
     * menggantung lebih dari sebulan (BR-123) membaca `updated_at`.
     */
    public function up(): void
    {
        Schema::create('asset_drafts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('master_item_id')->nullable()->constrained('master_items')->restrictOnDelete();
            $table->json('payload');
            $table->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'created_by']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('asset_drafts');
    }
};
