<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Riwayat Impor Excel (SCR-C06, checkpoint 4.3b, BR-124--126, G-16, G-18).
     * Satu baris per impor yang dikonfirmasi Admin -- append-only, tanpa
     * `updated_at` dan tanpa ubah/hapus, sama seperti `asset_sticker_prints`
     * (G-15). Aset yang dibuat tidak disimpan sebagai relasi di sini (sudah
     * tertelusuri lewat `assets.imported_without_photo` dan nomor aset
     * berurutan); `failure_report` menyimpan alasan baris gagal untuk
     * ditelusuri, bukan datanya (data baris gagal tidak pernah masuk sistem).
     */
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->string('filename');
            $table->foreignUuid('executed_by')->constrained('users')->restrictOnDelete();
            $table->unsignedSmallInteger('rows_ok');
            $table->unsignedSmallInteger('rows_failed');
            $table->json('failure_report')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('import_batches');
    }
};
