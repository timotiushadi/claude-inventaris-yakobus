<?php

namespace Tests\Feature\Maintenance;

use Illuminate\Support\Facades\File;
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
 *
 * K34 (6.11e): `whereIn('asset_id' ...)` sama terlarangnya, dan di SELURUH `app/` setiap pernyataan yang mengunci
 * `AssetMaintenanceSchedule` wajib langsung `whereKey(`/`find(`.
 */
class MaintenanceLockPatternGuardTest extends TestCase
{
    /**
     * Kunci lewat relasi `maintenanceSchedule()`: sama dengan `where('asset_id')` berkunci (rentang di UNIQUE).
     */
    public const RELATION_LOCK_PATTERN = '/maintenanceSchedule\s*\(\s*\)[^;]*?(?:lockForUpdate|sharedLock)\s*\(/s';

    /**
     * Pola terlarang: `where('asset_id'`, `whereIn('asset_id'`, `whereAssetId`, atau relasi `maintenanceSchedule()` lalu, sebelum akhir
     * pernyataan, `lockForUpdate`/`sharedLock`.
     */
    public const FORBIDDEN_PATTERN = '/(?:where(?:(?:In)?\(\s*[\'"]asset_id[\'"]|AssetId\s*\()|maintenanceSchedule\s*\(\s*\))[^;]*?(?:lockForUpdate|sharedLock)\s*\(/s';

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

    /**
     * Pernyataan yang mengunci jadwal tanpa kunci utama.
     *
     * @return list<string>
     */
    private function rangeScheduleLocks(string $code): array
    {
        return array_values(array_filter(
            explode(';', $code),
            fn (string $statement): bool => preg_match('/AssetMaintenanceSchedule\b/', $statement) === 1
                && preg_match('/(?:lockForUpdate|sharedLock)\s*\(/', $statement) === 1
                && preg_match('/->\s*(?:whereKey|find|findOrFail)\s*\(/', $statement) !== 1,
        ));
    }

    public function test_k34_every_schedule_lock_goes_through_the_primary_key(): void
    {
        $violations = [];
        $locks = 0;

        foreach (File::allFiles(app_path()) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $code = $this->withoutComments((string) file_get_contents($file->getPathname()));
            $locks += preg_match_all('/AssetMaintenanceSchedule::query\(\)\s*->\s*lockForUpdate\s*\(/', $code);

            if ($this->rangeScheduleLocks($code) !== [] || preg_match(self::RELATION_LOCK_PATTERN, $code) === 1) {
                $violations[] = $file->getRelativePathname();
            }
        }

        $this->assertGreaterThanOrEqual(4, $locks, 'Kontrol positif: editor memang mengunci jadwal.');
        $this->assertSame([], $violations);
        $this->assertCount(1, $this->rangeScheduleLocks("\$rows = AssetMaintenanceSchedule::query()->whereIn('id', \$ids)->lockForUpdate()->get();"));
        $this->assertCount(0, $this->rangeScheduleLocks('$row = AssetMaintenanceSchedule::query()->lockForUpdate()->find($id);'));
    }

    public function test_k34_a_lock_through_the_schedule_relation_is_recognised(): void
    {
        $lines = array_values(array_filter(
            (array) file(base_path('tests/Fixtures/ClosingScheduleGuards/lock-violations.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES),
            fn (string $line): bool => ! str_starts_with($line, '//'),
        ));
        $this->assertCount(3, $lines);

        foreach ($lines as $line) {
            $this->assertSame(1, preg_match(self::RELATION_LOCK_PATTERN, $line), $line);
            $this->assertSame(1, preg_match(self::FORBIDDEN_PATTERN, $line), $line);
        }

        foreach (['$schedule = $asset->maintenanceSchedule;', '$asset->maintenanceSchedule()->exists();', "Asset::query()->with('maintenanceSchedule')->lockForUpdate()->find(\$id);"] as $allowed) {
            $this->assertSame(0, preg_match(self::FORBIDDEN_PATTERN, $allowed), $allowed);
        }
    }

    public function test_the_pattern_recognises_the_forbidden_chain_and_accepts_the_allowed_one(): void
    {
        $this->assertSame(1, preg_match(self::FORBIDDEN_PATTERN, "AssetMaintenanceSchedule::query()->whereIn('asset_id', \$ids)->lockForUpdate()->get();"));
        $this->assertSame(0, preg_match(self::FORBIDDEN_PATTERN, "\$ids = AssetMaintenanceSchedule::query()->whereIn('asset_id', \$ids)->pluck('asset_id');"));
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
