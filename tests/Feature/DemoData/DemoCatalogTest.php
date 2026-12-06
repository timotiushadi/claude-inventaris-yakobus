<?php

namespace Tests\Feature\DemoData;

use App\Support\DemoData\DemoCatalog;
use App\Support\DemoData\DemoRun;
use App\Support\DemoData\Steps\DemoMaintenanceStep;
use App\Support\Users\InitialAccountProvisioner;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Konsistensi katalog data contoh (jalur D, checkpoint D.3d, G-360): murni data, tanpa basis data. Rujukan
 * antar bagian (ruangan, jenis barang, peminjam, aset) harus saling menemukan, kunci unik, penanda ada di
 * semua kunci idempoten, dan pelaku tiap tenant adalah akun latihan yang MEMANG diberi role di tenant itu.
 * Angka ditulis literal: katalog yang menyusut diam-diam tidak boleh lulus.
 */
class DemoCatalogTest extends TestCase
{
    /**
     * @return array<string, array{string, int, int, int, int, int, int, int, int, int}>
     */
    public static function tenants(): array
    {
        // kode, ruangan, jenis barang, peminjam, spesifikasi aset, pemindahan, pemindahan massal, peminjaman, jadwal, catatan
        return [
            'SY' => ['SY', 14, 25, 3, 31, 3, 1, 5, 6, 4],
            'JP' => ['JP', 3, 8, 1, 8, 1, 0, 1, 1, 1],
            'AG' => ['AG', 3, 8, 1, 8, 1, 0, 1, 1, 1],
        ];
    }

    #[DataProvider('tenants')]
    public function test_the_catalog_has_the_planned_size(string $code, int $rooms, int $items, int $borrowers, int $assets, int $moves, int $bulk, int $loans, int $schedules, int $records): void
    {
        $spec = DemoCatalog::forTenant($code);

        $this->assertCount($rooms, $spec['rooms']);
        $this->assertCount($items, $spec['items']);
        $this->assertCount($borrowers, $spec['borrowers']);
        $this->assertCount($assets, $spec['assets']);
        $this->assertCount($moves, $spec['moves']);
        $this->assertCount($bulk, $spec['bulk_moves']);
        $this->assertCount($loans, $spec['loans']);
        $this->assertCount($schedules, $spec['schedules']);
        $this->assertCount($records, $spec['records']);
    }

    public function test_the_total_asset_count_counts_the_bulk_quantity(): void
    {
        $counts = [];

        foreach (DemoCatalog::tenantCodes() as $code) {
            $counts[$code] = array_sum(array_map(fn (array $asset): int => $asset['quantity'] ?? 1, DemoCatalog::forTenant($code)['assets']));
        }

        $this->assertSame(['SY' => 40, 'JP' => 8, 'AG' => 8], $counts);
        $this->assertSame(['SY', 'JP', 'AG'], DemoCatalog::tenantCodes(), 'AG diproses paling akhir.');
    }

    /**
     * Hanya kode tenant: provider `tenants` mengirim sepuluh argumen, dan CI gagal pada peringatan PHPUnit
     * "provider memberi argumen lebih banyak dari yang diterima test".
     *
     * @return array<string, array{string}>
     */
    public static function tenantCodes(): array
    {
        return [
            'SY' => ['SY'],
            'JP' => ['JP'],
            'AG' => ['AG'],
        ];
    }

