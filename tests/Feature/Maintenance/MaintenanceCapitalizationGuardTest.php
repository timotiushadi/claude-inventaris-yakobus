<?php

namespace Tests\Feature\Maintenance;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Checkpoint 6.3a (R27) -- penjaga G-197, sepola G-71: kapitalisasi biaya pemeliharaan ke nilai aset
 * (BR-150, DD-35) TIDAK dikerjakan di Fase 6 dan baru dibuka di Fase 9 (Penyusutan). Selama tabel
 * `asset_depreciations` belum ada, biaya catatan pemeliharaan tidak boleh diam-diam dianggap sudah
 * dikapitalisasi. Begitu tabelnya ada, test ini GAGAL supaya BR-150/DD-35 diputuskan sengaja.
 *
 * Batas penjaga: ia bergantung pada NAMA tabel `asset_depreciations`; bila Fase 9 memakai nama lain,
 * sesuaikan {@see self::CAPITALIZATION_TABLE}.
 */
class MaintenanceCapitalizationGuardTest extends TestCase
{
    use RefreshDatabase;

    private const CAPITALIZATION_TABLE = 'asset_depreciations';

    private function failureMessage(): string
    {
        return 'Tabel ['.self::CAPITALIZATION_TABLE.'] sudah ada, tetapi kapitalisasi biaya pemeliharaan (BR-150, DD-35) '
            .'ditunda ke Fase 9 (G-197) dan belum diimplementasikan di MaintenanceRecorder. Putuskan dan implementasikan '
            .'kapitalisasi, lalu perbarui penjaga ini.';
    }

    public function test_the_capitalization_table_does_not_exist_yet(): void
    {
        $this->assertFalse(Schema::hasTable(self::CAPITALIZATION_TABLE), $this->failureMessage());
    }

    public function test_the_guard_fails_once_the_table_exists(): void
    {
        Schema::create(self::CAPITALIZATION_TABLE, function (Blueprint $table): void {
            $table->uuid('id')->primary();
        });

        // Kontrol positif: pemeriksaan yang sama dengan test pertama kini bernilai benar, jadi test pertama akan gagal.
        $this->assertTrue(Schema::hasTable(self::CAPITALIZATION_TABLE));
        $this->assertStringContainsString('BR-150', $this->failureMessage());
        $this->assertStringContainsString('DD-35', $this->failureMessage());
        $this->assertStringContainsString('G-197', $this->failureMessage());
    }
}
