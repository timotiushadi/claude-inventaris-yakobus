<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Pekerjaan vendor per baris PO (ADR-0013 butir 14-19, checkpoint 6.8a, G-325): satu baris kerja per baris PO
     * (`vwi_item_unique`), dilanjutkan lintas sesi (G-202). `started_*` ditulis saat Mulai; `finished_*`, `work_note`,
     * `is_unrepairable`, `urgent_note` diisi SEKALI saat Selesai (model menjaganya lewat `unlocking()`). Semua kunci asing
     * RESTRICT. Indeks kunci asing dibuat EKSPLISIT sebelum kuncinya supaya nama indeks stabil di MySQL:
     * `vwi_item_unique` menjadi indeks FK `purchase_order_item_id`, `vwi_po_finished_idx` untuk `purchase_order_id`,
     * `vwi_tenant_asset_idx` untuk `tenant_id`, `vwi_asset_idx` untuk `asset_id`, `vwi_started_ws_idx`/`vwi_finished_ws_idx` untuk kedua sesi. Membuang UNIQUE atau indeks FK itu belakangan WAJIB memakai pola
     * `2026_10_09_020001` (MySQL galat 1553: indeks implisit kunci asing ikut dibuang saat UNIQUE dibuat/dibuang).
     * Kunci asing `purchase_order_items.purchase_order_id` CASCADE tidak bentrok: baris kerja hanya ada pada PO Terbit+
     * yang barisnya beku, dan RESTRICT di sini menahan penghapusan.
     */
    public function up(): void
    {
        Schema::create('vendor_work_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('purchase_order_id');
            $table->uuid('purchase_order_item_id');
            $table->uuid('asset_id');
            $table->timestamp('started_at');
            $table->uuid('started_work_session_id');
            $table->timestamp('finished_at')->nullable();
            $table->uuid('finished_work_session_id')->nullable();
            $table->text('work_note')->nullable();
            $table->boolean('is_unrepairable')->default(false);
            $table->text('urgent_note')->nullable();
            $table->timestamps();

            $table->unique('purchase_order_item_id', 'vwi_item_unique');
            $table->index(['purchase_order_id', 'finished_at'], 'vwi_po_finished_idx');
            $table->index(['tenant_id', 'asset_id'], 'vwi_tenant_asset_idx');
            $table->index('asset_id', 'vwi_asset_idx');
            $table->index('started_work_session_id', 'vwi_started_ws_idx');
            $table->index('finished_work_session_id', 'vwi_finished_ws_idx');

            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('purchase_order_id')->references('id')->on('purchase_orders')->restrictOnDelete();
            $table->foreign('purchase_order_item_id')->references('id')->on('purchase_order_items')->restrictOnDelete();
            $table->foreign('asset_id')->references('id')->on('assets')->restrictOnDelete();
            $table->foreign('started_work_session_id')->references('id')->on('work_sessions')->restrictOnDelete();
            $table->foreign('finished_work_session_id')->references('id')->on('work_sessions')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vendor_work_items');
    }
};
