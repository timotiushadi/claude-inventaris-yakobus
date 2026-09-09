<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * docs/architecture/database-schema.md §6.7. Append-only, karena itu
     * hanya punya created_at tanpa updated_at.
     *
     * Tanpa tabel ini, pemberian ulang role akan mengaktifkan kembali baris
     * user_tenant_roles yang sama dan riwayat lamanya hilang — padahal SCR-M04
     * membutuhkannya (ADR-0003).
     */
    public function up(): void
    {
        Schema::create('user_tenant_role_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('role_id')->constrained()->restrictOnDelete();
            $table->enum('event', ['granted', 'revoked', 'reactivated', 'role_changed']);
            $table->foreignUuid('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'tenant_id'], 'idx_user_tenant_events');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_tenant_role_events');
    }
};
