<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Penanda penolakan OTOMATIS usulan status vendor (checkpoint 6.9b-1, keputusan pemilik 15-16 November 2026, BR-45, FR-15):
     * `po_dibatalkan` (PO dibatalkan; `po_ditutup` disiapkan untuk 6.11) atau NULL (usulan diputuskan petugas, atau belum
     * diputuskan). Kolom `decision` hanya `menunggu|disetujui|ditolak`, jadi layar tidak dapat membedakan "ditolak otomatis"
     * tanpa penanda ini. Terisi hanya bersama `decision = ditolak` dan sekali (dijaga model). Tanpa indeks dan tanpa kunci asing;
     * baris lama (belum ada penulis usulan sebelum 6.9a) tidak perlu diisi ulang.
     */
    public function up(): void
    {
        Schema::table('vendor_status_proposals', function (Blueprint $table) {
            $table->string('auto_rejection', 20)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('vendor_status_proposals', function (Blueprint $table) {
            $table->dropColumn('auto_rejection');
        });
    }
};
