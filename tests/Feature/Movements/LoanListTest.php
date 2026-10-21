<?php

namespace Tests\Feature\Movements;

use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\Borrower;
use App\Models\Location;
use App\Models\Role;
use App\Models\Tenant;
use App\Support\Loans\LoanListQuery;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\LoadsDeferredInertiaProps;
use Tests\TestCase;

/**
 * Checkpoint 5.4b -- SCR-F05 Daftar Peminjaman Aktif (`loans.index`): wewenang
 * `movement.view` per role, isolasi tenant (ADR-0001), hanya peminjaman terbuka,
 * urutan terlambat dulu, filter `state=overdue`, paginasi, dan tanpa N+1.
 *
 * Sejak #192 (G-191) prop `loans` dikirim TERTUNDA (`Inertia::defer`, rescue): asersi isi
 * baris dijalankan pada respons tertunda lewat {@see LoadsDeferredInertiaProps}, bukan pada
 * respons awal.
 */
class LoanListTest extends TestCase
{
    use BuildsTenantRoles, LoadsDeferredInertiaProps, RefreshDatabase;

    /**
     * Query ke asset_loans/assets/master_items/borrowers/tenants pada permintaan tertunda (diukur):
     * 6 milik daftar (COUNT paginasi, asset_loans, assets, master_items, borrowers, tenants untuk
     * `internalTenant`) + 2 milik middleware (konteks tenant). Naik hanya bila disengaja.
     */
    private const ROW_QUERIES = 8;

    private Tenant $tenant;

    private Tenant $other;

