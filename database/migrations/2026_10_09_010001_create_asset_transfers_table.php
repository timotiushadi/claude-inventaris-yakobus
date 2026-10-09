<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Riwayat pemindahan aset permanen (BR-130, BR-142, BR-143, DD-28),
     * checkpoint 5.1a. Hanya tambah: tanpa `updated_at`, tanpa rute ubah/hapus
     * (BR-20, S-04), dan seluruh kunci asing RESTRICT supaya baris riwayat
     * tidak ikut hilang (ADR-0007 D-07). Lapis ketiga -- penolakan di event
     * model -- ada di trait `AppendOnly`.
     *
     * Menyimpang dari DD-28 (G-78): `kind` (permanen|massal) menggantikan
     * `transfer_type` (permanen|sementara), karena bentuk sementara adalah
     * Peminjaman dan hidup di `asset_loans`. `transfer_batch_id` mengelompokkan
     * baris satu proses massal (5.3); sengaja tanpa kunci asing dan indeks.
     *
     * `stock_opname_period_id` TANPA kunci asing sampai tabel
     * `stock_opname_periods` lahir di Fase 7 (G-71). `cancels_transfer_id` boleh
     * kosong; UNIQUE-nya (penjaga tepat-sekali koreksi, G-70) ditambahkan di
     * checkpoint 5.2, bukan sekarang. Nama indeks dan kunci asing otomatis
     * semuanya di bawah 64 karakter (batas MySQL).
     */
    public function up(): void
    {
        Schema::create('asset_transfers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets')->restrictOnDelete();
            $table->foreignUuid('from_location_id')->constrained('locations')->restrictOnDelete();
            $table->foreignUuid('to_location_id')->constrained('locations')->restrictOnDelete();
            $table->foreignUuid('master_transfer_reason_id')->constrained('master_transfer_reasons')->restrictOnDelete();
            $table->string('kind', 20);
            $table->uuid('transfer_batch_id')->nullable();
            $table->boolean('during_audit_period')->default(false);
            $table->uuid('stock_opname_period_id')->nullable();
            $table->boolean('is_cancellation')->default(false);
            $table->foreignUuid('cancels_transfer_id')->nullable()->constrained('asset_transfers')->restrictOnDelete();
            $table->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'asset_id', 'created_at']);
            $table->index(['tenant_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('asset_transfers');
    }
};
