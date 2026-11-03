<?php

namespace Tests\Feature\Maintenance;

use App\Http\Controllers\DashboardController;
use App\Models\Asset;
use App\Models\AssetMaintenanceSchedule;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Maintenance\MaintenanceRecommendationQuery;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\Concerns\LoadsDeferredInertiaProps;
use Tests\Concerns\PreparesChildItemTests;
use Tests\TestCase;

/**
 * Checkpoint 6.4b (P1 sampai P10; K-4 sampai K-9) -- SCR-G01 Rekomendasi Pemeliharaan Rutin
 * (`maintenance.recommendations.index`): wewenang `maintenance.view`, bentuk prop tertunda (daftar putih
 * baris), isolasi tenant, halaman di luar jangkauan, jumlah query, tautan dashboard, teks, dan "hari ini"
 * yang dibekukan satu kali per permintaan. "Sekarang" dibekukan 15 Oktober 2026 10.00 WIB.
 */
class MaintenanceRecommendationScreenTest extends TestCase
{
    use LoadsDeferredInertiaProps, PreparesChildItemTests, RefreshDatabase;

    private const URL = '/maintenance/recommendations';

    private const KEYS = ['due_this_month', 'overdue'];

    /** @var array<string, Asset> aset dasar per tenant (rujukan dipakai ulang; pabrik Ruangan hanya punya 10 kode unik) */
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

    private function user(string $roleCode, ?Tenant $tenant = null): User
    {
        return $this->userWithRole($tenant ?? $this->tenant, Role::query()->where('code', $roleCode)->firstOrFail());
    }

    /**
     * @return array<string, string>
     */
    private function tenantSession(?Tenant $tenant = null): array
    {
        return [TenantContext::SESSION_KEY => ($tenant ?? $this->tenant)->id];
    }

    private function scheduleFor(string $due, ?Tenant $tenant = null, string $status = 'BAIK'): AssetMaintenanceSchedule
    {
        $tenant ??= $this->tenant;
        $base = $this->bases[$tenant->id] ??= $this->asset([], $tenant);
        $asset = Asset::factory()->create([
            'tenant_id' => $tenant->id,
            'master_category_id' => $base->master_category_id,
            'master_item_id' => $base->master_item_id,
            'location_id' => $base->location_id,
            'division_id' => $base->division_id,
            'master_status_id' => $this->statusOf($status)->id,
        ]);

        return AssetMaintenanceSchedule::factory()->create(['asset_id' => $asset->id, 'next_due_at' => $due]);
    }

    // P1
    /**
     * @return array<string, array{0: string}>
     */
    public static function allowedRoles(): array
    {
        return array_combine(
            ['admin', 'inventaris', 'sarpras', 'bendahara', 'sekretariat', 'romo'],
            array_map(fn (string $role): array => [$role], ['admin', 'inventaris', 'sarpras', 'bendahara', 'sekretariat', 'romo']),
        );
    }

    #[DataProvider('allowedRoles')]
    public function test_p1_roles_with_maintenance_view_can_open_the_screen(string $role): void
    {
        $this->actingAs($this->user($role))->withSession($this->tenantSession())->get(self::URL)->assertOk();
    }

    public function test_p1_the_auditor_a_custom_role_without_the_capability_and_a_guest_are_refused(): void
    {
        $this->actingAs($this->user('auditor'))->withSession($this->tenantSession())->get(self::URL)->assertForbidden();

        $custom = $this->userWithRole($this->tenant, $this->roleWith('kustom_tanpa_lihat', ['asset.view']));
        $this->actingAs($custom)->withSession($this->tenantSession())->get(self::URL)->assertForbidden();

        // Kontrol positif: role kustom yang memegang kapabilitasnya diterima.
        $holder = $this->userWithRole($this->tenant, $this->roleWith('kustom_lihat', ['maintenance.view']));
        $this->actingAs($holder)->withSession($this->tenantSession())->get(self::URL)->assertOk();

        auth()->logout();
        $this->flushSession();
        $this->get(self::URL)->assertRedirect('/login');
    }

