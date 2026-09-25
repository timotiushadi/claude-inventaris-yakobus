<?php

use App\Models\Concerns\IsMasterData;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Karakteristik Ruangan (FR-03, BR-15, DD-09, checkpoint 3.7), SCR-E03/
     * E05: catatan bebas isi tetap Ruangan (mis. Lampu Downlight, Ukuran,
     * Pintu Sliding) yang sengaja **bukan** aset (BR-15). Hanya menempel pada
     * Ruangan, tidak pernah pada Lokasi Utama (FR-03: Utama "tanpa
     * karakteristik").
     *
     * Bukan tabel append-only -- baris ini diedit di tempat lewat SCR-E05;
     * yang append-only adalah riwayat perubahannya
     * ({@see LocationCharacteristicHistory}, migrasi berikutnya). Bukan pula
     * master berkatalog ({@see IsMasterData}): tidak ada
     * layar daftar tersendiri, tidak ada aktif/nonaktif, dan SCR-E05 tidak
     * menyediakan tombol hapus baris -- baris hanya bertambah atau diedit.
     */
    public function up(): void
    {
        Schema::create('location_characteristics', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('location_id')->constrained('locations')->restrictOnDelete();
            $table->string('name', 100);
            $table->decimal('quantity', 10, 2);
            $table->string('unit', 30);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'location_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('location_characteristics');
    }
};