    #[DataProvider('tenantCodes')]
    public function test_every_reference_resolves_and_keys_are_unique(string $code): void
    {
        $spec = DemoCatalog::forTenant($code);

        $rooms = array_map(fn (array $room): string => "{$room['main']}-{$room['code']}", $spec['rooms']);
        $items = array_column($spec['items'], 'name');
        $borrowers = array_column($spec['borrowers'], 'key');
        $assets = array_column($spec['assets'], 'key');
        $notes = array_column($spec['assets'], 'note');

        foreach ([$rooms, $items, $borrowers, $assets, $notes] as $list) {
            $this->assertSame(array_values(array_unique($list)), $list, 'Kunci katalog harus unik.');
        }

        foreach ($spec['assets'] as $asset) {
            $this->assertContains($asset['item'], $items, "Jenis Barang {$asset['item']}");
            $this->assertContains($asset['room'], $rooms, "Ruangan {$asset['room']}");
            $this->assertStringStartsWith(DemoCatalog::MARKER.' ', $asset['note'], 'Penanda ada di keterangan aset.');
            $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $asset['price'], 'Harga string x.yy.');
            $this->assertLessThan('2026-12-01', $asset['date'], 'Tanggal perolehan tetap, sebelum 1 Desember 2026.');
            $this->assertContains($asset['source'], ['pembelian', 'donasi']);

            if ($asset['source'] === 'pembelian') {
                $this->assertNotNull($asset['invoice']);
                $this->assertNull($asset['donor']);
            } else {
                $this->assertNotNull($asset['donor']);
            }
        }

        foreach ($spec['moves'] as $move) {
            $this->assertContains($move['asset'], $assets);
            $this->assertContains($move['to'], $rooms);
        }

        foreach ($spec['bulk_moves'] as $move) {
            $this->assertContains($move['asset'], $assets);
            $this->assertContains($move['to'], $rooms);
        }

        foreach ($spec['loans'] as $loan) {
            $this->assertContains($loan['asset'], $assets);
            $this->assertContains($loan['borrower'], $borrowers);
            $this->assertStringStartsWith(DemoCatalog::MARKER.' ', $loan['note'], 'Penanda ada di catatan peminjaman.');
            $this->assertLessThan($loan['planned_offset'], $loan['loan_offset'], 'Pinjam sebelum rencana kembali.');
        }

        foreach ($spec['schedules'] as $schedule) {
            $this->assertContains($schedule['asset'], $assets);
        }

        foreach ($spec['records'] as $record) {
            $this->assertContains($record['asset'], $assets);
            $this->assertStringStartsWith(DemoCatalog::MARKER.' ', $record['note'], 'Penanda ada di catatan pemeliharaan.');
            $this->assertLessThan(0, $record['offset'], 'Pemeliharaan sudah lalu.');
        }

        $this->assertSame(array_values(array_unique(array_column($spec['loans'], 'asset'))), array_column($spec['loans'], 'asset'), 'Satu aset satu peminjaman.');
        $this->assertSame(array_values(array_unique(array_column($spec['schedules'], 'asset'))), array_column($spec['schedules'], 'asset'), 'Satu aset satu jadwal.');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function runDays(): array
    {
        // Rentang hari jalan yang masuk akal sebelum presentasi Desember 2026 (awal, tengah, dan akhir bulan).
        return [
            '1 Desember' => ['2026-12-01'],
            '10 Desember' => ['2026-12-10'],
            '31 Desember' => ['2026-12-31'],
        ];
    }

    #[DataProvider('runDays')]
    public function test_no_loan_return_or_maintenance_date_precedes_the_acquisition_of_its_asset(string $runDay): void
    {
        $run = new DemoRun(CarbonImmutable::parse($runDay, 'Asia/Jakarta'));

        foreach (DemoCatalog::tenantCodes() as $code) {
            $spec = DemoCatalog::forTenant($code);
            $acquired = array_column($spec['assets'], 'date', 'key');

            foreach ($spec['loans'] as $loan) {
                $this->assertGreaterThanOrEqual($acquired[$loan['asset']], $run->date($loan['loan_offset']), "{$code}: peminjaman {$loan['asset']} mendahului perolehan (hari jalan {$runDay}).");

                if ($loan['return'] !== null) {
                    $this->assertGreaterThanOrEqual($run->date($loan['loan_offset']), $run->date($loan['return']['offset']), "{$code}: pengembalian {$loan['asset']} mendahului peminjamannya.");
                    $this->assertLessThanOrEqual(0, $loan['return']['offset'], "{$code}: pengembalian {$loan['asset']} di masa depan.");
                }
            }

            foreach ($spec['records'] as $record) {
                $this->assertGreaterThanOrEqual($acquired[$record['asset']], $run->date($record['offset']), "{$code}: pemeliharaan {$record['asset']} mendahului perolehan (hari jalan {$runDay}).");
            }

            foreach ($spec['schedules'] as $schedule) {
                if ($schedule['last_offset'] !== null) {
                    $this->assertGreaterThanOrEqual($acquired[$schedule['asset']], $run->date($schedule['last_offset']), "{$code}: pemeliharaan terakhir {$schedule['asset']} mendahului perolehan (hari jalan {$runDay}).");
                }
            }
        }
    }