    // P2
    public function test_p2_the_initial_response_carries_no_rows_and_each_row_has_exactly_the_whitelist(): void
    {
        $this->scheduleFor('2026-10-15');
        $screen = $this->loadScreen(self::URL, $this->user('admin'), $this->tenantSession(), self::KEYS);

        $row = $screen['props']['due_this_month']['data'][0];

        $this->assertSame(['asset', 'room_label', 'last_maintained_at', 'next_due_at', 'due_state', 'days_remaining', 'days_overdue'], array_keys($row));
        // 6.5b: kunci `in_active_purchase_order` (pilih-banyak Buat PO Rutin) dan `can.create_po` bertambah.
        $this->assertSame(['id', 'asset_number', 'name', 'in_active_purchase_order'], array_keys($row['asset']));
        $this->assertSame('due', $row['due_state']);
        $this->assertSame(0, $row['days_remaining']);
        $this->assertSame(['view_asset' => true, 'create_po' => true], $screen['props']['can']);
        $this->assertSame([], $screen['props']['overdue']['data']);
    }

    public function test_p2_the_overdue_part_reports_the_days_late(): void
    {
        $this->scheduleFor('2026-10-10');
        $screen = $this->loadScreen(self::URL, $this->user('admin'), $this->tenantSession(), self::KEYS);

        $this->assertSame([], $screen['props']['due_this_month']['data']);
        $this->assertSame(['overdue', 5, null], [
            $screen['props']['overdue']['data'][0]['due_state'],
            $screen['props']['overdue']['data'][0]['days_overdue'],
            $screen['props']['overdue']['data'][0]['days_remaining'],
        ]);
    }

    // P3
    public function test_p3_a_tenant_never_loads_the_schedules_of_another(): void
    {
        $mineMonth = [];
        $mineOverdue = [];
        $theirMonth = [];
        $theirOverdue = [];
        foreach (range(1, 2) as $ignored) {
            $mineMonth[] = $this->scheduleFor('2026-10-15')->asset_id;
        }
        $mineOverdue[] = $this->scheduleFor('2026-10-10')->asset_id;
        foreach (range(1, 3) as $ignored) {
            $theirMonth[] = $this->scheduleFor('2026-10-15', $this->other)->asset_id;
        }
        $theirOverdue[] = $this->scheduleFor('2026-10-10', $this->other)->asset_id;

        $ids = fn (array $screen, string $part): array => collect($screen['props'][$part]['data'])->pluck('asset.id')->sort()->values()->all();
        $sorted = fn (array $list): array => collect($list)->sort()->values()->all();

        $mine = $this->loadScreen(self::URL, $this->user('admin'), $this->tenantSession(), self::KEYS);
        // Kontrol positif: tenant lain melihat jadwalnya sendiri.
        $theirs = $this->loadScreen(self::URL, $this->user('admin', $this->other), $this->tenantSession($this->other), self::KEYS);

        // Himpunan id aset persis (bukan hanya jumlah): tidak ada aset tenant lain di kedua bagian.
        $this->assertSame($sorted($mineMonth), $ids($mine, 'due_this_month'));
        $this->assertSame($sorted($mineOverdue), $ids($mine, 'overdue'));
        $this->assertSame($sorted($theirMonth), $ids($theirs, 'due_this_month'));
        $this->assertSame($sorted($theirOverdue), $ids($theirs, 'overdue'));
        $this->assertSame(2, $mine['props']['due_this_month']['total']);
        $this->assertSame(3, $theirs['props']['due_this_month']['total']);
    }

    // P4
    public function test_p4_a_page_beyond_the_last_is_redirected_to_the_last_page_of_that_part(): void
    {
        foreach (range(1, 30) as $ignored) {
            $this->scheduleFor('2026-10-20');
        }

        $this->actingAs($this->user('admin'))->withSession($this->tenantSession())->get(self::URL.'?month_page=9')
            ->assertRedirect(url(self::URL).'?month_page=2');
    }

    public function test_p4_the_overdue_part_is_redirected_on_its_own_and_keeps_the_other_part_page(): void
    {
        foreach (range(1, 30) as $ignored) {
            $this->scheduleFor('2026-10-01');
        }

        $this->actingAs($this->user('admin'))->withSession($this->tenantSession())->get(self::URL.'?overdue_page=9&month_page=1')
            ->assertRedirect(url(self::URL).'?overdue_page=2&month_page=1');
    }

