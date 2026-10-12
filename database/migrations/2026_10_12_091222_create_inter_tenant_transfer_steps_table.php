<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Langkah Buku Perpindahan Antar Tenant (ADR-0012 butir 8, G-158), checkpoint
     * 5.5a. HANYA-TAMBAH (BR-20): tidak ada `updated_at`, tidak ada ubah/hapus.
     * `from_tenant_id` dan `to_tenant_id` disalin dari induknya agar scope dua sisi
     * tidak perlu gabung ke tabel induk. `step` memakai nilai yang sama dengan
     * status induk; status induk selalu sama dengan langkah terakhir.
     *
     * UNIQUE (`inter_tenant_transfer_id`, `step`) bernama pendek eksplisit karena
     * nama otomatisnya melewati batas 64 karakter MySQL.
     */
    public function up(): void
    {
        Schema::create('inter_tenant_transfer_steps', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('inter_tenant_transfer_id')
                ->constrained('inter_tenant_transfers', 'id', 'itt_steps_transfer_id_foreign')
                ->restrictOnDelete();
            $table->foreignUuid('from_tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('to_tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('step', 30);
            $table->foreignUuid('actor_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->nullable();

            $table->unique(['inter_tenant_transfer_id', 'step'], 'itt_steps_transfer_step_unique');
            $table->index(['from_tenant_id', 'to_tenant_id'], 'itt_steps_tenants_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inter_tenant_transfer_steps');
    }
};
