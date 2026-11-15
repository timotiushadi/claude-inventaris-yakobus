<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Daftar Tindak Lanjut (BR-45, FR-15, UF-10, checkpoint 6.9a): Setujui DAN Tolak sebuah usulan status vendor masing-masing
     * menerbitkan SATU baris (UNIQUE `fui_proposal_unique`). Asal baris (disetujui/ditolak) DITURUNKAN dari `decision` usulan,
     * tidak disalin (DA-6.9-6). Kolom penutupan dibuat sekarang tanpa penulis sampai 6.10 (`FollowUpCloser`). Semua kunci asing
     * RESTRICT. `fui_proposal_unique` menopang kunci asing `vendor_status_proposal_id`: membuangnya sendirian di MySQL galat 1553
     * (buat indeks biasa dulu, pola `2026_10_09_020001`); `down()` memakai `dropIfExists` sehingga tidak terkena.
     */
    public function up(): void
    {
        Schema::create('follow_up_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('vendor_status_proposal_id');
            $table->uuid('asset_id');
            $table->string('status', 20)->default('terbuka');
            $table->uuid('closed_by')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->text('closed_note')->nullable();
            $table->timestamps();

            $table->unique('vendor_status_proposal_id', 'fui_proposal_unique');
            $table->index(['tenant_id', 'status', 'created_at'], 'fui_tenant_status_idx');
            $table->index('asset_id', 'fui_asset_idx');
            $table->index('closed_by', 'fui_closed_by_idx');

            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('vendor_status_proposal_id')->references('id')->on('vendor_status_proposals')->restrictOnDelete();
            $table->foreign('asset_id')->references('id')->on('assets')->restrictOnDelete();
            $table->foreign('closed_by')->references('id')->on('users')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('follow_up_items');
    }
};
