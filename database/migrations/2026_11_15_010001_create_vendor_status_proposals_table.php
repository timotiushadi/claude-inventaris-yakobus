<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Usulan perubahan status oleh vendor (ADR-0013 butir 14-19, BR-43, FR-15, checkpoint 6.9a, DA-6.9-n). Status aset TIDAK
     * berubah saat diusulkan; petugas memutuskan (Setujui/Tolak) di 6.9b. Semua kunci asing RESTRICT. `pending_asset_id` adalah
     * SLOT satu usulan menunggu per aset: sama dengan `asset_id` selama `decision = menunggu`, NULL sesudahnya; sengaja TANPA
     * kunci asing (UNIQUE `vsp_pending_asset_unique` hanya menahan dua usulan menunggu untuk aset yang sama; NULL berulang
     * diizinkan). `from_status_id` = status aset saat diusulkan (dibaca dari aset terkunci, DA-6.9-7).
     *
     * Indeks kunci asing dibuat EKSPLISIT sebelum kuncinya supaya nama indeks stabil di MySQL (pola `2026_11_11_010001`). Membuang
     * indeks yang menopang kunci asing belakangan WAJIB memakai pola `2026_10_09_020001` (MySQL galat 1553); `down()` memakai
     * `dropIfExists` sehingga tidak terkena.
     */
    public function up(): void
    {
        Schema::create('vendor_status_proposals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('purchase_order_id');
            $table->uuid('purchase_order_item_id');
            $table->uuid('vendor_work_item_id');
            $table->uuid('asset_id');
            $table->uuid('work_session_id');
            $table->uuid('from_status_id');
            $table->uuid('proposed_status_id');
            $table->text('vendor_note')->nullable();
            $table->string('decision', 20)->default('menunggu');
            $table->char('pending_asset_id', 36)->nullable();
            $table->uuid('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();

            $table->unique('pending_asset_id', 'vsp_pending_asset_unique');
            $table->index(['tenant_id', 'decision', 'created_at'], 'vsp_tenant_decision_idx');
            $table->index(['purchase_order_id', 'created_at'], 'vsp_po_created_idx');
            $table->index('purchase_order_item_id', 'vsp_item_idx');
            $table->index(['vendor_work_item_id', 'created_at'], 'vsp_work_item_idx');
            $table->index('asset_id', 'vsp_asset_idx');
            $table->index('work_session_id', 'vsp_ws_idx');
            $table->index('from_status_id', 'vsp_from_status_idx');
            $table->index('proposed_status_id', 'vsp_proposed_status_idx');
            $table->index('decided_by', 'vsp_decided_by_idx');

            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('purchase_order_id')->references('id')->on('purchase_orders')->restrictOnDelete();
            $table->foreign('purchase_order_item_id')->references('id')->on('purchase_order_items')->restrictOnDelete();
            $table->foreign('vendor_work_item_id')->references('id')->on('vendor_work_items')->restrictOnDelete();
            $table->foreign('asset_id')->references('id')->on('assets')->restrictOnDelete();
            $table->foreign('work_session_id')->references('id')->on('work_sessions')->restrictOnDelete();
            $table->foreign('from_status_id')->references('id')->on('master_statuses')->restrictOnDelete();
            $table->foreign('proposed_status_id')->references('id')->on('master_statuses')->restrictOnDelete();
            $table->foreign('decided_by')->references('id')->on('users')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vendor_status_proposals');
    }
};