    public function test_every_catalog_schedule_has_a_due_date_rule(): void
    {
        foreach (DemoCatalog::tenantCodes() as $code) {
            foreach (DemoCatalog::forTenant($code)['schedules'] as $schedule) {
                $this->assertTrue($schedule['due_this_month'] || $schedule['due_offset'] !== null, "{$code}: jadwal {$schedule['asset']} tanpa aturan tenggat.");
            }
        }
    }

    public function test_the_maintenance_step_rejects_a_schedule_without_a_due_date_rule_and_never_falls_back_to_this_month(): void
    {
        $due = new ReflectionMethod(DemoMaintenanceStep::class, 'dueDate');
        $step = app(DemoMaintenanceStep::class);
        $run = new DemoRun(CarbonImmutable::parse('2026-12-10', 'Asia/Jakarta'));
        $base = ['asset' => 'genset', 'type' => 'month', 'value' => 1, 'basis' => 'due', 'last_offset' => null];

        $this->assertSame('2026-12-18', $due->invoke($step, [...$base, 'due_offset' => null, 'due_this_month' => true], $run));
        $this->assertSame('2026-12-06', $due->invoke($step, [...$base, 'due_offset' => -4, 'due_this_month' => false], $run));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Jadwal genset di katalog tidak punya tenggat');

        $due->invoke($step, [...$base, 'due_offset' => null, 'due_this_month' => false], $run);
    }

    public function test_the_actor_of_each_tenant_is_a_demo_account_that_holds_a_role_there(): void
    {
        $roles = [];

        foreach (InitialAccountProvisioner::DEMO_ACCOUNTS as $account) {
            foreach ($account['tenants'] as $tenant) {
                $roles[$tenant][] = $account['local'].'@parokisaya.com';
            }
        }

        $this->assertSame('inventaris@parokisaya.com', DemoCatalog::forTenant('SY')['actor_email']);
        $this->assertSame('admin@parokisaya.com', DemoCatalog::forTenant('JP')['actor_email']);
        $this->assertSame('admin@parokisaya.com', DemoCatalog::forTenant('AG')['actor_email']);

        foreach (DemoCatalog::tenantCodes() as $code) {
            $this->assertContains(DemoCatalog::forTenant($code)['actor_email'], $roles[$code], "Pelaku tenant {$code} memegang role di tenant itu.");
        }
    }

    public function test_every_status_in_the_catalog_is_a_planned_default_status(): void
    {
        $codes = [];

        foreach (DemoCatalog::tenantCodes() as $code) {
            foreach (DemoCatalog::forTenant($code)['assets'] as $asset) {
                if ($asset['status'] !== null) {
                    $codes[] = $asset['status']['code'];
                    $this->assertStringStartsWith(DemoCatalog::MARKER.' ', $asset['status']['note']);
                }
            }
        }

        sort($codes);
        $this->assertSame(['RUSAK_BERAT', 'RUSAK_RINGAN', 'RUSAK_RINGAN', 'RUSAK_RINGAN'], $codes, 'SY: dua ringan + satu berat; JP: satu ringan; AG: tanpa perubahan status.');
    }

    public function test_an_unknown_tenant_has_no_demo_data(): void
    {
        $this->expectException(InvalidArgumentException::class);

        DemoCatalog::forTenant('XX');
    }
}
