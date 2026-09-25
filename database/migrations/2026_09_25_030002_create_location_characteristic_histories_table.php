<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Riwayat perubahan Ruangan, append-only (BR-22, DD-09, checkpoint 3.7),
     * SCR-E06: linimasa hanya-tambah, tanpa tombol ubah/hapus (S-04). Satu
     * baris = satu penyimpanan di SCR-E05 (BR-22: "...menghasilkan baris
     * riwayat berisi keadaan sebelum dan sesudah") **atau** satu perubahan
     * nama Ruangan (BR-22: "...termasuk perubahan penamaan") -- keduanya
     * dibaca dari `before_json`/`after_json`, bukan dari kolom terpisah.
     *
     * **Koreksi terhadap database-schema.mmd (dikonfirmasi ke pemilik proyek
     * 25 September 2026).** Rancangan awal menempelkan riwayat ke satu baris
     * `location_characteristic_id`. Itu tidak bisa menampung perubahan nama
     * (tidak ada baris karakteristik untuk ditempeli) dan tidak cocok dengan
     * SCR-E05 (satu Simpan = satu baris riwayat untuk seluruh tabel, bukan
     * per baris). FK diganti ke `location_id` (Ruangan); `before_json`/
     * `after_json` merekam potret lengkap (seluruh karakteristik + nama).
     * Lihat catatan lengkap di database-schema.md §6.
     */
    public function up(): void
    {
        Schema::create('location_characteristic_histories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('location_id')->constrained('locations')->restrictOnDelete();
            $table->json('before_json');
            $table->json('after_json');
            $table->foreignUuid('changed_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'location_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('location_characteristic_histories');
    }
};
