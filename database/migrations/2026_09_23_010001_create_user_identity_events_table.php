<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * docs/architecture/database-schema.md §6.9. Append-only, karena itu
     * hanya punya created_at tanpa updated_at.
     *
     * Tanpa tenant_id: identitas akun (nama, email) tidak bertenant, berlaku
     * di seluruh sistem sekaligus (PRD-10 § Identitas Akun Sendiri). `actor_id`
     * sengaja umum untuk kelak Admin mengubah punya orang lain -- endpoint itu
     * di luar scope checkpoint 2.8, aksi di sini selalu oleh pemilik akun sendiri.
     */
    public function up(): void
    {
        Schema::create('user_identity_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->restrictOnDelete();
            $table->enum('field', ['name', 'email']);
            $table->string('old_value', 191);
            $table->string('new_value', 191);
            $table->foreignUuid('actor_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index('user_id', 'idx_user_identity_events_user');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_identity_events');
    }
};
