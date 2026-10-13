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
     * Draft penerima hibah antar tenant (ADR-0012, G-171, checkpoint 5.6b): menandai draft yang
     * lahir dari tombol Terima (`InterTenantGrantReceiver`) dan menautkannya ke catatan Buku asalnya.
     * Kolom terstruktur, BUKAN isi `payload`: payload ditimpa isian wizard pada tiap simpan, sedangkan
     * penanda hibah tidak boleh bisa diubah petugas. Tanpa kunci asing (sepola `to_draft_id`, G-155;
     * Buku tidak pernah dihapus, dan kunci asing + UNIQUE membuat `down()` terbentur galat 1553).
     *
     * UNIQUE (NULL berulang diizinkan untuk draft biasa): satu catatan Buku paling banyak satu draft
     * penerima. Lapis terakhir; penjaga utama kunci baris Buku di penerima.
     */
    public function up(): void
    {
        Schema::table('asset_drafts', function (Blueprint $table) {
            $table->uuid('grant_transfer_id')->nullable()->after('master_item_id');
            $table->unique('grant_transfer_id', 'asset_drafts_grant_transfer_unique');
        });
    }

    /**
     * Reverse the migrations.
     *
     * Draft penerima yang masih terbuka dibuang bersama kolomnya: draft adalah kerja yang belum
     * final dan Buku tetap Ditutup di Asal (penerima dapat menekan Terima lagi setelah migrasi
     * dimajukan kembali). `to_draft_id` di Buku dibersihkan supaya tidak tertahan selamanya.
     */
    public function down(): void
    {
        $ids = DB::table('asset_drafts')->whereNotNull('grant_transfer_id')->pluck('grant_transfer_id');

        if ($ids->isNotEmpty()) {
            DB::table('inter_tenant_transfers')->whereIn('id', $ids)->update(['to_draft_id' => null]);
            DB::table('asset_drafts')->whereNotNull('grant_transfer_id')->delete();
        }

        Schema::table('asset_drafts', function (Blueprint $table) {
            $table->dropUnique('asset_drafts_grant_transfer_unique');
        });

        Schema::table('asset_drafts', function (Blueprint $table) {
            $table->dropColumn('grant_transfer_id');
        });
    }
};
