<?php

namespace Tests\Feature\Maintenance;

use Tests\TestCase;

/**
 * Checkpoint 6.3a (M69, penjaga statis) -- pelajaran M63/M65: `where('asset_id', ...)->lockForUpdate()` pada baris
 * jadwal yang belum ada memasang gap lock di UNIQUE `ams_asset_unique`, dan dua penulis untuk aset BERBEDA saling
 * menunggu atau deadlock (1213). Penulis jadwal di `app/Support/Maintenance` wajib mencari id TANPA kunci lalu
 * mengunci lewat kunci utama (`whereKey($id)->lockForUpdate()`).
 *
 * Penjaga ini memindai sumber (bukan perilaku): ia menolak rantai `where('asset_id' ...)` yang bertemu
 * `lockForUpdate()` atau `sharedLock()` dalam satu pernyataan (sampai `;`). Batasnya: rantai yang dipecah ke
 * variabel antara tidak terjaring.
 */
class MaintenanceLockPatternGuardTest extends TestCase
{
    /**
     * Pola terlarang: `where('asset_id'` (atau `whereAssetId`) lalu, sebelum akhir pernyataan, `lockForUpdate`/`sharedLock`.
     */
    public const FORBIDDEN_PATTERN = '/where(?:\(\s*[\'"]asset_id[\'"]|AssetId\s*\()[^;]*?(?:lockForUpdate|sharedLock)\s*\(/s';

    /**
     * @return array<string, string> jalur relatif => isi
     */
    private function sources(): array
    {
        $sources = [];

        foreach (glob(app_path('Support/Maintenance/*.php')) as $file) {
            $sources[basename($file)] = $this->withoutComments((string) file_get_contents($file));
        }

        return $sources;
    }

    /**
     * Komentar menjelaskan pola terlarang ini dengan kata yang sama, jadi hanya kode yang dipindai.
     */
    private function withoutComments(string $code): string
    {
        $out = '';

        foreach (token_get_all($code) as $token) {
            if (is_array($token)) {
                if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                    continue;
                }

                $out .= $token[1];
            } else {
                $out .= $token;
            }
        }

        return $out;
    }

    public function test_no_maintenance_writer_locks_a_schedule_row_through_asset_id(): void
    {
        $sources = $this->sources();
        $this->assertArrayHasKey('MaintenanceScheduleEditor.php', $sources, 'Pemindaian diam-diam kosong.');
        $this->assertArrayHasKey('MaintenanceRecorder.php', $sources);

        $violations = [];

        foreach ($sources as $name => $code) {
            if (preg_match(self::FORBIDDEN_PATTERN, $code) === 1) {
                $violations[] = $name;
            }
        }

        $this->assertSame([], $violations, 'Kunci baris lewat where(asset_id) memasang gap lock di UNIQUE (M63/M65): cari id tanpa kunci, kunci lewat kunci utama. Berkas: '.implode(', ', $violations));
    }

    public function test_the_pattern_recognises_the_forbidden_chain_and_accepts_the_allowed_one(): void
    {
        $forbidden = "AssetMaintenanceSchedule::query()\n    ->where('asset_id', \$asset->id)\n    ->lockForUpdate()->first();";
        $allowedRead = "\$id = AssetMaintenanceSchedule::query()->where('asset_id', \$asset->id)->value('id');";
        $allowedLock = 'AssetMaintenanceSchedule::query()->lockForUpdate()->whereKey($id)->firstOrFail();';

        $this->assertSame(1, preg_match(self::FORBIDDEN_PATTERN, $forbidden));
        $this->assertSame(0, preg_match(self::FORBIDDEN_PATTERN, $allowedRead));
        $this->assertSame(0, preg_match(self::FORBIDDEN_PATTERN, $allowedLock));
        // `lockForUpdate()` yang mendahului `where('asset_id')` pada rantai yang sama juga terlarang bila bertemu where lagi.
        $this->assertSame(0, preg_match(self::FORBIDDEN_PATTERN, $allowedRead."\n".$allowedLock), 'Pernyataan terpisah (;) tidak boleh tergabung.');
    }
}
