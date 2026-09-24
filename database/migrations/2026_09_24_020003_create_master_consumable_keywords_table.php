<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Kata kunci barang habis pakai untuk peringatan lunak (BR-16, BR-178),
     * tabel bersama seluruh tenant (keputusan 3.2-B1, database-schema.md §3).
     * Keunikan kata kunci di antara baris yang belum dibuang dijaga validasi,
     * alasannya sama dengan nama satuan.
     */
    public function up(): void
    {
        Schema::create('master_consumable_keywords', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('keyword', 64);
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
        Schema::dropIfExists('master_consumable_keywords');
    }
};
