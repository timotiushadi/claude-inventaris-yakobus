<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Potret nilai aset hibah (ADR-0012 Klarifikasi 12 Oktober 2026 butir d, G-97,
     * G-172), checkpoint 5.6a. HANYA-TAMBAH (BR-20): ditulis SEKALI oleh tenant asal saat
     * BA final diunggah (langkah Ditutup di Asal), dibaca tenant tujuan lewat scope dua
     * sisi yang sama dengan Buku. Tujuan tidak membuka tabel `assets` asal (BR-145), jadi
     * nilai yang dibutuhkan Terima Hibah dibawa lewat potret ini.
     *
     * Bentuk kolom nilai SAMA dengan `assets` (decimal 18,2; tanggal terpisah
     * hari/bulan/tahun; umur tinyint; kelompok pajak string 3). Semua boleh kosong:
     * aset impor yang tanggal perolehannya tidak lengkap ditolak penulis hibah, tetapi
     * kolom tidak memaksa. Umur sisa TIDAK disimpan (dihitung resolver, G-172).
     * `from_tenant_id`/`to_tenant_id` salinan dari induknya untuk scope dua sisi.
     *
     * Seluruh kunci asing RESTRICT (ADR-0007 D-07). Nama kunci asing dan indeks
     * dipendekkan eksplisit (`itgv_*`); UNIQUE `inter_tenant_transfer_id`: satu potret
     * per catatan Buku.
     */
    public function up(): void
    {
        Schema::create('inter_tenant_grant_valuations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('inter_tenant_transfer_id')
                ->constrained('inter_tenant_transfers', 'id', 'itgv_transfer_id_foreign')
                ->restrictOnDelete();
            $table->foreignUuid('from_tenant_id')
                ->constrained('tenants', 'id', 'itgv_from_tenant_id_foreign')
                ->restrictOnDelete();
            $table->foreignUuid('to_tenant_id')
                ->constrained('tenants', 'id', 'itgv_to_tenant_id_foreign')
                ->restrictOnDelete();

            $table->decimal('purchase_price', 18, 2)->nullable();
            $table->decimal('other_costs', 18, 2)->nullable();
            $table->decimal('acquisition_value', 18, 2)->nullable();
            $table->unsignedTinyInteger('acquired_day')->nullable();
            $table->unsignedTinyInteger('acquired_month')->nullable();
            $table->unsignedSmallInteger('acquired_year')->nullable();
            $table->unsignedTinyInteger('useful_life_years')->nullable();
            $table->string('tax_group', 3)->nullable();
            $table->decimal('book_value_accounting', 18, 2)->nullable();
            $table->decimal('book_value_tax', 18, 2)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique('inter_tenant_transfer_id', 'itgv_transfer_id_unique');
            $table->index(['from_tenant_id', 'to_tenant_id'], 'itgv_tenants_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inter_tenant_grant_valuations');
    }
};
