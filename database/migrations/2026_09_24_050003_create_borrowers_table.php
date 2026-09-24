<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Peminjam (BR-148, BR-155, DD-30, DD-40, SCR-L11): milik satu tenant. Seluruh isian wajib. Tenant lain yang meminjam dicatat sebagai entri "Internal — Tenant [Kode]".
     *
     * Nama unik per tenant dijaga aplikasi (huruf besar/kecil dan seluruh
     * spasi diabaikan, keputusan 3.4-D); indeks di sini hanya mempercepat
     * pencarian.
     */
    public function up(): void
    {
        Schema::create('borrowers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('institution', 150);
            $table->string('phone', 30);
            $table->text('address');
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
        Schema::dropIfExists('borrowers');
    }
};
