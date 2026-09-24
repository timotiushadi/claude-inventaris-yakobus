<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Satuan Hitung, daftar tertutup bersama seluruh tenant (BR-177, DD-51,
     * database-schema.md §3). `code` adalah kunci tetap yang dibentuk dari
     * nama saat dibuat dan tidak pernah berubah; nama boleh diubah.
     *
     * Nama tidak diberi UNIQUE di database: baris yang dibuang (`deleted_at`)
     * tetap ada, dan nama yang sama boleh dipakai lagi. Keunikan nama di
     * antara baris yang belum dibuang dijaga validasi.
     */
    public function up(): void
    {
        Schema::create('master_units', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 40)->unique();
            $table->string('name', 64);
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
        Schema::dropIfExists('master_units');
    }
};
