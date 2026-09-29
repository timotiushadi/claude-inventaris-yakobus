<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Riwayat status aset (BR-20, BR-21, DD-04, SCR-C14), checkpoint 4.4a.
     * Hanya tambah: tanpa `updated_at`, tanpa rute ubah/hapus (S-04), dan
     * seluruh kunci asing RESTRICT supaya baris riwayat tidak ikut hilang
     * (ADR-0007 D-07). Lapis ketiga -- penolakan di event model -- ada di
     * trait `AppendOnly`.
     *
     * `fiscal_year` diisi sejak awal, partisi ditunda (ADR-0007 D-02). Tahun
     * dihitung memakai zona WIB (Asia/Jakarta) secara eksplisit karena aplikasi
     * berjalan di UTC. `tenant_id` ada di tabel ini sendiri (ADR-0001) dan harus
     * sama dengan tenant aset. `note` wajib untuk perubahan manual (SCR-C16);
     * kolomnya dibiarkan boleh kosong karena sumber lain (audit, usulan vendor)
     * kelak mengisi keterangannya lewat `source_id`.
     *
     * Aset baru (finalisasi, impor) tidak menulis baris awal: linimasa dimulai
     * dari perubahan pertama.
     */
    public function up(): void
    {
        Schema::create('asset_status_histories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets')->restrictOnDelete();
            $table->foreignUuid('from_status_id')->constrained('master_statuses')->restrictOnDelete();
            $table->foreignUuid('to_status_id')->constrained('master_statuses')->restrictOnDelete();
            $table->string('source_type', 30);
            $table->uuid('source_id')->nullable();
            $table->text('note')->nullable();
            $table->unsignedSmallInteger('fiscal_year');
            $table->foreignUuid('changed_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'asset_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('asset_status_histories');
    }
};
