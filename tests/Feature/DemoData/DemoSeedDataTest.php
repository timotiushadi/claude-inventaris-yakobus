<?php

namespace Tests\Feature\DemoData;

use App\Models\AssetLoan;
use App\Models\AssetMaintenanceSchedule;
use App\Support\Assets\Loans\LoanTiming;
use App\Support\Maintenance\MaintenanceDueTiming;
use App\Support\Maintenance\MaintenanceRecommendationQuery;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsDemoWorld;
use Tests\TestCase;

/**
 * Isi data contoh hasil `demo:seed` pada database segar (jalur D, checkpoint D.3d, G-360; katalog DM11, DM12,
 * DM15, DM16, DM19, DM20, DM23, DM24, DM25, DM26). Semua angka ditulis LITERAL (bukan dibaca dari `DemoCatalog`):
 * katalog kosong atau berubah diam-diam tidak boleh lulus. Waktu dibekukan Kamis 10 Desember 2026 pukul
 * 10.00 WIB kecuali disebut.
 */
class DemoSeedDataTest extends TestCase
{
    use BuildsDemoWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareDemoWorld();
    }

    private function seedDemo(): void
    {
        [$exit, $output] = $this->runDemoSeed();

        $this->assertSame(0, $exit, $output);
    }

    public function test_dm11_fresh_run_creates_exactly_the_planned_rows_per_tenant(): void
    {
        $this->seedDemo();

        $this->assertSame([
            'ruangan' => 14,
            'jenis_barang' => 25,
            'peminjam_eksternal' => 3,
            'aset' => 40,
            'riwayat_status' => 3,
            'pemindahan' => 8,
            'peminjaman_terbuka' => 3,
            'peminjaman_kembali' => 2,
            'jadwal' => 6,
            'catatan_pemeliharaan' => 4,
            'draft_aset' => 0,
        ], $this->tenantCounts('SY'));

        $this->assertSame([
            'ruangan' => 3,
            'jenis_barang' => 8,
            'peminjam_eksternal' => 1,
            'aset' => 8,
            'riwayat_status' => 1,
            'pemindahan' => 1,
            'peminjaman_terbuka' => 1,
            'peminjaman_kembali' => 0,
            'jadwal' => 1,
            'catatan_pemeliharaan' => 1,
            'draft_aset' => 0,
        ], $this->tenantCounts('JP'));

        $this->assertSame([
            'ruangan' => 3,
            'jenis_barang' => 8,
            'peminjam_eksternal' => 1,
            'aset' => 8,
            'riwayat_status' => 0,
            'pemindahan' => 1,
            'peminjaman_terbuka' => 1,
            'peminjaman_kembali' => 0,
            'jadwal' => 1,
            'catatan_pemeliharaan' => 1,
            'draft_aset' => 0,
        ], $this->tenantCounts('AG'));

        $this->assertSame(0, DB::table('inter_tenant_transfers')->count(), 'Peminjaman hanya ke Peminjam eksternal: Buku antar tenant tidak tersentuh.');
    }

    public function test_dm11_the_run_leaves_shared_masters_untouched(): void
    {
        $partners = DB::table('partners')->orderBy('id')->get()->all();
        $donors = DB::table('donors')->orderBy('id')->get()->all();
        $audit = DB::table('shared_master_audit_logs')->count();

        $this->seedDemo();

        $this->assertEquals($partners, DB::table('partners')->orderBy('id')->get()->all());
        $this->assertEquals($donors, DB::table('donors')->orderBy('id')->get()->all());
        $this->assertSame($audit, DB::table('shared_master_audit_logs')->count());
        $this->assertSame(0, DB::table('assets')->whereNotNull('active_purchase_order_id')->count());
    }

    public function test_dm12_asset_numbers_follow_the_format_and_run_without_gaps(): void
    {
        $this->seedDemo();

        $rows = DB::table('assets')
            ->join('tenants', 'tenants.id', '=', 'assets.tenant_id')
            ->join('master_categories', 'master_categories.id', '=', 'assets.master_category_id')
            ->select('assets.asset_number', 'assets.acquired_year', 'tenants.code as tenant_code', 'master_categories.code as category_code')
            ->get();

        $this->assertCount(56, $rows);
        $this->assertCount(56, $rows->pluck('asset_number')->unique(), 'Nomor aset harus unik.');

        $sequences = [];

        foreach ($rows as $row) {
            $this->assertSame(1, preg_match('/^(SY|JP|AG)-(\d{3})-(\d{6})-(\d{4})$/', $row->asset_number, $m), $row->asset_number);
            $this->assertSame($row->tenant_code, $m[1]);
            $this->assertSame($row->category_code, $m[2]);
            $this->assertSame((string) $row->acquired_year, $m[4]);
            $sequences["{$m[1]}-{$m[2]}"][] = (int) $m[3];
        }

        $counts = array_map('count', $sequences);
        ksort($counts);

        $this->assertSame([
            'AG-010' => 2,
            'AG-030' => 3,
            'AG-070' => 1,
            'AG-110' => 2,
            'JP-010' => 1,
            'JP-030' => 4,
            'JP-070' => 2,
            'JP-100' => 1,
            'SY-010' => 15,
            'SY-030' => 13,
            'SY-040' => 1,
            'SY-060' => 1,
            'SY-070' => 7,
            'SY-090' => 1,
            'SY-100' => 1,
            'SY-140' => 1,
        ], $counts);

        foreach ($sequences as $group => $numbers) {
            sort($numbers);
            $this->assertSame(range(1, count($numbers)), $numbers, "Urutan {$group} harus 1..n tanpa lubang.");
        }
    }

    public function test_dm12_known_assets_get_the_expected_numbers_and_the_bulk_is_consecutive(): void
    {
        $this->seedDemo();

        $numbers = fn (string $note): array => DB::table('assets')->where('name_note', $note)->orderBy('asset_number')->pluck('asset_number')->all();

        $this->assertSame(['SY-070-000001-2014'], $numbers('[CONTOH] Kasula putih'));
        $this->assertSame(['SY-070-000002-2016'], $numbers('[CONTOH] Alba imam'));
        $this->assertSame(['SY-010-000001-2018'], $numbers('[CONTOH] Kursi lipat A'));

        $bulk = $numbers('[CONTOH] Kursi umat');
        $this->assertSame([
            'SY-010-000006-2020', 'SY-010-000007-2020', 'SY-010-000008-2020', 'SY-010-000009-2020', 'SY-010-000010-2020',
            'SY-010-000011-2020', 'SY-010-000012-2020', 'SY-010-000013-2020', 'SY-010-000014-2020', 'SY-010-000015-2020',
        ], $bulk);
    }

    public function test_dm15_exactly_one_loan_is_overdue_by_five_days_and_two_are_returned(): void
    {
        $this->seedDemo();
        $this->actInTenant('SY');

        $timing = new LoanTiming;
        $states = [];

        foreach (AssetLoan::query()->orderBy('loan_date')->get() as $loan) {
            $result = $timing->evaluate($loan);
            $states[] = [$result->state->value, $result->daysOverdue, $result->daysRemaining];
        }

        $this->assertSame([
            ['returned', null, null],
            ['returned', null, null],
            ['overdue', 5, null],
            ['running', null, 9],
            ['running', null, 10],
        ], $states);
        $this->assertSame(1, AssetLoan::query()->overdue('2026-12-10')->count());

        $this->actInTenant('JP');
        $this->assertSame(1, AssetLoan::query()->open()->count());
        $this->assertSame(0, AssetLoan::query()->overdue('2026-12-10')->count());

        $this->actInTenant('AG');
        $this->assertSame(1, AssetLoan::query()->open()->count());
        $this->assertSame(0, AssetLoan::query()->overdue('2026-12-10')->count());
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function monthDays(): array
    {
        return [
            'tengah bulan' => ['2026-12-10 03:00:00', '2026-12-10', 'upcoming'],
            'awal bulan' => ['2026-12-01 03:00:00', '2026-12-01', 'upcoming'],
            'pekan terakhir bulan (batas hari terakhir bulan mulai berlaku)' => ['2026-12-24 03:00:00', '2026-12-24', 'upcoming'],
            'hari terakhir bulan' => ['2026-12-31 03:00:00', '2026-12-31', 'due'],
        ];
    }

    #[DataProvider('monthDays')]
    public function test_dm16_this_month_bucket_never_slips_into_next_month(string $now, string $todayWib, string $expectedState): void
    {
        $this->travelTo(CarbonImmutable::parse($now, 'UTC'));
        $this->seedDemo();
        $this->actInTenant('SY');

        $query = new MaintenanceRecommendationQuery;
        $timing = new MaintenanceDueTiming;

        $this->assertSame(2, $query->total($query->dueThisMonth($todayWib)), 'Dua jadwal jatuh tempo bulan ini.');
        $this->assertSame(2, $query->total($query->overdue($todayWib)), 'Dua jadwal terlambat.');

        // Penilai per baris sepakat dengan scope per kueri.
        $states = [];

        foreach (AssetMaintenanceSchedule::query()->get() as $schedule) {
            $states[] = $timing->evaluate($schedule, false)->state->value;
        }

        $expected = ['later', 'later', 'overdue', 'overdue', $expectedState, $expectedState];
        sort($states);
        sort($expected);
        $this->assertSame($expected, $states);
    }

    /**
     * @return array<string, array{string, string, string, string}> [waktu jalan (UTC), hari jalan WIB, waktu presentasi (UTC), hari presentasi WIB]
     */
    public static function presentationDays(): array
    {
        return [
            'jalan 3 Desember, presentasi 10 Desember' => ['2026-12-03 03:00:00', '2026-12-03', '2026-12-10 03:00:00', '2026-12-10'],
            'jalan 10 Desember, presentasi 17 Desember' => ['2026-12-10 03:00:00', '2026-12-10', '2026-12-17 03:00:00', '2026-12-17'],
            'jalan 24 Desember, presentasi 31 Desember (batas akhir bulan)' => ['2026-12-24 03:00:00', '2026-12-24', '2026-12-31 03:00:00', '2026-12-31'],
        ];
    }

    #[DataProvider('presentationDays')]
    public function test_dm26_the_late_counts_are_unchanged_seven_days_after_the_run(string $runNow, string $runDay, string $presentationNow, string $presentationDay): void
    {
        // Keputusan pemilik Q10: jalankan paling lama sekitar 7 hari sebelum presentasi. Peminjaman tepat waktu dan
        // jadwal "bulan ini" harus masih tepat waktu pada hari jalan + 7; yang terlambat sengaja tetap terlambat.
        $this->travelTo(CarbonImmutable::parse($runNow, 'UTC'));
        $this->seedDemo();
        $this->actInTenant('SY');

        $query = new MaintenanceRecommendationQuery;
        $timing = new LoanTiming;

        $this->assertSame(2, $query->total($query->dueThisMonth($runDay)), "Hari jalan {$runDay}: dua jadwal jatuh tempo bulan ini.");
        $this->assertSame(2, $query->total($query->overdue($runDay)), "Hari jalan {$runDay}: dua jadwal terlambat.");
        $this->assertSame(1, AssetLoan::query()->overdue($runDay)->count(), "Hari jalan {$runDay}: satu peminjaman terlambat.");

        $this->travelTo(CarbonImmutable::parse($presentationNow, 'UTC'));

        $this->assertSame(2, $query->total($query->dueThisMonth($presentationDay)), "Hari presentasi {$presentationDay}: kelompok bulan ini tidak menjadi terlambat.");
        $this->assertSame(2, $query->total($query->overdue($presentationDay)), "Hari presentasi {$presentationDay}: tetap dua jadwal terlambat.");
        $this->assertSame(1, AssetLoan::query()->overdue($presentationDay)->count(), "Hari presentasi {$presentationDay}: tetap satu peminjaman terlambat.");

        $states = ['overdue' => 0, 'returned' => 0, 'running' => 0];

        foreach (AssetLoan::query()->get() as $loan) {
            $states[$timing->evaluate($loan)->state->value]++;
        }

        $this->assertSame(['overdue' => 1, 'returned' => 2, 'running' => 2], $states, 'Peminjaman SY: 1 terlambat, 2 kembali, 2 berjalan.');

        $this->actInTenant('JP');
        $this->assertSame(1, AssetLoan::query()->open()->count());
        $this->assertSame(0, AssetLoan::query()->overdue($presentationDay)->count(), 'JP: peminjaman tepat waktu belum terlambat.');

        $this->actInTenant('AG');
        $this->assertSame(1, AssetLoan::query()->open()->count());
        $this->assertSame(0, AssetLoan::query()->overdue($presentationDay)->count(), 'AG: peminjaman tepat waktu belum terlambat.');
    }

    public function test_dm16_exact_due_dates_on_the_default_day(): void
    {
        $this->seedDemo();
        $this->actInTenant('SY');

        $dues = [];

        foreach (AssetMaintenanceSchedule::query()->with('asset')->get() as $schedule) {
            $dues[$schedule->asset->name_note] = $schedule->next_due_at?->toDateString();
        }

        ksort($dues);

        $this->assertSame([
            '[CONTOH] AC split aula' => '2026-11-28',
            '[CONTOH] AC split ruang rapat' => '2026-12-18',
            '[CONTOH] APAR ruang umat' => '2026-12-18',
            '[CONTOH] Genset gereja' => '2026-12-06',
            '[CONTOH] Kamera CCTV area parkir' => '2027-05-20',
            '[CONTOH] Organ elektrik koor' => '2027-03-10',
        ], $dues);

        $cctv = AssetMaintenanceSchedule::query()->whereHas('asset', fn ($asset) => $asset->where('name_note', '[CONTOH] Kamera CCTV area parkir'))->firstOrFail();
        $this->assertSame('2026-11-30', $cctv->last_maintained_at?->toDateString(), 'Catatan yang memajukan jadwal menetapkan pemeliharaan terakhir.');
    }

    public function test_dm19_only_the_planned_assets_have_a_status_history_with_the_marker(): void
    {
        $this->seedDemo();

        $history = DB::table('asset_status_histories')
            ->join('assets', 'assets.id', '=', 'asset_status_histories.asset_id')
            ->join('master_statuses as to_status', 'to_status.id', '=', 'asset_status_histories.to_status_id')
            ->join('tenants', 'tenants.id', '=', 'assets.tenant_id')
            ->orderBy('tenants.code')->orderBy('assets.name_note')
            ->select('tenants.code as tenant', 'assets.name_note', 'to_status.code as status', 'asset_status_histories.source_type', 'asset_status_histories.note')
            ->get();

        $this->assertCount(4, $history);
        $this->assertSame(
            [
                ['JP', '[CONTOH] Mikrofon nirkabel kapel', 'RUSAK_RINGAN'],
                ['SY', '[CONTOH] AC split ruang rapat', 'RUSAK_RINGAN'],
                ['SY', '[CONTOH] Kipas angin sekretariat', 'RUSAK_RINGAN'],
                ['SY', '[CONTOH] Printer sekretariat', 'RUSAK_BERAT'],
            ],
            $history->map(fn ($row): array => [$row->tenant, $row->name_note, $row->status])->all(),
        );

        foreach ($history as $row) {
            $this->assertSame('manual', $row->source_type);
            $this->assertStringStartsWith('[CONTOH] ', $row->note);
        }

        $this->assertSame(0, DB::table('assets')->where('tenant_id', $this->tenantId('AG'))->where('master_status_id', '!=', DB::table('master_statuses')->where('code', 'BAIK')->value('id'))->count());
        $this->assertSame(52, DB::table('assets')->where('master_status_id', DB::table('master_statuses')->where('code', 'BAIK')->value('id'))->count());
    }

    public function test_dm20_every_row_belongs_to_the_tenant_of_its_asset_and_the_context_is_restored(): void
    {
        $context = app(TenantContext::class);
        $this->assertNull($context->idOrNull());

        $this->seedDemo();

        $this->assertNull($context->idOrNull(), 'Konteks tenant harus kembali kosong.');

        foreach (['asset_transfers', 'asset_loans', 'asset_maintenances', 'asset_maintenance_schedules', 'asset_status_histories'] as $table) {
            $this->assertSame(0, DB::table($table)->whereNull('tenant_id')->count(), $table);
            $this->assertSame(
                0,
                DB::table($table)->join('assets', 'assets.id', '=', "{$table}.asset_id")->whereColumn("{$table}.tenant_id", '!=', 'assets.tenant_id')->count(),
                "{$table}: tenant baris harus sama dengan tenant asetnya.",
            );
        }

        $this->assertSame(0, DB::table('asset_loans')
            ->join('assets', 'assets.id', '=', 'asset_loans.asset_id')
            ->join('borrowers', 'borrowers.id', '=', 'asset_loans.borrower_id')
            ->whereColumn('borrowers.tenant_id', '!=', 'assets.tenant_id')->count());
        $this->assertSame(0, DB::table('asset_loans')->join('borrowers', 'borrowers.id', '=', 'asset_loans.borrower_id')->whereNotNull('borrowers.internal_tenant_id')->count(), 'Peminjam data contoh selalu eksternal.');

        $this->assertSame(0, DB::table('asset_transfers')
            ->join('locations as to_room', 'to_room.id', '=', 'asset_transfers.to_location_id')
            ->join('locations as from_room', 'from_room.id', '=', 'asset_transfers.from_location_id')
            ->where(fn ($query) => $query->whereColumn('to_room.tenant_id', '!=', 'asset_transfers.tenant_id')->orWhereColumn('from_room.tenant_id', '!=', 'asset_transfers.tenant_id'))
            ->count());

        $this->assertSame(0, DB::table('assets')
            ->join('locations', 'locations.id', '=', 'assets.location_id')
            ->whereColumn('locations.tenant_id', '!=', 'assets.tenant_id')->count());

        foreach (['master_items', 'borrowers'] as $table) {
            $this->assertSame(0, DB::table($table)->whereNull('tenant_id')->count(), $table);
        }
    }

    public function test_dm20_a_context_that_was_already_set_is_put_back_exactly(): void
    {
        $this->actInTenant('JP');
        $jp = $this->tenantId('JP');

        $this->seedDemo();

        $this->assertSame($jp, app(TenantContext::class)->idOrNull());
    }

    public function test_dm23_no_files_are_written(): void
    {
        $this->seedDemo();

        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(0, DB::table('asset_photos')->count());
        $this->assertSame(0, DB::table('asset_maintenances')->whereNotNull('photo_before_path')->orWhereNotNull('photo_after_path')->count());
        $this->assertSame(0, DB::table('assets')->whereNotNull('invoice_path')->count());
    }

    public function test_dm24_room_qr_addresses_use_the_app_url_and_room_numbers_follow_the_format(): void
    {
        $this->seedDemo();

        $rooms = DB::table('locations')->where('tenant_id', $this->tenantId('SY'))->where('level', 'ruangan')->where('code', '!=', '99')->get();
        $this->assertCount(14, $rooms);

        foreach ($rooms as $room) {
            $this->assertStringStartsWith('https://staging.test/', $room->qr_url);
            $this->assertSame(1, preg_match('/^SY-(10|20|30|40|50)-\d{2}$/', $room->room_number));
        }

        $this->assertSame('SY-30-20', DB::table('locations')->where('name', 'Sakristi')->where('tenant_id', $this->tenantId('SY'))->value('room_number'));
        $this->assertSame('JP-70-10', DB::table('locations')->where('name', 'Ruang Kapel')->value('room_number'));
        $this->assertSame('AG-60-30', DB::table('locations')->where('name', 'Gudang Stasi')->value('room_number'));
    }

    public function test_dm25_the_actor_is_inventaris_in_sy_and_admin_in_jp_and_ag(): void
    {
        $this->seedDemo();

        $inventaris = $this->userId('inventaris');
        $admin = $this->userId('admin');

        $expected = ['SY' => $inventaris, 'JP' => $admin, 'AG' => $admin];

        foreach ($expected as $code => $userId) {
            $tenant = $this->tenantId($code);

            $this->assertSame([$userId], DB::table('assets')->where('tenant_id', $tenant)->distinct()->pluck('created_by')->all(), "assets {$code}");
            $this->assertSame([$userId], DB::table('assets')->where('tenant_id', $tenant)->distinct()->pluck('updated_by')->all(), "assets.updated_by {$code}");
            $this->assertSame([$userId], DB::table('asset_transfers')->where('tenant_id', $tenant)->distinct()->pluck('created_by')->all(), "asset_transfers {$code}");
            $this->assertSame([$userId], DB::table('asset_loans')->where('tenant_id', $tenant)->distinct()->pluck('created_by')->all(), "asset_loans {$code}");
            $this->assertSame([$userId], DB::table('asset_maintenances')->where('tenant_id', $tenant)->distinct()->pluck('created_by')->all(), "asset_maintenances {$code}");
            $this->assertSame([$userId], DB::table('asset_maintenance_schedules')->where('tenant_id', $tenant)->distinct()->pluck('created_by')->all(), "asset_maintenance_schedules {$code}");
        }
    }
}
