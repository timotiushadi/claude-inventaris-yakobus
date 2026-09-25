<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Keputusan K-4 (24 September 2026, docs/ROADMAP.md §20A) -- akun yang
 * dibuat Admin lewat SCR-M02 diberi kata sandi sementara oleh Admin sendiri.
 * Kolom ini menandai akun yang wajib mengganti kata sandinya sebelum boleh
 * membuka layar lain (PRD-10 baris 8), dan dihapus otomatis begitu kata
 * sandi berhasil diganti lewat SCR-A05 (lihat SecurityController::update()).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('must_change_password')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('must_change_password');
        });
    }
};