    #[DataProvider('invalidPageValues')]
    public function test_p4_an_invalid_page_value_is_ignored_not_an_error(string $value): void
    {
        $this->scheduleFor('2026-10-20');

        $this->actingAs($this->user('admin'))->withSession($this->tenantSession())->get(self::URL.'?month_page='.$value)
            ->assertOk();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidPageValues(): array
    {
        return ['teks' => ['abc'], 'nol' => ['0'], 'negatif' => ['-3'], 'pecahan' => ['1.5']];
    }

    public function test_p4_page_one_needs_no_extra_count_query_on_the_initial_request(): void
    {
        $this->scheduleFor('2026-10-20');
        $this->actingAs($this->user('admin'))->withSession($this->tenantSession())->get(self::URL)->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(self::URL)->assertOk();
        DB::disableQueryLog();

        $counts = array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $sql): bool => str_contains($sql, 'asset_maintenance_schedules') && str_contains($sql, 'count('));
        $this->assertSame([], array_values($counts), 'Halaman 1 tidak boleh menjalankan COUNT jadwal pada permintaan awal.');
    }

    // P5
    public function test_p5_the_number_of_queries_does_not_grow_with_the_number_of_rows(): void
    {
        $this->scheduleFor('2026-10-20');
        $user = $this->user('admin');
        $one = count($this->deferredQueries(self::URL, self::KEYS, $user, $this->tenantSession(), 'due_this_month.data', 1));

        foreach (range(1, 11) as $ignored) {
            $this->scheduleFor('2026-10-20');
        }
        $many = count($this->deferredQueries(self::URL, self::KEYS, $user, $this->tenantSession(), 'due_this_month.data', 12));

        $this->assertSame($one, $many);
    }

    // P7
    public function test_p7_the_dashboard_blocks_point_to_their_screens_and_procurement_status_opens_the_purchase_order_list(): void
    {
        $detailHref = new ReflectionMethod(DashboardController::class, 'detailHref');
        $controller = app(DashboardController::class);

        $this->assertSame('/maintenance/recommendations', $detailHref->invoke($controller, 'maintenance_queue'));
        // 6.5b (DA-8, P25): Status Pengadaan menuju Daftar PO; rute lama `maintenance.index` tetap tidak ada.
        $this->assertSame('/purchase-orders', $detailHref->invoke($controller, 'procurement_status'));
        $this->assertFalse(Route::has('maintenance.index'));
    }

    // P8
    public function test_p8_every_screen_and_menu_text_key_exists(): void
    {
        foreach ([
            'title', 'subtitle', 'intro', 'sections.month', 'sections.month_hint', 'sections.overdue', 'sections.overdue_hint',
            'columns.asset', 'columns.room', 'columns.last_maintained_at', 'columns.due', 'columns.actions',
            'captions.month', 'captions.overdue', 'open_asset', 'open_asset_label',
            'empty.month_title', 'empty.month_body', 'empty.overdue_title', 'empty.overdue_body', 'empty.assets_link',
            'range', 'page', 'previous', 'next', 'nav_month', 'nav_overdue',
        ] as $suffix) {
            $key = "ui.maintenance_recommendation.{$suffix}";
            $this->assertTrue(Lang::has($key), $key);
            $this->assertNotSame($key, __($key), $key);
        }

        $this->assertTrue(Lang::has('ui.shell.maintenance_menu.recommendations'));
    }

    // P10
    public function test_p10_today_is_frozen_once_per_request_even_when_the_clock_crosses_midnight_wib(): void
    {
        // 15 Okt 23.59.59 WIB: jadwal bertenggat 15 Okt masih "hari ini" (Bulan Berjalan, bukan Terlewat).
        $this->travelTo(CarbonImmutable::parse('2026-10-15 16:59:59', 'UTC'));
        $this->scheduleFor('2026-10-15');
        $flipped = false;
        // Begitu kueri jadwal pertama berjalan, jam melewati tengah malam WIB (16 Okt 00.00).
        DB::listen(function ($query) use (&$flipped): void {
            if (! $flipped && str_contains($query->sql, 'asset_maintenance_schedules')) {
                $flipped = true;
                $this->travelTo(CarbonImmutable::parse('2026-10-15 17:00:00', 'UTC'));
            }
        });

        $screen = $this->loadScreen(self::URL, $this->user('admin'), $this->tenantSession(), self::KEYS);

        $this->assertTrue($flipped, 'Prasyarat: jam benar-benar berpindah selama permintaan.');
        $this->assertCount(1, $screen['props']['due_this_month']['data']);
        $this->assertSame([], $screen['props']['overdue']['data'], 'Satu baris tidak boleh muncul di kedua bagian.');
        $this->assertSame('due', $screen['props']['due_this_month']['data'][0]['due_state']);
    }

    public function test_the_query_class_default_page_size_is_25(): void
    {
        $this->assertSame(25, MaintenanceRecommendationQuery::PER_PAGE);
    }
}
