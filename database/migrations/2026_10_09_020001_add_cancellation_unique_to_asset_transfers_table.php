<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Penjaga tepat-sekali koreksi pemindahan (G-70, BR-143), checkpoint 5.2:
     * satu baris asal paling banyak dibatalkan oleh satu baris pembatalan.
     * NULL berulang diizinkan (baris biasa tidak membatalkan apa pun), jadi
     * hanya baris pembatalan yang tunduk pada keunikan ini. Lapis terakhir;
     * penjaga utama tetap kunci aset di `AssetMover::cancelTransfer()`.
     */
    public function up(): void
    {
        Schema::table('asset_transfers', function (Blueprint $table) {
            $table->unique('cancels_transfer_id', 'asset_transfers_cancels_transfer_id_unique');
        });

        // Sisa indeks biasa dari rollback sebelumnya menjadi mubazir; buang agar
        // naik-turun berulang tidak menumpuk indeks atau bentrok nama.
        if (Schema::hasIndex('asset_transfers', 'asset_transfers_cancels_transfer_id_index')) {
            Schema::table('asset_transfers', function (Blueprint $table) {
                $table->dropIndex('asset_transfers_cancels_transfer_id_index');
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * MySQL galat 1553 ("needed in a foreign key constraint") bila indeks
     * UNIQUE dibuang sementara kunci asing `cancels_transfer_id` tidak punya
     * indeks lain: indeks implisit kunci asing dibuang diam-diam ketika UNIQUE
     * dibuat. Maka indeks biasa dibuat lebih dulu, baru UNIQUE dibuang.
     */
    public function down(): void
    {
        if (! Schema::hasIndex('asset_transfers', 'asset_transfers_cancels_transfer_id_index')) {
            Schema::table('asset_transfers', function (Blueprint $table) {
                $table->index('cancels_transfer_id', 'asset_transfers_cancels_transfer_id_index');
            });
        }

        Schema::table('asset_transfers', function (Blueprint $table) {
            $table->dropUnique('asset_transfers_cancels_transfer_id_unique');
        });
    }
};
