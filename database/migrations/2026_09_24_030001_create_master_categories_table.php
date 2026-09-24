<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Master Kategori dua level pertama (FR-01, PRD-01; database-schema.md
     * §3): Kategori Induk (`parent_id` NULL, level 1) dan Sub-kategori
     * (level 2). Tabel bersama tanpa `tenant_id`.
     *
     * `code` hanya milik Kategori Induk: tiga digit kelipatan sepuluh,
     * 010-990 (BR-03, BR-162, keputusan 3.3-A1). Unik termasuk baris yang
     * sudah dibuang, karena kode dipakai pada nomor aset.
     *
     * Kolom yang diwariskan (BR-174, BR-161) boleh NULL di Sub-kategori --
     * NULL berarti "ikuti Kategori Induk". Kategori Induk selalu mengisinya;
     * itu dijaga validasi, bukan skema, karena satu tabel melayani keduanya.
     */
    public function up(): void
    {
        Schema::create('master_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('parent_id')->nullable()->constrained('master_categories')->restrictOnDelete();
            $table->unsignedTinyInteger('level');
            $table->char('code', 3)->nullable()->unique();
            $table->string('name', 64);
            $table->foreignUuid('master_unit_id')->nullable()->constrained('master_units')->restrictOnDelete();
            $table->boolean('requires_photo')->nullable();
            $table->unsignedTinyInteger('default_useful_life_years')->nullable();
            $table->string('default_tax_group', 3)->nullable();
            $table->boolean('tax_group_reviewed')->default(false);
            $table->boolean('needs_maintenance_schedule')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('master_categories');
    }
};
