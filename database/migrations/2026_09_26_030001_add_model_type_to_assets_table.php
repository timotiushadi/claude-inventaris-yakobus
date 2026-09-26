<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Tipe/model barang (mis. "Vivobook 14"), teks bebas dan boleh kosong.
     * Ditambahkan di checkpoint 4.2b atas keputusan pemilik proyek 26 September
     * 2026 supaya hasil baca invoice bisa menaruh merek, tipe, dan nomor seri
     * pada tempatnya (G-13 di ROADMAP §20B). Belum ada di PRD/MRD v9.5.
     */
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->string('model_type', 100)->nullable()->after('brand');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropColumn('model_type');
        });
    }
};
