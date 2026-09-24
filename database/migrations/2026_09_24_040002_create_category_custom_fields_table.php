<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Custom Field per kategori (FR-02, database-schema.md §3): tabel
     * bersama tanpa `tenant_id`, boleh didefinisikan di Kategori Induk maupun
     * Sub-kategori. Field kedua level digabung; bila namanya sama, definisi
     * Sub-kategori yang dipakai (3.3-C1).
     *
     * `data_type` berisi salah satu nilai `App\Enums\CustomFieldType`;
     * `options` hanya terisi untuk tipe Pilihan. Tipe terkunci bila field
     * sudah dipakai aset (3.3b-C).
     */
    public function up(): void
    {
        Schema::create('category_custom_fields', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('master_category_id')->constrained('master_categories')->restrictOnDelete();
            $table->string('name', 64);
            $table->string('data_type', 16);
            $table->json('options')->nullable();
            $table->boolean('is_required')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['master_category_id', 'sort_order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('category_custom_fields');
    }
};
