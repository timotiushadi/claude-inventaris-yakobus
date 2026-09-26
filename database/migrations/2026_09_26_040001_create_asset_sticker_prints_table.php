<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Riwayat cetak stiker QR (SCR-C10, checkpoint 4.2c, keputusan G-15 26
     * September 2026). Hanya tambah: satu baris per aset setiap kali tombol
     * Cetak ditekan, tanpa `updated_at` dan tanpa ubah/hapus. Bertenant supaya
     * lewat `TenantScope` (ADR-0001). Bukan penanda "sudah ditempel" -- PRD-03
     * tetap tidak menyediakannya; ini hanya catatan siapa mencetak kapan.
     * Baris tidak ikut terhapus bersama aset (`restrictOnDelete`).
     */
    public function up(): void
    {
        Schema::create('asset_sticker_prints', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets')->restrictOnDelete();
            $table->foreignUuid('printed_by')->constrained('users')->restrictOnDelete();
            $table->unsignedTinyInteger('size_cm');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'asset_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('asset_sticker_prints');
    }
};
