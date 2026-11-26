<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Draft Konfirmasi PO (FR-14, PRD-07, checkpoint 6.11a, G-343): TERBIT tercatat (`confirmation_issued_at`,
     * `confirmation_issued_by`, `confirmation_me_name` = nama petugas M&E yang diketik, maks 100) lalu scan ber-TTD
     * (`confirmation_scan_path`) yang membuat PO Ditutup. Keempat kolom diisi SEKALI dan hanya oleh
     * `PurchaseOrderLifecycle` di dalam `PurchaseOrder::unlocking()`; tidak ada pengisian mundur (PO yang ada belum Selesai).
     * Jalur berkas bukan kunci pencarian: TANPA indeks dan TANPA UNIQUE (galat MySQL 1553 tidak berlaku). Kunci asing
     * `po_confirmation_issued_by_foreign` RESTRICT: pengguna penerbit tidak dapat dihapus selagi dirujuk.
     */
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->timestamp('confirmation_issued_at')->nullable()->after('signed_scan_path');
            $table->char('confirmation_issued_by', 36)->nullable()->after('confirmation_issued_at');
            $table->string('confirmation_me_name', 100)->nullable()->after('confirmation_issued_by');
            $table->string('confirmation_scan_path', 255)->nullable()->after('confirmation_me_name');

            $table->foreign('confirmation_issued_by', 'po_confirmation_issued_by_foreign')->references('id')->on('users')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Kunci asing dibuang DULU (MySQL: menurut nama eksplisit; SQLite tidak mendukung pembuangan menurut nama, jadi menurut
        // kolom), baru kolomnya.
        Schema::table('purchase_orders', function (Blueprint $table) {
            DB::getDriverName() === 'mysql'
                ? $table->dropForeign('po_confirmation_issued_by_foreign')
                : $table->dropForeign(['confirmation_issued_by']);
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn(['confirmation_issued_at', 'confirmation_issued_by', 'confirmation_me_name', 'confirmation_scan_path']);
        });
    }
};
