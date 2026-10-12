<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Buku Perpindahan Antar Tenant (BR-175, DD-50, ADR-0012), checkpoint 5.5a.
     * Tabel transaksi DUA SISI: satu baris menyangkut tenant asal dan tenant tujuan,
     * dan hanya terlihat oleh keduanya lewat `TransferLedgerSideScope`. Ruangan
     * disimpan sebagai TEKS cuplikan saat kejadian (bukan kunci asing) supaya jejak
     * resmi tidak ikut berubah bila ruangan diganti nama atau dibuang.
     *
     * - `status` dan `type` string, bukan ENUM database (daftar tetapnya enum PHP).
     *   "Tertahan" tidak disimpan; ia tampilan turunan (G-157).
     * - `to_draft_id` SENGAJA tanpa kunci asing, hanya indeks biasa (G-155):
     *   `AssetFinalizer` menghapus permanen baris draft saat finalisasi.
     * - `asset_loan_id` UNIQUE: satu peminjaman paling banyak satu baris Buku
     *   (lapis terakhir pencegah ganda; NULL berulang boleh untuk hibah).
     * - Seluruh kunci asing RESTRICT (ADR-0007 D-07).
     * - `from_tenant_id <> to_tenant_id` TIDAK memakai CHECK database: Blueprint tak
     *   punya CHECK dan SQLite tidak dapat menambahkannya lewat ALTER, sehingga CHECK
     *   hanya akan ada di MySQL. Ditegakkan di model (event `creating`), lihat
     *   `InterTenantTransfer` dan catatan checkpoint 5.5a.
     * - Nama indeks dipendekkan eksplisit karena nama otomatisnya mendekati batas
     *   64 karakter MySQL.
     */
    public function up(): void
    {
        Schema::create('inter_tenant_transfers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('transfer_number', 30)->unique();
            $table->string('type', 20);
            $table->string('status', 30);
            $table->foreignUuid('from_tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('to_tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('from_asset_id')->constrained('assets')->restrictOnDelete();
            $table->foreignUuid('to_asset_id')->nullable()->constrained('assets')->restrictOnDelete();
            $table->uuid('to_draft_id')->nullable();
            $table->foreignUuid('asset_loan_id')->nullable()->unique('itt_asset_loan_id_unique')
                ->constrained('asset_loans')->restrictOnDelete();
            $table->string('from_asset_number', 24);
            $table->string('to_asset_number', 24)->nullable();
            $table->string('from_room_text', 150);
            $table->string('to_room_text', 150)->nullable();
            $table->string('item_description', 255);
            $table->text('note')->nullable();
            $table->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('backfilled_at')->nullable();
            $table->timestamps();

            $table->index(['from_tenant_id', 'created_at'], 'itt_from_tenant_created_index');
            $table->index(['to_tenant_id', 'created_at'], 'itt_to_tenant_created_index');
            $table->index(['from_tenant_id', 'status'], 'itt_from_tenant_status_index');
            $table->index(['to_tenant_id', 'status'], 'itt_to_tenant_status_index');
            $table->index('to_draft_id', 'itt_to_draft_id_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inter_tenant_transfers');
    }
};
