<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * docs/architecture/database-schema.md §6.1. Sengaja tanpa kolom parent_id:
     * BR-167 melarang pewarisan hak dari hierarki tenant, dan menyediakan
     * kolomnya mengundang query yang mewarisi.
     */
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 8)->unique();
            $table->string('name', 150);
            $table->enum('type', ['paroki', 'kapel', 'stasi']);
            $table->string('color_token', 32);
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
