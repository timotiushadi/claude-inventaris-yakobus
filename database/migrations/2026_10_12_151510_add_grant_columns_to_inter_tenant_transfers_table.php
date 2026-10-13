<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Hibah Antar Tenant sisi asal (BR-154, BR-175, ADR-0012, G-94, G-171 dst.),
     * checkpoint 5.6a. Menambah pada Buku Perpindahan:
     *
     * - `ba_number` (string 100), `ba_status` (string 10: `draft`|`final`),
     *   `document_path` (string 255), `cancel_reason` (teks). Semua kosong untuk Pinjam.
     *   Tanpa kolom tanggal BA: tanggal BA = tanggal langkah Ditutup di Asal.
     * - `open_grant_asset_id`: kolom TURUNAN (virtual) berisi `from_asset_id` hanya
     *   selama hibah masih aktif (bukan `selesai`, bukan `dibatalkan`); UNIQUE-nya
     *   menjamin satu aset paling banyak satu hibah aktif (lapis terakhir; penjaga
     *   utama kunci aset di penulis hibah). NULL berulang diizinkan: baris Pinjam dan
     *   hibah yang sudah berakhir tidak tunduk padanya. Pola `asset_loans.open_asset_id`.
     *   Kolom turunan tidak boleh ditulis, jadi tidak masuk `$fillable` maupun pabrik.
     * - UNIQUE `to_asset_id`: satu aset baru di tujuan paling banyak lahir dari satu
     *   catatan Buku. NULL berulang diizinkan.
     *
     * Indeks diberi nama eksplisit pendek (batas 64 karakter MySQL).
     */
    public function up(): void
    {
        Schema::table('inter_tenant_transfers', function (Blueprint $table) {
            $table->string('ba_number', 100)->nullable()->after('note');
            $table->string('ba_status', 10)->nullable()->after('ba_number');
            $table->string('document_path', 255)->nullable()->after('ba_status');
            $table->text('cancel_reason')->nullable()->after('document_path');
        });

        Schema::table('inter_tenant_transfers', function (Blueprint $table) {
            $table->uuid('open_grant_asset_id')->nullable()->virtualAs(
                "case when type = 'hibah' and status not in ('selesai', 'dibatalkan') then from_asset_id end",
            );
            $table->unique('open_grant_asset_id', 'itt_open_grant_asset_unique');
            $table->unique('to_asset_id', 'itt_to_asset_id_unique');
        });

        // Sisa indeks biasa dari rollback sebelumnya menjadi mubazir setelah UNIQUE ada.
        if (Schema::hasIndex('inter_tenant_transfers', 'itt_to_asset_id_index')) {
            Schema::table('inter_tenant_transfers', function (Blueprint $table) {
                $table->dropIndex('itt_to_asset_id_index');
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * MySQL galat 1553 ("needed in a foreign key constraint") bila UNIQUE `to_asset_id`
     * dibuang sementara kunci asing `to_asset_id` tidak punya indeks lain (indeks implisit
     * kunci asing ikut dibuang saat UNIQUE dibuat). Maka indeks biasa dibuat lebih dulu.
     */
    public function down(): void
    {
        if (! Schema::hasIndex('inter_tenant_transfers', 'itt_to_asset_id_index')) {
            Schema::table('inter_tenant_transfers', function (Blueprint $table) {
                $table->index('to_asset_id', 'itt_to_asset_id_index');
            });
        }

        Schema::table('inter_tenant_transfers', function (Blueprint $table) {
            $table->dropUnique('itt_to_asset_id_unique');
            $table->dropUnique('itt_open_grant_asset_unique');
        });

        Schema::table('inter_tenant_transfers', function (Blueprint $table) {
            $table->dropColumn('open_grant_asset_id');
        });

        Schema::table('inter_tenant_transfers', function (Blueprint $table) {
            $table->dropColumn(['ba_number', 'ba_status', 'document_path', 'cancel_reason']);
        });
    }
};
