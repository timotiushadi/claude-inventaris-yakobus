<?php

namespace Tests\Feature\PurchaseOrders;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Checkpoint 6.11e, penjaga statis K33, K35, K35b (pola K24-K27: kode TANPA komentar, nama berkas terkunci; kontrol positif dari
 * `tests/Fixtures/ClosingScheduleGuards`):
 *  - K33: `->applyVendorCompletion(` hanya di advancer; `->applyMaintenance(` hanya di `MaintenanceRecorder`;
 *    `->advanceForClosedOrder(` hanya di Lifecycle dan tepat sekali; `->vendorCompletionBlockingReason(` hanya di editor dan
 *    advancer; Lifecycle tidak menyebut editor jadwal, model jadwal, atau implementasi advancer (hanya kontraknya);
 *  - K35: advancer dan editor jadwal tidak menyebut model/tabel catatan pemeliharaan (`AssetMaintenance` sebagai kata utuh,
 *    bukan `AssetMaintenanceSchedule`; `asset_maintenances`) dan tidak memanggil `Asset::unlocking(`;
 *  - K35b: `finished_at` tidak diubah ke tanggal, format, atau zona waktu (`toDateString`, `format`, `timezone`, `tz`,
 *    `setTimezone`) di luar `VendorWorkItem::finishedOn()` (satu sumber tanggal vendor).
 * Penjaga K34 (kunci jadwal) ada di `MaintenanceLockPatternGuardTest`.
 */
class PurchaseOrderClosingScheduleGuardTest extends TestCase
{
    private const ADVANCER = 'Support/Maintenance/VendorCompletionScheduleAdvancer.php';

    private const EDITOR = 'Support/Maintenance/MaintenanceScheduleEditor.php';

    private const RECORDER = 'Support/Maintenance/MaintenanceRecorder.php';

    private const LIFECYCLE = 'Support/PurchaseOrders/PurchaseOrderLifecycle.php';

    private const WORK_ITEM = 'Models/VendorWorkItem.php';

    /** @var array<string, array{0: string, 1: list<string>}> nama => [pola, berkas yang boleh] */
    private const CALLERS = [
        'apply-vendor-completion' => ['/->\s*applyVendorCompletion\s*\(/', [self::ADVANCER]],
        'apply-maintenance' => ['/->\s*applyMaintenance\s*\(/', [self::RECORDER]],
        'advance-for-closed-order' => ['/->\s*advanceForClosedOrder\s*\(/', [self::LIFECYCLE]],
        'blocking-reason' => ['/->\s*vendorCompletionBlockingReason\s*\(/', [self::EDITOR, self::ADVANCER]],
    ];

    private const FORBIDDEN_IN_LIFECYCLE = '/\b(?:MaintenanceScheduleEditor|AssetMaintenanceSchedule|VendorCompletionScheduleAdvancer)\b/';

    private const FORBIDDEN_IN_SCHEDULE_PATH = '/\bAssetMaintenance\b|\basset_maintenances\b|\bAsset::unlocking\s*\(/';

    private const FINISHED_AT_ZONE = '/finished_at[^;]*?->\s*(?:toDateString|format|timezone|tz|setTimezone)\s*\(/';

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

    /**
     * @return array<string, string> jalur relatif => kode tanpa komentar
     */
    private function appSources(): array
    {
        $sources = [];

        foreach (File::allFiles(app_path()) as $file) {
            if ($file->getExtension() === 'php') {
                $sources[str_replace('\\', '/', $file->getRelativePathname())] = $this->withoutComments((string) file_get_contents($file->getPathname()));
            }
        }

        foreach ([self::ADVANCER, self::EDITOR, self::RECORDER, self::LIFECYCLE, self::WORK_ITEM] as $known) {
            $this->assertArrayHasKey($known, $sources, 'Pemindaian diam-diam kosong.');
        }

        return $sources;
    }

