<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Foto pekerjaan vendor, hanya-tambah (ADR-0013 butir 14-19, checkpoint 6.8a, Q-6.8-2): maksimal 10 foto sebelum dan
     * 10 sesudah per baris kerja, tanpa hapus atau ganti. Hanya `created_at`. `path` di disk privat
     * `inventory.vendor_photo_disk`; `byte_size` ukuran berkas hasil encode ulang. Kunci asing RESTRICT; indeks kunci
     * asing dibuat eksplisit sebelum kuncinya (`vwp_item_kind_idx` untuk `vendor_work_item_id`, `vwp_ws_idx` untuk
     * `work_session_id`, `vwp_tenant_idx` untuk `tenant_id`; tidak ada indeks implisit MySQL).
     */
    public function up(): void
    {
        Schema::create('vendor_work_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('vendor_work_item_id');
            $table->uuid('work_session_id');
            $table->string('kind', 10);
            $table->string('path', 255);
            $table->unsignedInteger('byte_size');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['vendor_work_item_id', 'kind'], 'vwp_item_kind_idx');
            $table->index('work_session_id', 'vwp_ws_idx');
            $table->index('tenant_id', 'vwp_tenant_idx');

            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('vendor_work_item_id')->references('id')->on('vendor_work_items')->restrictOnDelete();
            $table->foreign('work_session_id')->references('id')->on('work_sessions')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vendor_work_photos');
    }
};
