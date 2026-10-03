<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Menambah `source_id` pada riwayat Item Anak, checkpoint 4.5b. Untuk baris
     * Tipe B kelak menunjuk transaksi pemicu perubahan status (penghapusan J06,
     * Fase 8), sama dengan `asset_status_histories.source_id`. Perubahan manual
     * mengisinya null. Sengaja tanpa kunci asing dan tanpa indeks: sumbernya
     * beragam tabel dan kolom ini hanya dibaca bersama barisnya.
     */
    public function up(): void
    {
        Schema::table('asset_child_item_histories', function (Blueprint $table) {
            $table->uuid('source_id')->nullable()->after('source_type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('asset_child_item_histories', function (Blueprint $table) {
            $table->dropColumn('source_id');
        });
    }
};