    /**
     * @return list<string>
     */
    private function fixtureLines(string $name): array
    {
        $lines = file(base_path('tests/Fixtures/ClosingScheduleGuards/'.$name.'.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $this->assertNotFalse($lines);

        return array_values(array_filter($lines, fn (string $line): bool => ! str_starts_with($line, '//')));
    }

    public function test_k33_schedules_advance_only_through_the_known_callers(): void
    {
        $sources = $this->appSources();
        $violations = [];

        foreach (self::CALLERS as $label => [$pattern, $allowed]) {
            foreach ($sources as $name => $code) {
                if (! in_array($name, $allowed, true) && preg_match($pattern, $code) === 1) {
                    $violations[] = "{$label}: {$name}";
                }
            }

            foreach ($allowed as $name) {
                $this->assertSame(1, preg_match($pattern, $sources[$name]), "Kontrol positif {$label}: {$name}");
            }
        }

        $this->assertSame(1, preg_match_all(self::CALLERS['advance-for-closed-order'][0], $sources[self::LIFECYCLE]), 'Lifecycle memanggil advancer tepat sekali.');
        $this->assertSame(0, preg_match(self::FORBIDDEN_IN_LIFECYCLE, $sources[self::LIFECYCLE]), 'Lifecycle hanya mengenal kontrak advancer.');
        $this->assertSame([], $violations);
    }

    public function test_k35_the_closing_schedule_path_touches_neither_maintenance_records_nor_asset_columns(): void
    {
        $sources = $this->appSources();

        foreach ([self::ADVANCER, self::EDITOR] as $name) {
            $this->assertSame(0, preg_match(self::FORBIDDEN_IN_SCHEDULE_PATH, $sources[$name]), $name);
        }

        $this->assertSame(1, preg_match(self::FORBIDDEN_IN_SCHEDULE_PATH, $sources[self::RECORDER]), 'Kontrol positif: pencatat memang membuat catatan.');
    }

    public function test_k35b_the_vendor_date_is_derived_in_one_place(): void
    {
        $sources = $this->appSources();
        $hits = array_keys(array_filter($sources, fn (string $code): bool => preg_match(self::FINISHED_AT_ZONE, $code) === 1));

        $this->assertSame([self::WORK_ITEM], $hits);
    }

    /**
     * SV7 (bagian teks, pola K23): setiap kunci teks literal kotak jadwal ada di `lang/id/ui.php`.
     */
    public function test_sv7_every_text_key_of_the_schedules_field_exists(): void
    {
        $source = (string) file_get_contents(resource_path('js/components/purchase-orders/po-closing-schedules-field.tsx'))
            .(string) file_get_contents(resource_path('js/components/purchase-orders/po-confirmation-close-dialog.tsx'));
        preg_match_all('/\bt\(\s*\'(purchase_order\.[a-z0-9_.]+)\'/', $source, $matches);
        $keys = array_values(array_unique($matches[1]));

        $this->assertGreaterThanOrEqual(9, count(array_filter($keys, fn (string $key): bool => str_contains($key, '.schedules.'))));

        foreach ($keys as $key) {
            $this->assertNotSame('ui.'.$key, __('ui.'.$key), $key);
        }
    }

    public function test_the_patterns_recognise_the_forbidden_fixtures_and_leave_the_clean_ones(): void
    {
        $matchesCaller = function (string $line): bool {
            foreach (self::CALLERS as [$pattern]) {
                if (preg_match($pattern, $line) === 1) {
                    return true;
                }
            }

            return false;
        };

        foreach ($this->fixtureLines('caller-violations') as $line) {
            $this->assertTrue($matchesCaller($line), $line);
        }

        foreach ($this->fixtureLines('writer-violations') as $line) {
            $this->assertSame(1, preg_match(self::FORBIDDEN_IN_SCHEDULE_PATH, $line), $line);
        }

        foreach ($this->fixtureLines('clean') as $line) {
            $this->assertFalse($matchesCaller($line), $line);
            $this->assertSame(0, preg_match(self::FORBIDDEN_IN_SCHEDULE_PATH, $line), $line);
            $this->assertSame(0, preg_match(self::FINISHED_AT_ZONE, $line), $line);
        }

        foreach ([
            '$item->finished_at->setTimezone(FiscalCalendar::TIMEZONE)->toDateString();',
            '$item->finished_at->toDateString();',
            "\$item->finished_at?->format('Y-m-d');",
            "\$work->finished_at->timezone('Asia/Jakarta');",
            "\$work->finished_at->tz('Asia/Jakarta');",
        ] as $code) {
            $this->assertSame(1, preg_match(self::FINISHED_AT_ZONE, $code), $code);
        }

        foreach (['MaintenanceScheduleEditor', 'AssetMaintenanceSchedule::query()', 'new VendorCompletionScheduleAdvancer($e)'] as $code) {
            $this->assertSame(1, preg_match(self::FORBIDDEN_IN_LIFECYCLE, $code), $code);
        }
    }
}
