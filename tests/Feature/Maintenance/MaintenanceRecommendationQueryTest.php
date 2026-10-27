<?php

namespace Tests\Feature\Maintenance;

use App\Enums\MaintenanceDueState;
use App\Models\Asset;
use App\Models\AssetMaintenanceSchedule;
use App\Models\MasterStatus;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Maintenance\MaintenanceDueTiming;
use App\Support\Maintenance\MaintenanceRecommendationQuery;
use App\Support\Maintenance\MaintenanceScheduleEditor;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\PreparesChildItemTests;
use Tests\TestCase;

/**
 * Checkpoint 6.4a (T4 sampai T9 dan T11; G-204, K-1 sampai K-3) -- kueri rekomendasi baca-saja:
 * scope `AssetMaintenanceScheduleBuilder` (`recommendable()`, `dueInMonth()`, `overdue()`) sepakat dengan
 * penilai tunggal {@see MaintenanceDueTiming}, saringan status milik proses, isolasi tenant, urutan dan
 * paginasi, serta jumlah query yang tidak tumbuh per baris. "Sekarang" dibekukan 15 Oktober 2026 10.00 WIB.
 */
class MaintenanceRecommendationQueryTest extends TestCase
{
    use PreparesChildItemTests, RefreshDatabase;

    private const TODAY = '2026-10-15';

