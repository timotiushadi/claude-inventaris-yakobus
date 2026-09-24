<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Jenis Barang, level 3 pohon kategori (FR-01, BR-10, database-schema.md
     * §3): milik satu tenant, menempel pada Sub-kategori (level 2). Nama aset
     * wajib berasal dari sini (BR-01). Tidak ada kolom nilai turunan -- satuan,
     * wajib foto, dan umur ekonomis dibaca dari Sub-kategori lalu Kategori
     * Induk (BR-174).
     *
     * Nama unik per tenant + Sub-kategori dijaga aplikasi (spasi dan huruf
     * besar/kecil diabaikan, keputusan 3.3b-B); indeks di sini hanya
     * mempercepat pencarian.
     */
    public function up(): void
    {
        Schema::create('master_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('master_category_id')->constrained('master_categories')->restrictOnDelete();
            $table->string('name', 100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'master_category_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('master_items');
    }
};
