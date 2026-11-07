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
     * Kunci asing `purchase_order_status_events.work_session_id` -> `work_sessions` (ADR-0013 butir 15, checkpoint
     * 6.7a): kolom sudah ada sejak 6.5a tanpa kunci asing karena tabel sesi belum lahir. Indeks dibuat eksplisit
     * lebih dulu supaya `down()` bisa membuang kunci asing tanpa menyeret indeks implisit.
     */
    public function up(): void
    {
        Schema::table('purchase_order_status_events', function (Blueprint $table) {
            $table->index('work_session_id', 'pose_work_session_idx');
            $table->foreign('work_session_id')->references('id')->on('work_sessions')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     *
     * Kunci asing dibuang DULU, baru indeksnya: urutan terbalik memicu galat MySQL 1553 (indeks dipakai kunci asing).
     */
    public function down(): void
    {
        // Menggulung kunci asing tanpa menyentuh data akan memutus jejak pelaku vendor (ADR-0013 butir 15). Kolom TIDAK
        // dikosongkan otomatis: tolak dan biarkan skema utuh sampai pemilik data memutuskan.
        if (Schema::hasColumn('purchase_order_status_events', 'work_session_id')
            && DB::table('purchase_order_status_events')->whereNotNull('work_session_id')->exists()) {
            throw new RuntimeException('Rollback ditolak: purchase_order_status_events.work_session_id sudah terisi (pelaku vendor); menggulung tabel sesi kerja akan memutus jejak itu. Kosongkan kolom secara sadar lebih dulu bila memang dikehendaki.');
        }

        Schema::table('purchase_order_status_events', function (Blueprint $table) {
            $table->dropForeign(['work_session_id']);
        });

        Schema::table('purchase_order_status_events', function (Blueprint $table) {
            $table->dropIndex('pose_work_session_idx');
        });
    }
};
