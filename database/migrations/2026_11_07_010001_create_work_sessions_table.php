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
     * Sesi Kerja Vendor (ADR-0013, G-198..G-202, checkpoint 6.7a). Token melekat pada sesi, bukan PO (C39): hanya
     * sidik SHA-256 heksadesimal huruf kecil (`token_hash`, CHAR(64), UNIQUE) yang disimpan, tidak pernah teksnya.
     * Di MySQL kolom itu `utf8mb4_bin` (peka huruf besar/kecil; SQLite tidak mengenal kolasi itu dan sudah peka
     * huruf pada perbandingan biasa). "Dibuka" = `created_at`. TIDAK ada `token_expires_at` dan `last_activity_at`
     * (Q6, Q7): batas 60 hari dihitung saat dibaca dari `first_work_at` atau `created_at`.
     *
     * `open_purchase_order_id` adalah slot "satu sesi terbuka per PO" (G-202): terisi id PO selama sesi terbuka,
     * NULL sesudah ditutup; UNIQUE menerima banyak NULL tetapi menolak nilai ganda. SENGAJA tanpa kunci asing (pola
     * `active_asset_id`): sisipan anak ber-FK memasang kunci bersama pada induk. Tanpa CHECK constraint; invarian
     * (`closed_at` NULL <=> slot terisi) dijaga model dan penulis. `closed_by` terisi untuk `petugas` dan
     * `po_dibatalkan` (Q-1 = A), kosong untuk `otomatis` dan `dikirim`. Semua kunci asing RESTRICT.
     */
    public function up(): void
    {
        Schema::create('work_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('purchase_order_id')->constrained('purchase_orders')->restrictOnDelete();
            $table->string('spk_number', 100);
            $table->date('session_date')->nullable();

            $hash = $table->char('token_hash', 64);

            if (DB::getDriverName() === 'mysql') {
                $hash->collation('utf8mb4_bin');
            }

            $table->timestamp('token_issued_at');
            $table->foreignUuid('token_issued_by')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('opened_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('first_work_at')->nullable();
            $table->char('open_purchase_order_id', 36)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('closed_reason', 20)->nullable();
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique('token_hash', 'ws_token_hash_unique');
            $table->unique('open_purchase_order_id', 'ws_open_po_unique');
            $table->index(['purchase_order_id', 'created_at'], 'ws_po_created_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('work_sessions');
    }
};
