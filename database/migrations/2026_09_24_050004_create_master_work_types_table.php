<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Jenis Pekerjaan pemeliharaan (BR-06): milik satu tenant. Hanya tabel dan seed; tanpa layar pengelolaan (keputusan K-3).
     *
     * Nama unik per tenant dijaga aplikasi (huruf besar/kecil dan seluruh
     * spasi diabaikan, keputusan 3.4-D); indeks di sini hanya mempercepat
     * pencarian.
     */
    public function up(): void
    {
        Schema::create('master_work_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name', 100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('master_work_types');
    }
};
