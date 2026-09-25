<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Tabel inti aset (BR-01, BR-11, DD-12, DD-18, DD-21-24, DD-33, DD-49;
     * database-schema.md §4.1; checkpoint 4.1). Satu unit fisik = satu baris =
     * satu nomor aset = satu QR. Baris di sini selalu aset **final** bernomor;
     * draft hidup di tabel terpisah `asset_drafts` (DD-25), jadi tidak ada
     * cara draft ikut terhitung di statistik atau audit.
     *
     * `master_category_id` menunjuk Kategori Induk (level 1) dan sengaja
     * disalin dari Jenis Barang: nomor aset memuat kodenya dan bersifat
     * permanen (BR-12, BR-130). `useful_life_years` dan `tax_group` juga
     * salinan sekali saat aset dibuat (BR-171); `*_source` membedakan angka
     * warisan dari angka yang sengaja diketik petugas (DD-49, BR-172).
     *
     * Tanggal perolehan tiga kolom (DD-23, BR-119): hari dan bulan boleh
     * kosong karena impor dan migrasi boleh hanya bertahun.
     *
     * Keputusan pemilik proyek 25 September 2026 (checkpoint 4.1), belum
     * tertulis di daftar kolom database-schema.md §4.1 sebelumnya:
     * `division_id` wajib diisi; `brand` (merek) dan `serial_number` (nomor
     * seri) adalah isian tetap wizard (PRD-03 langkah 5, SCR-C04), bukan
     * custom field, dan keduanya boleh kosong (BR-113 untuk nomor seri).
     * Semua kunci asing memakai RESTRICT, tidak pernah CASCADE (ADR-0007 D-07).
     *
     * Kolom `fiscal_year` untuk riwayat status (ADR-0007 D-02) milik tabel
     * `asset_status_histories` di checkpoint 4.4, bukan tabel ini.
     */
    public function up(): void
    {
        Schema::create('assets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();

            $table->string('asset_number', 24)->unique();
            $table->foreignUuid('master_item_id')->constrained('master_items')->restrictOnDelete();
            $table->foreignUuid('master_category_id')->constrained('master_categories')->restrictOnDelete();
            $table->string('name_note')->nullable();
            $table->string('brand', 100)->nullable();
            $table->string('serial_number', 100)->nullable();

            $table->foreignUuid('location_id')->constrained('locations')->restrictOnDelete();
            $table->foreignUuid('division_id')->constrained('divisions')->restrictOnDelete();

            $table->foreignUuid('master_status_id')->constrained('master_statuses')->restrictOnDelete();
            $table->boolean('is_on_loan')->default(false);

            $table->enum('unit_type', ['benda_sendiri', 'wadah_set'])->default('benda_sendiri');

            $table->unsignedTinyInteger('acquired_day')->nullable();
            $table->unsignedTinyInteger('acquired_month')->nullable();
            $table->unsignedSmallInteger('acquired_year')->nullable();

            $table->decimal('purchase_price', 18, 2)->nullable();
            $table->decimal('other_costs', 18, 2)->nullable();
            $table->decimal('acquisition_value', 18, 2)->nullable();
            $table->decimal('book_value_accounting', 18, 2)->nullable();
            $table->decimal('book_value_tax', 18, 2)->nullable();

            $table->unsignedTinyInteger('useful_life_years')->nullable();
            $table->string('tax_group', 3)->nullable();
            $table->enum('useful_life_source', ['default_kategori', 'override_manual'])->default('default_kategori');
            $table->enum('tax_group_source', ['default_kategori', 'override_manual'])->default('default_kategori');

            $table->enum('acquisition_source', ['pembelian', 'donasi']);
            $table->string('invoice_number')->nullable();
            $table->date('purchase_date')->nullable();
            $table->foreignUuid('mitra_id')->nullable()->constrained('partners')->restrictOnDelete();
            $table->foreignUuid('donor_id')->nullable()->constrained('donors')->restrictOnDelete();

            $table->foreignUuid('replaced_by_asset_id')->nullable()->constrained('assets')->restrictOnDelete();
            $table->string('origin_asset_number', 24)->nullable();

            $table->boolean('imported_without_photo')->default(false);
            $table->boolean('location_needs_verification')->default(false);

            $table->foreignUuid('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'master_status_id']);
            $table->index(['tenant_id', 'location_id']);
            $table->index(['tenant_id', 'master_category_id']);
            $table->index(['tenant_id', 'is_on_loan']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('assets');
    }
};
