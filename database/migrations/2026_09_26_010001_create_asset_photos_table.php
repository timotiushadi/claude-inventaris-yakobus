<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Foto aset (NFR-03, DD-06; database-schema.md §4.2; checkpoint 4.2a).
     * `path` relatif pada disk `public` (AD-09). Bertenant seperti
     * `location_characteristics`: tabel anak pun membawa `tenant_id` sendiri
     * supaya lewat `TenantScope` (ADR-0001). Foto ikut asetnya bila aset dihapus
     * dari database -- baris foto tidak punya arti tanpa aset.
     *
     * Kompresi (NFR-03) dilakukan di peramban petugas sebelum unggah, jadi
     * tidak ada pustaka gambar baru di server.
     */
    public function up(): void
    {
        Schema::create('asset_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->string('path');
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->index(['tenant_id', 'asset_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('asset_photos');
    }
};
