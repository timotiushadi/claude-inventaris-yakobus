<?php

use App\Contracts\MasterData\DonorVisibilityProvider;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Master Donatur (BR-151, FR-11 `docs/prd/07-mitra-po-pemeliharaan.md`),
     * checkpoint 3.5, SCR-L10. Daftar tertutup bersama seluruh tenant (tanpa
     * `tenant_id`). Telepon dan alamat boleh kosong (donasi anonim lazim).
     *
     * Visibilitas (SY lihat semua; Stasi/Kapel hanya donatur yang pernah
     * menyumbang aset ke tenant itu) bukan urusan skema -- dijawab
     * {@see DonorVisibilityProvider} lewat provider
     * fixture sampai data donasi aset sungguhan ada di Fase 4 (BR-151).
     */
    public function up(): void
    {
        Schema::create('donors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 150);
            $table->string('phone', 30)->nullable();
            $table->string('address', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index('name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('donors');
    }
};
