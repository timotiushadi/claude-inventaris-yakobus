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
     * Pembayaran PO (FR-13, G-196, Q-G6, Q-G7, checkpoint 6.11c): tabel HANYA-TAMBAH dengan dua jenis baris. PEMBAYARAN = `paid_on`
     * dan `amount` terisi (> 0), `voids_payment_id` kosong, `invoice_path` opsional. PEMBATALAN = `voids_payment_id` menunjuk baris
     * pembayaran asal, `note` (alasan) wajib, `paid_on`/`amount`/`invoice_path` kosong (nominal dibaca dari baris asal supaya
     * penjumlahan hanya memakai bilangan positif). Bentuk kedua jenis dijaga hook `creating` model dan penulis, TANPA CHECK constraint.
     * Status pembayaran tidak disimpan (G-196: dihitung). UNIQUE `pop_voids_unique` menahan dua pembatalan atas baris yang sama;
     * semua kunci asing RESTRICT dan bernama eksplisit. `pop_voids_unique` menopang kunci asing `pop_voids_foreign`: membuang
     * indeksnya SENDIRIAN di MySQL galat 1553. `down()` membuang kunci asing lebih dulu lalu tabelnya (defensif; `dropIfExists` sendiri tidak
     * terkena 1553, G-347 b).
     */
    public function up(): void
    {
        Schema::create('purchase_order_payments', function (Blueprint $table) {
            $table->char('id', 36)->primary();
            $table->char('tenant_id', 36);
            $table->char('purchase_order_id', 36);
            $table->char('voids_payment_id', 36)->nullable();
            $table->date('paid_on')->nullable();
            $table->decimal('amount', 18, 2)->nullable();
            $table->string('invoice_path', 255)->nullable();
            $table->text('note')->nullable();
            $table->char('created_by', 36);
            $table->timestamp('created_at')->nullable();

            $table->unique('voids_payment_id', 'pop_voids_unique');
            $table->index(['purchase_order_id', 'created_at'], 'pop_order_created_idx');
            $table->index('tenant_id', 'pop_tenant_idx');

            $table->foreign('tenant_id', 'pop_tenant_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('purchase_order_id', 'pop_order_foreign')->references('id')->on('purchase_orders')->restrictOnDelete();
            $table->foreign('voids_payment_id', 'pop_voids_foreign')->references('id')->on('purchase_order_payments')->restrictOnDelete();
            $table->foreign('created_by', 'pop_created_by_foreign')->references('id')->on('users')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // MySQL: semua kunci asing dibuang DULU menurut nama (defensif; `dropIfExists` tidak terkena 1553). SQLite tidak
        // mendukung pembuangan menurut nama dan tidak terkena galat itu; tabelnya langsung dibuang.
        if (DB::getDriverName() === 'mysql') {
            Schema::table('purchase_order_payments', function (Blueprint $table) {
                $table->dropForeign('pop_voids_foreign');
                $table->dropForeign('pop_created_by_foreign');
                $table->dropForeign('pop_order_foreign');
                $table->dropForeign('pop_tenant_foreign');
            });
        }

        Schema::dropIfExists('purchase_order_payments');
    }
};
