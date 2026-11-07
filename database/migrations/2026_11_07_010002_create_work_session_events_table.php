<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Jejak Sesi Kerja Vendor, hanya-tambah (ADR-0013 butir 15, DA-13-10, checkpoint 6.7a): hanya `created_at`.
     * `type`: opened, link_reissued, signed_in (ditulis 6.7b), closed. `ip_hash` = HMAC-SHA256 kunci aplikasi,
     * bukan IP mentah. TANPA kolom token. Kunci asing RESTRICT: riwayat tidak hilang bersama sesi atau pengguna.
     */
    public function up(): void
    {
        Schema::create('work_session_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('work_session_id')->constrained('work_sessions')->restrictOnDelete();
            $table->string('type', 30);
            $table->string('closed_reason', 20)->nullable();
            $table->foreignUuid('actor_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->char('ip_hash', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['work_session_id', 'created_at'], 'wse_session_created_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('work_session_events');
    }
};
