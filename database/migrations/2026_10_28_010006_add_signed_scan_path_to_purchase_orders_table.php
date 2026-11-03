<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Jalur berkas PO bertanda tangan (FR-13, ST-P5, G-196, DA-2), checkpoint 6.6a. Terisi SEKALI saat PO
     * Terbit (unggahan scan ber-TTD) dan tidak pernah diganti (koreksi = Batalkan PO + Draft baru). Hanya
     * `PurchaseOrderLifecycle` yang menulisnya, di dalam `PurchaseOrder::unlocking()`. Jalur bukan kunci
     * pencarian: TANPA indeks dan TANPA UNIQUE (peringatan galat 1553 tidak berlaku). Data lama: PO yang
     * ada masih Draft, jadi kolom null tanpa pengisian mundur. `->after('offer_path')` hanya INSTANT di MySQL >= 8.0.29
     * (CI memakai 8.4); di versi lebih lama MySQL membangun ulang tabel, wajar untuk tabel sekecil ini.
     */
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->string('signed_scan_path', 255)->nullable()->after('offer_path');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn('signed_scan_path');
        });
    }
};
