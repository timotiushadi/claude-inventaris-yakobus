<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Jejak perubahan status PO, hanya-tambah (BR-20, S-04, keputusan K-6), checkpoint 6.5a:
     * hanya `created_at`. `from_status` null pada event pertama (null -> draft). `note` memuat
     * alasan batal (6.6). `work_session_id` TANPA kunci asing sampai tabel sesi kerja lahir di
     * 6.7 (pola `stock_opname_period_id`, G-71). Kunci asing RESTRICT: riwayat tidak hilang
     * bersama PO.
     */
    public function up(): void
    {
        Schema::create('purchase_order_status_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('purchase_order_id')->constrained('purchase_orders')->restrictOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->text('note')->nullable();
            $table->foreignUuid('actor_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->uuid('work_session_id')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['purchase_order_id', 'created_at'], 'pose_po_created_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_order_status_events');
    }
};
