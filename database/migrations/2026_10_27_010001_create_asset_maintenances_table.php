<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Catatan Pemeliharaan Internal (FR-12 Jalur A, BR-06, BR-49, BR-54), checkpoint 6.3a:
     * tabel hanya-tambah (`AppendOnly`), jadi hanya `created_at` tanpa `updated_at`.
     * Jenis Pekerjaan wajib (BR-06). `maintenance_date` adalah kolom baru (keputusan
     * pemilik K5, menyimpang dari DD-35 yang tidak memuat tanggal kerja). Foto sebelum
     * dan sesudah opsional, disimpan di disk privat (K7). Tanpa kolom jalur vendor
     * (K6: menyusul di 6.7/6.8), tanpa `fiscal_year`, tanpa UNIQUE. Biaya opsional.
     * Semua kunci asing RESTRICT (ADR-0007 D-07); `tenant_id` harus sama dengan tenant
     * aset (ADR-0001) dan dijaga di event `creating` model.
     */
    public function up(): void
    {
        Schema::create('asset_maintenances', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets')->restrictOnDelete();
            $table->foreignUuid('master_work_type_id')->constrained('master_work_types')->restrictOnDelete();

            $table->date('maintenance_date');
            $table->decimal('cost', 18, 2)->nullable();
            $table->text('condition_note')->nullable();
            $table->string('photo_before_path')->nullable();
            $table->string('photo_after_path')->nullable();

            $table->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'asset_id', 'maintenance_date'], 'am_tenant_asset_date_idx');
            $table->index(['tenant_id', 'master_work_type_id'], 'am_tenant_work_type_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('asset_maintenances');
    }
};
