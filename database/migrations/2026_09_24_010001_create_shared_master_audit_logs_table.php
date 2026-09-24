<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Jejak penulisan tabel data induk bersama (BR-180), keputusan K-8 dan
     * docs/architecture/database-schema.md §9 D-05: satu tabel untuk seluruh
     * master bersama, menggantikan `central_write_logs` era multi-database.
     *
     * Isinya menjawab "siapa menulis, dari tenant mana, kapan, ke baris apa,
     * tindakan apa". Isi sebelum/sesudah perubahan sengaja tidak disimpan di
     * sini: itu riwayat isi BR-181, kebutuhan terpisah yang tidak boleh
     * digabung ke tabel ini (database-schema.md §7 D-05).
     *
     * Append-only (BR-20), karena itu tanpa updated_at dan tanpa deleted_at.
     */
    public function up(): void
    {
        Schema::create('shared_master_audit_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('actor_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->string('table_name', 64);
            $table->char('record_id', 36);
            $table->enum('action', ['created', 'updated', 'deactivated', 'reactivated', 'discarded']);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['table_name', 'record_id'], 'idx_shared_master_audit_logs_record');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shared_master_audit_logs');
    }
};