    /** @var array<string, Asset> aset dasar per tenant: rujukan Jenis Barang/Ruangan dipakai ulang (pabrik Ruangan hanya punya 10 kode unik per proses uji) */
    private array $bases = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedChildItemWorld();
        app(TenantContext::class)->set($this->tenant);
        $this->travelTo(CarbonImmutable::parse('2026-10-15 03:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    /**
     * Aset BARU (id berbeda) yang memakai ulang rujukan aset dasar tenantnya.
     */
    private function makeAsset(MasterStatus|string $status = 'BAIK', ?Tenant $tenant = null): Asset
    {
        $tenant ??= $this->tenant;
        $base = $this->bases[$tenant->id] ??= $this->asset([], $tenant);
        $statusId = $status instanceof MasterStatus ? $status->id : $this->statusOf($status)->id;

        return Asset::factory()->create([
            'tenant_id' => $tenant->id,
            'master_category_id' => $base->master_category_id,
            'master_item_id' => $base->master_item_id,
            'location_id' => $base->location_id,
            'division_id' => $base->division_id,
            'master_status_id' => $statusId,
        ]);
    }

    private function schedule(Asset $asset, ?string $due, bool $active = true): AssetMaintenanceSchedule
    {
        return AssetMaintenanceSchedule::factory()->create([
            'asset_id' => $asset->id,
            'next_due_at' => $due,
            'is_active' => $active,
        ]);
    }

    /**
     * @return list<string>
     */
    private function sorted(iterable $ids): array
    {
        $list = [];

        foreach ($ids as $id) {
            $list[] = (string) $id;
        }

        sort($list);

        return $list;
    }

    /**
     * @return list<string>
     */
    private function dueInMonthAssetIds(): array
    {
        return $this->sorted(AssetMaintenanceSchedule::query()->recommendable()->dueInMonth(self::TODAY)->pluck('asset_id'));
    }

    /**
     * @return list<string>
     */
    private function overdueAssetIds(): array
    {
        return $this->sorted(AssetMaintenanceSchedule::query()->recommendable()->overdue(self::TODAY)->pluck('asset_id'));
    }

    // T4
    public function test_t4_the_month_window_is_today_through_the_last_day_of_the_month(): void
    {
        $assets = [];
        foreach (['2026-09-30', '2026-10-14', '2026-10-15', '2026-10-16', '2026-10-31', '2026-11-01', '2026-12-15'] as $due) {
            $assets[$due] = $this->makeAsset();
            $this->schedule($assets[$due], $due);
        }
        $this->assertCount(7, array_unique(array_map(fn (Asset $asset): string => $asset->id, $assets)), 'Setiap jadwal di aset yang berbeda.');

        $this->assertSame(
            $this->sorted([$assets['2026-10-15']->id, $assets['2026-10-16']->id, $assets['2026-10-31']->id]),
            $this->dueInMonthAssetIds(),
        );
        $this->assertSame(
            $this->sorted([$assets['2026-09-30']->id, $assets['2026-10-14']->id]),
            $this->overdueAssetIds(),
        );
    }

    public function test_t4_the_stored_shape_of_next_due_at_is_what_the_boundary_comparisons_assume(): void
    {
        $asset = $this->makeAsset();
        $viaFactory = $this->schedule($asset, '2026-10-31');
        $viaEditor = app(MaintenanceScheduleEditor::class)->save($this->makeAsset(), [
            'interval_type' => 'month', 'interval_value' => 1, 'interval_basis' => 'due', 'next_due_at' => '2026-10-31',
        ], User::factory()->create());

        $expected = DB::getDriverName() === 'sqlite' ? '2026-10-31 00:00:00' : '2026-10-31';

        foreach ([$viaFactory, $viaEditor] as $schedule) {
            $raw = DB::table('asset_maintenance_schedules')->where('id', $schedule->id)->value('next_due_at');
            $this->assertSame($expected, $raw);
        }

        // Alasan HANYA `>=` dan `<`: bentuk SQLite (dengan jam) tidak bisa membedakan `<` dari `<=` pada literal Y-m-d;
        // bukti batas tanggal ada di grup `mysql` (MaintenanceRecommendationMySqlTest).
        $this->assertCount(2, $this->dueInMonthAssetIds(), 'Hari terakhir bulan masuk "Bulan Berjalan" di kedua bentuk simpanan.');
    }

    // T5
    public function test_t5_the_row_judge_and_the_query_scopes_agree_on_every_combination(): void
    {
        $custom = MasterStatus::factory()->create(['mengunci_transaksi' => true, 'is_system' => false]);
        $timing = app(MaintenanceDueTiming::class);
        $dates = ['2026-09-30', '2026-10-14', '2026-10-15', '2026-10-16', '2026-10-31', '2026-11-01'];

        $expectedMonth = [];
        $expectedOverdue = [];
        $rows = 0;

        foreach ($dates as $due) {
            foreach ([['BAIK', true], ['HILANG', true], [$custom, true], ['BAIK', false]] as [$status, $active]) {
                $asset = $this->makeAsset($status);
                $schedule = $this->schedule($asset, $due, $active)->fresh();
                $state = $timing->evaluate($schedule, $asset->fresh()->status->isOwnedByProcess())->state;
                $rows++;

                if (in_array($state, [MaintenanceDueState::Due, MaintenanceDueState::Upcoming], true)) {
                    $expectedMonth[] = $asset->id;
                }

                if ($state === MaintenanceDueState::Overdue) {
                    $expectedOverdue[] = $asset->id;
                }
            }
        }

        $this->assertSame(24, $rows);
        $this->assertNotEmpty($expectedMonth);
        $this->assertNotEmpty($expectedOverdue);
        $this->assertSame($this->sorted($expectedMonth), $this->dueInMonthAssetIds());
        $this->assertSame($this->sorted($expectedOverdue), $this->overdueAssetIds());
    }

    // T6
    public function test_t6_only_process_owned_statuses_are_left_out(): void
    {
        $lockingCustom = MasterStatus::factory()->create(['name' => 'Kustom Mengunci', 'mengunci_transaksi' => true, 'is_system' => false]);
        $plainCustom = MasterStatus::factory()->create(['name' => 'Kustom Biasa']);
        $discardedCustom = MasterStatus::factory()->create(['name' => 'Kustom Terbuang']);
        $discardedCustom->delete();

        $shown = [];
        foreach (['BAIK', 'RUSAK_RINGAN', 'RUSAK_BERAT', $lockingCustom, $plainCustom, $discardedCustom] as $status) {
            $asset = $this->makeAsset($status);
            $this->schedule($asset, self::TODAY);
            $shown[] = $asset->id;
        }

        $hidden = [];
        foreach (['HILANG', 'DALAM_PROSES_PENGHAPUSAN', 'DIHAPUS', 'DIHIBAHKAN', 'NONAKTIF_DIGANTI'] as $code) {
            $asset = $this->makeAsset($code);
            $this->schedule($asset, self::TODAY);
            $hidden[] = $asset->id;
        }

        $this->assertCount(11, array_unique([...$shown, ...$hidden]), 'Sebelas aset berbeda.');
        $this->assertSame($this->sorted($shown), $this->dueInMonthAssetIds());
    }

    public function test_t6_the_scope_agrees_with_is_owned_by_process_for_every_status(): void
    {
        MasterStatus::factory()->create(['mengunci_transaksi' => true, 'is_system' => false]);
        MasterStatus::factory()->create(['mengunci_transaksi' => false, 'is_system' => false]);
        $trashed = MasterStatus::factory()->create(['mengunci_transaksi' => true, 'is_system' => false]);
        $trashed->delete();

        $viaScope = MasterStatus::query()->ownedByProcess()->pluck('id')->all();
        $viaMethod = MasterStatus::withTrashed()->get()->filter(fn (MasterStatus $status): bool => $status->isOwnedByProcess())->pluck('id')->all();

        sort($viaScope);
        sort($viaMethod);

        $this->assertCount(5, $viaMethod, 'Lima status bawaan milik proses.');
        $this->assertSame($viaMethod, $viaScope);
    }

    public function test_t6_a_process_owned_status_that_was_soft_deleted_still_excludes_its_assets(): void
    {
        // Status bawaan tak dapat dibuang lewat model (BR-09); dibuang di luar event model untuk membuktikan `withTrashed`.
        $asset = $this->makeAsset('DALAM_PROSES_PENGHAPUSAN');
        $this->schedule($asset, self::TODAY);
        DB::table('master_statuses')->where('code', 'DALAM_PROSES_PENGHAPUSAN')->update(['deleted_at' => now()]);

        $this->assertSame([], $this->dueInMonthAssetIds());
    }

    // T7
    public function test_t7_the_active_tenant_sees_only_its_own_schedules(): void
    {
        foreach (range(1, 2) as $ignored) {
            $this->schedule($this->makeAsset(), self::TODAY);
        }

        app(TenantContext::class)->set($this->other);
        foreach (range(1, 3) as $ignored) {
            $this->schedule($this->makeAsset(tenant: $this->other), self::TODAY);
        }

        $this->assertSame(2, AssetMaintenanceSchedule::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->count());
        $this->assertSame(3, AssetMaintenanceSchedule::query()->withoutGlobalScopes()->where('tenant_id', $this->other->id)->count());

        $query = app(MaintenanceRecommendationQuery::class);
        // Kontrol positif: konteks JP melihat tiga jadwalnya.
        $this->assertSame(3, $query->total($query->dueThisMonth()));

        app(TenantContext::class)->set($this->tenant);
        $this->assertSame(2, $query->total($query->dueThisMonth()));
        $this->assertSame(2, $query->dueThisMonth()->get()->count());
    }

    // T8
    public function test_t8_order_is_due_date_then_asset_number_then_id_and_pages_hold_25(): void
    {
        $query = app(MaintenanceRecommendationQuery::class);

        foreach (range(1, 10) as $ignored) {
            $this->schedule($this->makeAsset(), '2026-10-20');
        }
        foreach (range(1, 20) as $index) {
            $this->schedule($this->makeAsset(), sprintf('2026-10-%02d', 15 + ($index % 15)));
        }

        $all = AssetMaintenanceSchedule::query()->with('asset:id,asset_number')->get();
        $this->assertCount(30, $all);
        $expected = $all->sort(function (AssetMaintenanceSchedule $a, AssetMaintenanceSchedule $b): int {
            return [$a->next_due_at->toDateString(), $a->asset->asset_number, $a->id] <=> [$b->next_due_at->toDateString(), $b->asset->asset_number, $b->id];
        })->pluck('id')->values()->all();

        $first = $query->paginate($query->dueThisMonth(), 1);
        $second = $query->paginate($query->dueThisMonth(), 2);

        $this->assertSame(30, $first->total());
        $this->assertCount(25, $first->items());
        $this->assertCount(5, $second->items());
        $this->assertSame($expected, [...$first->pluck('id')->all(), ...$second->pluck('id')->all()]);
        $this->assertSame(30, $query->total($query->dueThisMonth()));
    }

    // S2: "hari ini" dibekukan SEKALI oleh pemanggil dan dipakai kedua bagian.
    public function test_s2_an_explicit_today_overrides_the_default_for_both_parts(): void
    {
        $query = app(MaintenanceRecommendationQuery::class);
        $a = $this->schedule($this->makeAsset(), '2026-10-15');
        $b = $this->schedule($this->makeAsset(), '2026-10-20');

        // Bawaan: hari ini 15 Okt -> keduanya bulan berjalan, tidak ada yang terlewat.
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $query->dueThisMonth()->pluck('id')->all());
        $this->assertSame([], $query->overdue()->pluck('id')->all());

        // Dibekukan 20 Okt: 15 Okt sudah terlewat, 20 Okt jatuh tempo hari itu.
        $this->assertSame([$b->id], $query->dueThisMonth('2026-10-20')->pluck('id')->all());
        $this->assertSame([$a->id], $query->overdue('2026-10-20')->pluck('id')->all());
    }

    // S3: dua bagian pada satu halaman memakai nama halaman berbeda.
    public function test_s3_each_part_can_use_its_own_page_name(): void
    {
        $query = app(MaintenanceRecommendationQuery::class);

        foreach (range(1, 27) as $index) {
            $this->schedule($this->makeAsset(), $index <= 26 ? '2026-10-20' : '2026-09-01');
        }

        $month = $query->paginate($query->dueThisMonth(), 2, pageName: 'bulan_page');
        $late = $query->paginate($query->overdue(), 1, pageName: 'lewat_page');

        $this->assertSame('bulan_page', $month->getPageName());
        $this->assertSame('lewat_page', $late->getPageName());
        $this->assertCount(1, $month->items(), '26 baris bulan ini: halaman 2 berisi 1.');
        $this->assertCount(1, $late->items());
        $this->assertStringContainsString('bulan_page=1', (string) $month->url(1));
    }

    // S1: relasi aset dimuat penuh, bukan daftar kolom terbatas (kolom lain tidak boleh null diam-diam).
    public function test_s1_the_asset_relation_is_loaded_with_all_its_columns(): void
    {
        $query = app(MaintenanceRecommendationQuery::class);
        $asset = $this->makeAsset();
        $this->schedule($asset, self::TODAY);

        $loaded = $query->dueThisMonth()->get()->first()->asset;

        foreach (['is_on_loan', 'name_note', 'division_id', 'imported_without_photo'] as $column) {
            $this->assertArrayHasKey($column, $loaded->getAttributes(), $column);
        }
        $this->assertSame($asset->division_id, $loaded->division_id);
    }

    public function test_t8_the_overdue_part_is_ordered_oldest_first(): void
    {
        $query = app(MaintenanceRecommendationQuery::class);
        $newer = $this->schedule($this->makeAsset(), '2026-10-10');
        $oldest = $this->schedule($this->makeAsset(), '2026-08-01');
        $middle = $this->schedule($this->makeAsset(), '2026-09-15');
        $this->schedule($this->makeAsset(), self::TODAY);

        $this->assertSame([$oldest->id, $middle->id, $newer->id], $query->overdue()->get()->pluck('id')->all());
    }

    // T9
    public function test_t9_assets_without_an_active_dated_schedule_are_in_no_part(): void
    {
        // Aset yang kategorinya "Perlu Jadwal" tetapi tanpa jadwal tidak punya baris jadwal sama sekali.
        $this->makeAsset();
        $this->schedule($this->makeAsset(), '2026-09-01', active: false);
        $this->schedule($this->makeAsset(), null, active: false);
        $this->schedule($this->makeAsset(), null, active: true);

        $query = app(MaintenanceRecommendationQuery::class);

        $this->assertSame(0, $query->total($query->dueThisMonth()));
        $this->assertSame(0, $query->total($query->overdue()));
        $this->assertSame([], $this->dueInMonthAssetIds());
        // `recommendable()` sendiri (tanpa batas tanggal) juga menolak jadwal nonaktif dan yang tenggatnya kosong.
        $this->assertSame(0, AssetMaintenanceSchedule::query()->recommendable()->count());
        $this->assertSame([], $this->overdueAssetIds());
    }

    // T11
    public function test_t11_the_number_of_queries_does_not_grow_with_the_number_of_rows(): void
    {
        $query = app(MaintenanceRecommendationQuery::class);
        $this->schedule($this->makeAsset(), self::TODAY);

        $one = $this->readCount($query);

        foreach (range(1, 11) as $ignored) {
            $this->schedule($this->makeAsset(), self::TODAY);
        }

        $this->assertSame(12, $query->total($query->dueThisMonth()));
        $this->assertSame($one, $this->readCount($query));
    }

    private function readCount(MaintenanceRecommendationQuery $query): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        foreach ($query->paginate($query->dueThisMonth()) as $row) {
            // Relasi yang dibutuhkan pembentuk label baris 6.4b; bila belum dimuat, setiap baris menambah kueri.
            [$row->asset->item->name, $row->asset->item->category->name, $row->asset->category->name, $row->asset->location->name, $row->asset->status->name];
        }

        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }
}
