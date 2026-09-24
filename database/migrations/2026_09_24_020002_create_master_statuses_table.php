<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Master Status Aset (FR-20, BR-164, BR-165, DD-46; PRD-02). Ketiga
     * penanda perilaku NOT NULL tanpa nilai bawaan: setiap status -- bawaan
     * maupun tambahan -- wajib menyatakannya sendiri.
     *
     * `code` kunci tetap (keputusan 3.2-C1): nama boleh diubah (BR-09),
     * sedangkan alur sistem mencari status lewat kodenya, misalnya status
     * awal "Baik" (BR-109). `is_system` menandai delapan status bawaan.
     */
    public function up(): void
    {
        Schema::create('master_statuses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 40)->unique();
            $table->string('name', 64);
            $table->boolean('dihitung_aset_aktif');
            $table->boolean('wajib_diaudit');
            $table->boolean('mengunci_transaksi');
            $table->boolean('is_system')->default(false);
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
        Schema::dropIfExists('master_statuses');
    }
};
