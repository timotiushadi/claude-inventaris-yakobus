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
     * Hibah Antar Tenant sisi tujuan (ADR-0012 butir 2, G-81), checkpoint 5.6b:
     * `assets.acquisition_source` berubah dari ENUM('pembelian','donasi') menjadi
     * string(30) supaya nilai `hibah_antar_tenant` dapat disimpan. Daftar nilai
     * sahnya sekarang dijaga enum PHP `App\Enums\AcquisitionSource` (daftar tetap yang
     * mengikuti aturan, keputusan 3.3a-G), bukan tipe kolom. Nilai lama ('pembelian',
     * 'donasi') tetap utuh; kolom tetap NOT NULL tanpa nilai bawaan.
     *
     * `->change()` dipakai untuk kedua driver: MySQL menerbitkan `MODIFY`, SQLite
     * membangun ulang tabel (hasil percobaan dan pengujiannya ada di
     * ROADMAP §20C, tabel G).
     */
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->string('acquisition_source', 30)->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * DITOLAK bila masih ada aset `hibah_antar_tenant`: ENUM lama tidak memuat nilainya,
     * dan membuangnya diam-diam berarti kehilangan data (MySQL strict menolak, SQLite
     * menyimpan nilai yang tidak sah). Selesaikan atau pindahkan asetnya lebih dulu.
     */
    public function down(): void
    {
        $hibah = DB::table('assets')->where('acquisition_source', 'hibah_antar_tenant')->count();

        if ($hibah > 0) {
            throw new RuntimeException(
                "Rollback ditolak: masih ada {$hibah} aset bersumber 'hibah_antar_tenant' yang tidak muat di ENUM lama (pembelian|donasi). "
                .'Data tidak boleh hilang diam-diam; tangani asetnya lebih dulu.'
            );
        }

        Schema::table('assets', function (Blueprint $table) {
            $table->enum('acquisition_source', ['pembelian', 'donasi'])->change();
        });
    }
};
