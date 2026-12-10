<?php

namespace Tests\Feature\DemoData;

use App\Models\AssetLoan;
use App\Support\Maintenance\MaintenanceRecommendationQuery;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsDemoWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\TestCase;

/**
 * Data contoh di MySQL (dan MariaDB 12.3 di CI) sungguhan (jalur D, checkpoint D.3d, G-360; katalog DM-M1).
 *
 * JUJUR tentang cakupannya: ini TEST ASAP DIALEK, BUKAN bukti urutan kunci. `demo:seed` tidak menambah urutan
 * kunci baru (tiap penulis resmi punya buktinya sendiri), jadi tidak ada penjaga yang dilepas untuk membuktikan
 * merah. Yang dicek: dua jalan berurutan di server sungguhan, TANPA transaksi pembungkus (tiap penulis resmi
 * menuntut dirinya transaksi terluar; di server beda dengan SQLite yang dibungkus `RefreshDatabase`), angka
 * sama dengan SQLite, nomor aset tidak ganda, jalan ulang tidak menulis apa pun, dan perbandingan tanggal
 * `Y-m-d` pada kolom DATE asli (rekomendasi pemeliharaan, keterlambatan pinjam) memberi hitungan yang sama.
 * Dilewati otomatis di SQLite; database wajib berakhiran `_test`.
 */
#[Group('mysql')]
class DemoSeedMySqlTest extends TestCase
{
    use BuildsDemoWorld, RequiresMySqlTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Dibangun ulang di awal tiap test (pola `BuildsConcurrencyWorld`); data harus ter-commit, tanpa transaksi pembungkus.
        Artisan::call('migrate:fresh', ['--force' => true]);
        $this->prepareDemoWorld();
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    public function test_dm_m1_two_consecutive_runs_on_a_real_server_give_the_planned_numbers_without_duplicates(): void
    {
        // Koneksi SELALU `mysql` (juga ke server MariaDB 12.3): driver `mariadb` dilarang ADR-0015 dan tidak boleh lolos diam-diam.
        $this->assertSame('mysql', DB::getDriverName(), 'Test ini hanya bermakna di server sungguhan lewat driver mysql.');
        $this->assertStringEndsWith('_test', (string) DB::getDatabaseName());

        [$exit, $output] = $this->runDemoSeed();
        $this->assertSame(0, $exit, $output);

        $this->assertSame(40, $this->tenantCounts('SY')['aset']);
        $this->assertSame(8, $this->tenantCounts('SY')['pemindahan']);
        $this->assertSame(3, $this->tenantCounts('SY')['peminjaman_terbuka']);
        $this->assertSame(2, $this->tenantCounts('SY')['peminjaman_kembali']);
        $this->assertSame(3, $this->tenantCounts('SY')['riwayat_status']);
        $this->assertSame(6, $this->tenantCounts('SY')['jadwal']);
        $this->assertSame(4, $this->tenantCounts('SY')['catatan_pemeliharaan']);
        $this->assertSame(8, $this->tenantCounts('JP')['aset']);
        $this->assertSame(8, $this->tenantCounts('AG')['aset']);
        $this->assertSame(0, $this->tenantCounts('SY')['draft_aset']);

        $this->assertSame(0, DB::table('assets')->select('asset_number')->groupBy('asset_number')->havingRaw('count(*) > 1')->get()->count(), 'Tanpa nomor aset ganda.');
        $this->assertSame(0, DB::table('inter_tenant_transfers')->count());

        $this->actInTenant('SY');
        $query = new MaintenanceRecommendationQuery;
        $this->assertSame(2, $query->total($query->dueThisMonth('2026-12-10')), 'Kolom DATE: dua jadwal jatuh tempo bulan ini.');
        $this->assertSame(2, $query->total($query->overdue('2026-12-10')), 'Kolom DATE: dua jadwal terlambat.');
        $this->assertSame(1, AssetLoan::query()->overdue('2026-12-10')->count(), 'Kolom DATE: satu peminjaman terlambat.');

        $writes = $this->writeCount(function () use (&$exit, &$output): void {
            [$exit, $output] = $this->runDemoSeed();
        });

        $this->assertSame(0, $exit, $output);
        $this->assertSame(0, $writes, 'Jalan ulang tidak menulis apa pun.');
        $this->assertSame(56, DB::table('assets')->count());
        $this->assertSame(0, DB::table('assets')->select('asset_number')->groupBy('asset_number')->havingRaw('count(*) > 1')->get()->count());
    }

    public function test_dm_m1b_the_late_counts_are_unchanged_seven_days_after_the_run_on_real_date_columns(): void
    {
        // Jalan Kamis 3 Desember 2026, presentasi 7 hari kemudian (Kamis 10 Desember): margin presentasi (G-360 Q10, DM26).
        $this->travelTo(CarbonImmutable::parse('2026-12-03 03:00:00', 'UTC'));
        [$exit, $output] = $this->runDemoSeed();
        $this->assertSame(0, $exit, $output);

        $this->travelTo(CarbonImmutable::parse('2026-12-10 03:00:00', 'UTC'));
        $this->actInTenant('SY');
        $query = new MaintenanceRecommendationQuery;

        $this->assertSame(2, $query->total($query->dueThisMonth('2026-12-10')), 'Kolom DATE, hari jalan + 7: dua jadwal jatuh tempo bulan ini.');
        $this->assertSame(2, $query->total($query->overdue('2026-12-10')), 'Kolom DATE, hari jalan + 7: dua jadwal terlambat.');
        $this->assertSame(1, AssetLoan::query()->overdue('2026-12-10')->count(), 'Kolom DATE, hari jalan + 7: satu peminjaman terlambat.');

        $this->actInTenant('JP');
        $this->assertSame(0, AssetLoan::query()->overdue('2026-12-10')->count());
        $this->actInTenant('AG');
        $this->assertSame(0, AssetLoan::query()->overdue('2026-12-10')->count());
    }
}