    /** @var array<string, string> id Ruangan bersama per id tenant, lihat {@see self::loan()} */
    private array $rooms = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([TenantSeeder::class, RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class, MasterStatusSeeder::class]);
        $this->tenant = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->other = Tenant::query()->where('code', 'JP')->firstOrFail();
        app(TenantContext::class)->set($this->tenant);
        $this->travelTo('2026-10-11 03:00:00');
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    private function actingAsRole(string $roleCode, ?Tenant $tenant = null): static
    {
        $tenant ??= $this->tenant;
        $user = $this->userWithRole($tenant, Role::query()->where('code', $roleCode)->firstOrFail());

        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $tenant->id]);
    }

    /**
     * Layar lengkap (awal + tertunda, G-191) untuk satu role di satu tenant.
     *
     * @param  array<string, mixed>  $query
     * @return array{initial: TestResponse, partial: TestResponse, page: array<string, mixed>, props: array<string, mixed>, deferred: array<string, mixed>}
     */
    private function screen(array $query = [], string $role = 'admin', ?Tenant $tenant = null): array
    {
        $tenant ??= $this->tenant;
        $user = $this->userWithRole($tenant, Role::query()->where('code', $role)->firstOrFail());

        return $this->loadScreen(route('loans.index', $query), $user, [TenantContext::SESSION_KEY => $tenant->id], ['loans']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function loan(string $plannedReturn, ?Tenant $tenant = null, array $overrides = []): AssetLoan
    {
        $tenant ??= $this->tenant;
        // Satu Ruangan per tenant dipakai ulang: kode lokasi pabrik hanya punya 10 nilai unik,
        // jadi puluhan aset (uji halaman 2) tak bisa membuat Ruangannya masing-masing.
        $this->rooms[$tenant->id] ??= Location::factory()->room(Location::factory()->create(['tenant_id' => $tenant->id]))->create()->id;
        $asset = Asset::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $this->rooms[$tenant->id]]);
        $loan = AssetLoan::factory()->create(['asset_id' => $asset->id, 'planned_return_date' => $plannedReturn, ...$overrides]);
        Asset::unlocking(['is_on_loan'], fn () => $asset->forceFill(['is_on_loan' => true])->save());

        return $loan;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<string>
     */
    private function listedIds(array $query = [], string $role = 'admin'): array
    {
        $props = $this->screen($query, $role)['props'];

        return collect($props['loans']['data'])->pluck('id')->all();
    }

    /**
     * Pasang spy parsial `LoanListQuery`. Rute menyimpan instance controller setelah permintaan
     * pertama (`Route::$controller`), jadi tanpa `flushController()` pengikatan ulang di tengah
     * test DIABAIKAN diam-diam dan spy yang baru tak pernah terpakai (lulus palsu).
     *
     * @param  callable(MockInterface): mixed  $expect
     */
    private function mockQuery(callable $expect): void
    {
        $this->partialMock(LoanListQuery::class, $expect);
        Route::getRoutes()->getByName('loans.index')->flushController();
    }

    /**
     * Tambah `$count` peminjaman bercampur: yang genap berPeminjam Internal (`internal_tenant_id`
     * terisi tenant lain), yang ganjil Peminjam biasa. Relasi BelongsTo dengan kunci null tidak
     * menjalankan query, jadi tanpa Peminjam Internal N+1 `internalTenant` tidak terdeteksi.
     */
    private function mixedLoans(int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $borrower = Borrower::factory()->create([
                'tenant_id' => $this->tenant->id,
                'internal_tenant_id' => $i % 2 === 0 ? $this->other->id : null,
            ]);
            $this->loan('2026-10-'.str_pad((string) (1 + $i % 25), 2, '0', STR_PAD_LEFT), null, ['borrower_id' => $borrower->id]);
        }
    }

    /**
     * Jumlah query ke tabel baris (asset_loans, assets, master_items, borrowers, tenants) pada
     * PERMINTAAN TERTUNDA saja. Gagal bila closure gagal di-rescue atau jumlah baris tak sesuai:
     * `rescue` membuat respons tetap 200 walau closure gagal, sehingga hitungan query saja bisa
     * lulus palsu.
     */
    private function deferredQueryCount(int $expectedRows): int
    {
        $user = $this->userWithRole($this->tenant, Role::query()->where('code', 'admin')->firstOrFail());
        $session = [TenantContext::SESSION_KEY => $this->tenant->id];
        $url = route('loans.index');

        $page = $this->actingAs($user)->withSession($session)->get($url)->assertOk()->viewData('page');

        DB::flushQueryLog();
        DB::enableQueryLog();
        $partial = $this->partialRequest($url, $page['component'], $page['version'], ['loans'], $user, $session)->assertOk();
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertNull($partial->json('rescuedProps'), 'Closure tertunda gagal dan di-rescue.');
        $this->assertCount($expectedRows, $partial->json('props.loans.data'));

        return count(array_filter($log, fn (array $entry): bool => (bool) preg_match(
            '/\bfrom\s+[`"]?(asset_loans|assets|master_items|borrowers|tenants)[`"]?(\s|$)/i',
            $entry['query'],
        )));
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function roles(): array
    {
        return [
            'admin' => ['admin', true],
            'inventaris' => ['inventaris', true],
            'sarpras' => ['sarpras', true],
            'bendahara' => ['bendahara', false],
            'sekretariat' => ['sekretariat', false],
            'romo' => ['romo', false],
            'auditor' => ['auditor', false],
        ];
    }

    #[DataProvider('roles')]
    public function test_every_role_opens_the_screen_and_only_loan_holders_get_the_return_button(string $role, bool $canReturn): void
    {
        $this->actingAsRole($role)->get(route('loans.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('loans/index')
            ->where('can.return', $canReturn)
            ->where('can.view_asset', true));
    }

    public function test_a_role_without_movement_view_is_forbidden_and_guests_go_to_login(): void
    {
        $user = $this->userWithRole($this->tenant, $this->roleWith('uji-tanpa-pemindahan', ['asset.view', 'asset.loan.record']));

        $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->get(route('loans.index'))->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->get(route('loans.index'))->assertRedirect(route('login'));
    }

    public function test_rows_never_include_another_tenant(): void
    {
        $mine = $this->loan('2026-10-20');
        $this->loan('2026-10-20', $this->other);
        $ag = Tenant::query()->where('code', 'AG')->firstOrFail();
        $this->loan('2026-10-20', $ag);

        $props = $this->screen()['props'];

        $this->assertSame([$mine->id], collect($props['loans']['data'])->pluck('id')->all());
        $this->assertSame(1, $props['loans']['total']);
        $this->assertTrue($props['has_any']);
    }

    public function test_only_open_loans_are_listed(): void
    {
        $open = $this->loan('2026-10-20');
        $asset = Asset::factory()->create(['tenant_id' => $this->tenant->id]);
        AssetLoan::factory()->returned()->create(['asset_id' => $asset->id]);

        $this->assertSame([$open->id], $this->listedIds());
    }

    public function test_overdue_loans_come_first_ordered_by_the_oldest_plan(): void
    {
        $later = $this->loan('2026-10-20');
        $overdueRecent = $this->loan('2026-10-10');
        $overdueOld = $this->loan('2026-10-01');
        $dueToday = $this->loan('2026-10-11');

        $this->assertSame([$overdueOld->id, $overdueRecent->id, $dueToday->id, $later->id], $this->listedIds());
    }

    public function test_the_overdue_filter_keeps_only_overdue_rows_and_is_echoed_back(): void
    {
        $running = $this->loan('2026-10-11');
        $overdue = $this->loan('2026-10-10');

        $this->assertSame([$overdue->id], $this->listedIds(['state' => 'overdue']));

        $props = $this->screen(['state' => 'overdue'])['props'];
        $this->assertSame(['state' => 'overdue'], $props['filters']);
        $this->assertSame(1, $props['loans']['total']);
        $this->assertTrue($props['has_any']);
        $this->assertSame(1, $props['overdue_count']);

        $this->assertContains($running->id, $this->listedIds());
    }

    public function test_the_filter_follows_the_wib_day_boundary(): void
    {
        $dueToday = $this->loan('2026-10-11');

        $this->travelTo('2026-10-11 16:59:59');
        $this->assertSame([], $this->listedIds(['state' => 'overdue']));

        $this->travelTo('2026-10-11 17:00:00');
        $this->assertSame([$dueToday->id], $this->listedIds(['state' => 'overdue']));
    }

    public function test_invalid_filter_values_are_ignored(): void
    {
        $this->loan('2026-10-20');

        $props = $this->screen(['state' => 'selesai', 'page' => 'x'])['props'];

        $this->assertCount(1, $props['loans']['data']);
        $this->assertSame([], $props['filters']);
    }

    public function test_the_empty_state_tells_never_recorded_from_no_overdue(): void
    {
        $props = $this->screen()['props'];
        $this->assertFalse($props['has_any']);
        $this->assertSame(0, $props['overdue_count']);
        $this->assertSame(0, $props['loans']['total']);

        $this->loan('2026-10-20');

        $props = $this->screen(['state' => 'overdue'])['props'];
        $this->assertTrue($props['has_any']);
        $this->assertSame(0, $props['overdue_count']);
        $this->assertSame(0, $props['loans']['total']);
    }

    public function test_a_page_beyond_the_last_redirects_to_the_last_page(): void
    {
        $this->loan('2026-10-20');

        $this->actingAsRole('admin')->get(route('loans.index', ['page' => 99]))
            ->assertRedirect(route('loans.index', ['page' => 1]));
    }

    public function test_the_row_payload_has_the_agreed_shape_and_hides_phone_and_address(): void
    {
        $borrower = Borrower::factory()->create(['tenant_id' => $this->tenant->id, 'phone' => '0812-RAHASIA-77', 'address' => 'Jl. Rahasia 99']);
        $loan = $this->loan('2026-10-08', null, ['borrower_id' => $borrower->id, 'loan_date' => '2026-10-01', 'note' => 'Misa']);
        $asset = $loan->asset;

        $screen = $this->screen([], 'romo');

        $this->assertSame([
            'id' => $loan->id,
            'asset' => ['id' => $asset->id, 'asset_number' => $asset->asset_number, 'name' => $asset->item->name],
            'borrower' => ['name' => $borrower->name, 'institution' => $borrower->institution, 'internal_tenant' => null],
            'loan_date' => '2026-10-01',
            'planned_return_date' => '2026-10-08',
            'note' => 'Misa',
            'state' => 'overdue',
            'days_overdue' => 3,
            'days_remaining' => null,
        ], $screen['props']['loans']['data'][0]);

        // Kontrol positif: respons tertunda memang memuat peminjam ini, jadi "tidak bocor" bermakna.
        $this->assertStringContainsString($borrower->name, $screen['partial']->getContent());
        $this->assertStringNotContainsString('RAHASIA', $screen['partial']->getContent());
        $this->assertStringNotContainsString('RAHASIA', $screen['initial']->getContent());
    }

    public function test_a_discarded_borrower_is_still_readable(): void
    {
        $loan = $this->loan('2026-10-20');
        DB::table('borrowers')->where('id', $loan->borrower_id)->update(['deleted_at' => now()]);

        $this->assertSame($loan->borrower->name, $this->screen()['props']['loans']['data'][0]['borrower']['name']);
    }

    public function test_the_query_count_does_not_grow_with_the_number_of_rows(): void
    {
        $this->mixedLoans(1);

        $one = $this->deferredQueryCount(1);

        $this->mixedLoans(4);

        $this->assertSame($one, $this->deferredQueryCount(5));
    }

    public function test_there_is_no_route_to_change_or_delete_loans_under_the_list_uri(): void
    {
        $route = Route::getRoutes()->getByName('loans.index');

        $this->assertSame('loans', $route->uri());
        $this->assertEqualsCanonicalizing(['GET', 'HEAD'], $route->methods());
    }

    // ------------------------------------------------------------------
    // Prop baris tertunda (#192, G-191)
    // ------------------------------------------------------------------

    /** D1: respons awal tidak memuat baris; deferredProps persis satu grup `default`; prop lain tetap. */
    public function test_the_initial_response_defers_only_the_rows_and_keeps_the_other_props(): void
    {
        $this->loan('2026-10-20');

        $response = $this->actingAsRole('admin')->get(route('loans.index'))->assertOk();
        $page = $response->viewData('page');

        $this->assertSame(['default' => ['loans']], $page['deferredProps']);
        $this->assertArrayNotHasKey('loans', $page['props']);
        // Himpunan persis kunci milik layar (di luar prop bersama): tak ada yang hilang atau bertambah.
        $this->assertEqualsCanonicalizing(
            ['filters', 'has_any', 'overdue_count', 'can'],
            array_values(array_diff(array_keys($page['props']), $page['sharedProps'])),
        );

        $this->assertTrue($page['props']['has_any']);
        $this->assertSame([], $page['props']['filters']);
        $this->assertSame(0, $page['props']['overdue_count']);
        $this->assertSame(['return' => true, 'view_asset' => true], $page['props']['can']);
    }

    /** D2: kueri baris TIDAK jalan di permintaan awal, tepat sekali di permintaan tertunda. */
    public function test_the_row_query_runs_only_in_the_deferred_request(): void
    {
        $this->loan('2026-10-20');
        $user = $this->userWithRole($this->tenant, Role::query()->where('code', 'admin')->firstOrFail());
        $session = [TenantContext::SESSION_KEY => $this->tenant->id];

        $this->mockQuery(fn (MockInterface $mock) => $mock->shouldReceive('paginate')->never());
        $page = $this->actingAs($user)->withSession($session)->get(route('loans.index'))->assertOk()->viewData('page');

        $this->mockQuery(fn (MockInterface $mock) => $mock->shouldReceive('paginate')->once()->passthru());
        $partial = $this->partialRequest(route('loans.index'), $page['component'], $page['version'], ['loans'], $user, $session)->assertOk();

        $this->assertCount(1, $partial->json('props.loans.data'));
    }

    /** D4 (ISOLASI): pengguna anggota dua tenant; himpunan baris tertunda mengikuti tenant di sesi. */
    public function test_the_deferred_rows_follow_the_tenant_in_the_session(): void
    {
        $sy = $this->loan('2026-10-20', $this->tenant);
        $jp = $this->loan('2026-10-21', $this->other);
        $ag = $this->loan('2026-10-22', Tenant::query()->where('code', 'AG')->firstOrFail());
        $role = Role::query()->where('code', 'admin')->firstOrFail();
        $user = $this->userWithRole($this->tenant, $role);
        $this->userWithRole($this->other, $role, $user);

        $inSy = $this->loadScreen(route('loans.index'), $user, [TenantContext::SESSION_KEY => $this->tenant->id], ['loans']);
        $this->assertSame([$sy->id], collect($inSy['props']['loans']['data'])->pluck('id')->all());
        $this->assertSame(1, $inSy['props']['loans']['total']);

        $inJp = $this->loadScreen(route('loans.index'), $user, [TenantContext::SESSION_KEY => $this->other->id], ['loans']);
        $this->assertSame([$jp->id], collect($inJp['props']['loans']['data'])->pluck('id')->all());
        $this->assertSame(1, $inJp['props']['loans']['total']);

        // Kontrol positif ada di atas (tiap tenant memang punya barisnya sendiri); AG tidak muncul di keduanya.
        $this->assertStringNotContainsString($ag->id, $inSy['partial']->getContent().$inJp['partial']->getContent());
    }

    /** D5: permintaan parsial memberi kode yang sama dengan permintaan penuh (403 / login). */
    public function test_the_partial_request_is_authorized_like_the_full_request(): void
    {
        $this->loan('2026-10-20');
        $adminUser = $this->userWithRole($this->tenant, Role::query()->where('code', 'admin')->firstOrFail());
        $session = [TenantContext::SESSION_KEY => $this->tenant->id];
        $page = $this->actingAs($adminUser)->withSession($session)->get(route('loans.index'))->assertOk()->viewData('page');

        $blocked = $this->userWithRole($this->tenant, $this->roleWith('uji-tanpa-pemindahan', ['asset.view', 'asset.loan.record']));

        $this->actingAs($blocked)->withSession($session)->get(route('loans.index'))->assertForbidden();
        $this->partialRequest(route('loans.index'), $page['component'], $page['version'], ['loans'], $blocked, $session)->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->get(route('loans.index'))->assertRedirect(route('login'));
        $this->get(route('loans.index'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $page['version'],
            'X-Inertia-Partial-Component' => $page['component'],
            'X-Inertia-Partial-Data' => 'loans',
        ])->assertRedirect(route('login'));
    }

    /** D6: filter + halaman 2 pada 27 baris lolos dari 30: meta dan himpunan baris persis. */
    public function test_a_filtered_second_page_reports_the_filtered_total_and_exact_rows(): void
    {
        $overdue = [];

        for ($i = 0; $i < 27; $i++) {
            $overdue[] = $this->loan(date('Y-m-d', strtotime('2026-09-01 +'.$i.' days')));
        }

        foreach (['2026-10-20', '2026-10-21', '2026-10-22'] as $date) {
            $this->loan($date);
        }

        $props = $this->screen(['state' => 'overdue', 'page' => 2])['props'];

        $this->assertSame(2, $props['loans']['current_page']);
        $this->assertSame(2, $props['loans']['last_page']);
        $this->assertSame(27, $props['loans']['total']);
        $this->assertSame([$overdue[25]->id, $overdue[26]->id], collect($props['loans']['data'])->pluck('id')->all());
    }

    /** D6b: total() mengikuti filter yang sama dengan paginate(): 3 terlambat dari 30 -> halaman 2 dialihkan ke 1. */
    public function test_the_redirect_decision_uses_the_filtered_total(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->loan('2026-10-05');
        }

        for ($i = 0; $i < 27; $i++) {
            $this->loan('2026-10-20');
        }

        $this->actingAsRole('admin')->get(route('loans.index', ['state' => 'overdue', 'page' => 2]))
            ->assertRedirect(route('loans.index', ['state' => 'overdue', 'page' => 1]));
    }

    /** D7: halaman 2 tanpa pengalihan, halaman 3 dialihkan ke 2, halaman 1 tanpa COUNT total(). */
    public function test_out_of_range_pages_redirect_and_page_one_skips_the_total_count(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->loan('2026-10-20');
        }

        $this->actingAsRole('admin')->get(route('loans.index', ['page' => 2]))->assertOk();
        $this->actingAsRole('admin')->get(route('loans.index', ['page' => 3]))
            ->assertRedirect(route('loans.index', ['page' => 2]));

        $this->mockQuery(fn (MockInterface $mock) => $mock->shouldReceive('total')->never());
        $this->actingAsRole('admin')->get(route('loans.index', ['page' => 1]))->assertOk();
        $this->actingAsRole('admin')->get(route('loans.index'))->assertOk();

        $this->mockQuery(fn (MockInterface $mock) => $mock->shouldReceive('total')->once()->passthru());
        $this->actingAsRole('admin')->get(route('loans.index', ['page' => 2]))->assertOk();
    }

    /**
     * D8: jumlah query ke tabel baris pada permintaan tertunda sama untuk 3 dan 11 baris (campuran
     * Peminjam Internal dan biasa) DAN sama dengan angka tetap {@see self::ROW_QUERIES}. Angka tetap
     * menangkap N+1 yang konstan; kenaikannya harus disengaja, bukan diam-diam.
     */
    public function test_the_deferred_query_count_is_the_same_for_three_and_eleven_rows(): void
    {
        $this->mixedLoans(3);
        $three = $this->deferredQueryCount(3);

        $this->mixedLoans(8);
        $eleven = $this->deferredQueryCount(11);

        $this->assertSame($three, $eleven);
        $this->assertSame(self::ROW_QUERIES, $eleven);
    }

    /** Parsial hanya `loans`: query `has_any` dan `overdue_count` (fn) tidak ikut dijalankan. */
    public function test_the_partial_request_does_not_run_the_light_prop_queries(): void
    {
        $this->loan('2026-10-20');
        $user = $this->userWithRole($this->tenant, Role::query()->where('code', 'admin')->firstOrFail());
        $session = [TenantContext::SESSION_KEY => $this->tenant->id];
        $page = $this->actingAs($user)->withSession($session)->get(route('loans.index'))->assertOk()->viewData('page');

        // Kontrol positif: permintaan AWAL memang menjalankan keduanya (dihitung lewat spy sekali).
        $this->mockQuery(function (MockInterface $mock): void {
            $mock->shouldReceive('hasAny')->once()->passthru();
            $mock->shouldReceive('overdueCount')->once()->passthru();
        });
        $this->actingAs($user)->withSession($session)->get(route('loans.index'))->assertOk();

        $this->mockQuery(function (MockInterface $mock): void {
            $mock->shouldReceive('hasAny')->never();
            $mock->shouldReceive('overdueCount')->never();
        });
        $this->partialRequest(route('loans.index'), $page['component'], $page['version'], ['loans'], $user, $session)->assertOk();
    }

    /** Tanpa baris (total 0): ?page=5 tidak dialihkan; data kosong, current_page=5. */
    public function test_an_empty_list_with_a_far_page_is_not_redirected(): void
    {
        $props = $this->screen(['page' => 5])['props'];

        $this->assertSame([], $props['loans']['data']);
        $this->assertSame(5, $props['loans']['current_page']);
        $this->assertSame(0, $props['loans']['total']);
    }

    /** ?page=-1 tak valid: diabaikan (halaman 1), total() tidak dipanggil. */
    public function test_a_negative_page_is_ignored_without_counting(): void
    {
        $this->loan('2026-10-20');

        $this->mockQuery(fn (MockInterface $mock) => $mock->shouldReceive('total')->never());
        $this->actingAsRole('admin')->get(route('loans.index', ['page' => -1]))->assertOk();

        $props = $this->screen(['page' => -1])['props'];
        $this->assertSame(1, $props['loans']['current_page']);
        $this->assertCount(1, $props['loans']['data']);
    }

    /** D9: closure yang melempar dirahasiakan (rescue): 200, kunci di rescuedProps, galat dilaporkan. */
    public function test_a_failing_closure_is_rescued_and_reported(): void
    {
        $this->loan('2026-10-20');
        $user = $this->userWithRole($this->tenant, Role::query()->where('code', 'admin')->firstOrFail());
        $session = [TenantContext::SESSION_KEY => $this->tenant->id];
        $page = $this->actingAs($user)->withSession($session)->get(route('loans.index'))->assertOk()->viewData('page');

        Exceptions::fake();
        $this->mockQuery(fn (MockInterface $mock) => $mock->shouldReceive('paginate')->andThrow(new RuntimeException('uji gagal')));

        $partial = $this->partialRequest(route('loans.index'), $page['component'], $page['version'], ['loans'], $user, $session)->assertOk();

        $this->assertSame(['loans'], $partial->json('rescuedProps'));
        $this->assertNull($partial->json('props.loans'));
        Exceptions::assertReported(RuntimeException::class);
    }

    /** D10: respons parsial hanya memuat kunci baris (tanpa filters, can, dan sebagainya). */
    public function test_the_partial_response_carries_only_the_row_key(): void
    {
        $this->loan('2026-10-20');

        $deferred = $this->screen()['deferred'];

        // `errors` = Inertia::always dari Inertia\Middleware::share (selalu ikut, bukan milik layar).
        $this->assertEqualsCanonicalizing(['errors', 'loans'], array_keys($deferred));
    }
}
