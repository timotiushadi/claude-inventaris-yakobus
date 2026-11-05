<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Perihal dan Rencana Pengerjaan lembar PO (FR-13, keputusan pemilik Q-2/Q-3), checkpoint 6.6c. Hanya
     * `PurchaseOrderWriter` yang menulisnya; beku sejak Terbit (G-195) karena TIDAK masuk
     * `PurchaseOrder::UNLOCKABLE_COLUMNS`. Wajib di form dan penulis, tetapi kolom database tetap nullable:
     * PO yang sudah ada tetap sah (lembar menampilkan "—"). Bukan kunci pencarian: TANPA indeks dan TANPA
     * UNIQUE (peringatan galat 1553 tidak berlaku). `->after()` hanya INSTANT di MySQL >= 8.0.29 (CI memakai
     * 8.4); di versi lebih lama MySQL membangun ulang tabel, wajar untuk tabel sekecil ini.
     */
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->string('subject', 150)->nullable()->after('po_type');
            $table->date('planned_start_date')->nullable()->after('subject');
            $table->date('planned_end_date')->nullable()->after('planned_start_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn(['subject', 'planned_start_date', 'planned_end_date']);
        });
    }
};
