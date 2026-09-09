<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Kolom user_id mengikuti users.id yang kini CHAR(36) (ADR-0007 §1).
     * ON DELETE RESTRICT, bukan CASCADE: ADR-0007 §4 melarang cascade dari
     * users tanpa kecuali. Pengguna memang tidak pernah dihapus permanen
     * (FR-21), jadi restrict tidak pernah menghalangi alur yang sah.
     */
    public function up(): void
    {
        Schema::create('passkeys', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('user_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('credential_id')->unique();
            $table->json('credential');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->index('user_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('passkeys');
    }
};
