<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Klaim atomik atas sesi Impor Excel (checkpoint 4.7b, temuan F-2): satu
     * sesi hanya boleh menjadi satu batch. `session_id` diisi sesi impor
     * (UUID folder sementara) dan unik per tenant, jadi konfirmasi kedua untuk
     * sesi yang sama ditolak database lewat pelanggaran UNIQUE. Nullable
     * karena baris lama (sebelum kolom ini) tidak punya sesi; indeks unik
     * MySQL dan SQLite mengizinkan banyak NULL.
     */
    public function up(): void
    {
        Schema::table('import_batches', function (Blueprint $table) {
            $table->uuid('session_id')->nullable()->after('tenant_id');

            $table->unique(['tenant_id', 'session_id'], 'import_batches_tenant_session_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('import_batches', function (Blueprint $table) {
            $table->dropUnique('import_batches_tenant_session_unique');
            $table->dropColumn('session_id');
        });
    }
};
