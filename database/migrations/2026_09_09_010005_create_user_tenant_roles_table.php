<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * docs/architecture/database-schema.md §6.6.
     *
     * UNIQUE(user_id, tenant_id) adalah wujud ADR-0002 di database: satu
     * pengguna memegang tepat satu role per tenant. Constraint inilah yang
     * membuat kalimat "cabut satu role, akses pengguna ke tenant tersebut
     * hilang" benar secara harfiah, bukan sekadar aturan di layer aplikasi.
     *
     * Seluruh FK memakai RESTRICT: menghapus tenant tidak boleh menghapus
     * asetnya, menghapus pengguna tidak boleh menghapus jejaknya (ADR-0007 §4).
     */
    public function up(): void
    {
        Schema::create('user_tenant_roles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('role_id')->constrained()->restrictOnDelete();
            $table->timestamp('granted_at');
            $table->foreignUuid('granted_by')->constrained('users')->restrictOnDelete();

            $table->unique(['user_id', 'tenant_id'], 'uq_user_tenant');
            $table->index(['tenant_id', 'role_id'], 'idx_tenant_role');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_tenant_roles');
    }
};
