<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Nilai Custom Field per aset (FR-02, DD-03; database-schema.md §4.2;
     * checkpoint 4.2a). Satu baris per aset per field. Nilai disimpan sebagai
     * teks apa pun tipe datanya; tipe dijaga validasi saat finalisasi.
     *
     * Tabel anak sejati: CASCADE dari `assets` (ADR-0007 D-07). Ke definisi
     * field (master bersama) RESTRICT -- field yang sudah dipakai aset tidak
     * dapat dibuang (BR-09).
     */
    public function up(): void
    {
        Schema::create('asset_custom_field_values', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->foreignUuid('category_custom_field_id')->constrained('category_custom_fields')->restrictOnDelete();
            $table->text('value')->nullable();
            $table->timestamps();

            $table->unique(['asset_id', 'category_custom_field_id'], 'asset_cf_values_asset_field_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('asset_custom_field_values');
    }
};
