<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Berkas invoice per aset (BR-116 "file invoice disalin ke tiap aset hasil
     * invoice tsb"; checkpoint 4.2b, keputusan G-7 25 September 2026). Jalur
     * relatif pada disk privat `local` (bukan `public`): invoice memuat nama
     * pemasok dan nominal. Pola sama `purchase_orders.invoice_path`. Kosong
     * untuk aset tanpa invoice (donasi, atau dicatat tanpa unggahan).
     */
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->string('invoice_path')->nullable()->after('invoice_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropColumn('invoice_path');
        });
    }
};
