<?php

namespace Tests\Feature\Assets;

use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\AssetPhoto;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Assets\AssetListQuery;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Mockery;
use Mockery\MockInterface;
use RuntimeException;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\LoadsDeferredInertiaProps;
use Tests\TestCase;

/**
 * #192 (G-191), Daftar Aset: prop `assets` TERTUNDA. Layar ini TIDAK punya pengalihan "halaman di
 * luar jangkauan" dan tidak punya total(): ?page=99 tetap 200 dengan data kosong (perilaku lama).
 */
class AssetListDeferredTest extends TestCase
{
    use BuildsTenantRoles, LoadsDeferredInertiaProps, RefreshDatabase;

    private Tenant $tenant;

    private Tenant $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([TenantSeeder::class, RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class, MasterStatusSeeder::class]);
        $this->tenant = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->other = Tenant::query()->where('code', 'JP')->firstOrFail();
    }

    private function admin(?Tenant $tenant = null): User
    {
        return $this->userWithRole($tenant ?? $this->tenant, Role::query()->where('code', 'admin')->firstOrFail());
    }

    /** @return array<string, mixed> */
    private function tenantSession(?Tenant $tenant = null): array
    {
        return [TenantContext::SESSION_KEY => ($tenant ?? $this->tenant)->id];
    }

    /**
     * Banyak aset dengan atribut master bersama (satu Ruangan, dst.): kode Lokasi pabrik hanya 10 nilai unik.
     *
     * @param  array<string, mixed>  $overrides
     * @return list<Asset>
     */
    private function assets(int $count, array $overrides = [], ?Asset $like = null, ?Tenant $tenant = null): array
    {
        $tenant ??= $this->tenant;
        $like ??= Asset::factory()->create(['tenant_id' => $tenant->id, ...$overrides]);
        $made = [$like];

        if ($count > 1) {
            $made = [...$made, ...Asset::factory()->count($count - 1)->create([
                'tenant_id' => $tenant->id,
                'master_category_id' => $like->master_category_id,
                'master_item_id' => $like->master_item_id,
                'location_id' => $like->location_id,
                'division_id' => $like->division_id,
                'master_status_id' => $like->master_status_id,
                ...$overrides,
            ])->all()];
        }

        return $made;
    }

    /** Spy parsial; `flushController()` karena rute menyimpan instance controller (lihat trait). */
    private function mockQuery(callable $expect): void
    {
        $mock = Mockery::mock(AssetListQuery::class)->makePartial();
        $expect($mock);
        $this->app->instance(AssetListQuery::class, $mock);
        Route::getRoutes()->getByName('assets.index')->flushController();
    }

    /** D1 */
    public function test_the_initial_response_defers_only_the_rows(): void
    {
        $this->assets(1);

        $page = $this->actingAs($this->admin())->withSession($this->tenantSession())->get(route('assets.index'))->assertOk()->viewData('page');

        $this->assertSame(['default' => ['assets']], $page['deferredProps']);
        $this->assertArrayNotHasKey('assets', $page['props']);
        $this->assertEqualsCanonicalizing(
            ['filters', 'options', 'has_any_asset', 'draft_count', 'can'],
            array_values(array_diff(array_keys($page['props']), $page['sharedProps'])),
        );
        $this->assertTrue($page['props']['has_any_asset']);
        $this->assertArrayHasKey('categories', $page['props']['options']);
    }

    /** D2 */
    public function test_the_row_query_runs_only_in_the_deferred_request(): void
    {
        $this->assets(1);
        $user = $this->admin();

        $this->mockQuery(fn (MockInterface $mock) => $mock->shouldReceive('paginate')->never());
        $page = $this->actingAs($user)->withSession($this->tenantSession())->get(route('assets.index'))->assertOk()->viewData('page');

        $this->mockQuery(fn (MockInterface $mock) => $mock->shouldReceive('paginate')->once()->passthru());
        $partial = $this->partialRequest($page['url'], $page['component'], $page['version'], ['assets'], $user, $this->tenantSession())->assertOk();

        $this->assertCount(1, $partial->json('props.assets.data'));
    }

    /** D4 (ISOLASI) */
    public function test_the_deferred_rows_follow_the_tenant_in_the_session(): void
    {
        $sy = $this->assets(2);
        $jp = $this->assets(3, tenant: $this->other);
        $user = $this->admin();
        $this->userWithRole($this->other, Role::query()->where('code', 'admin')->firstOrFail(), $user);

        $inSy = $this->loadScreen(route('assets.index'), $user, $this->tenantSession(), ['assets']);
        $this->assertEqualsCanonicalizing(array_map(fn (Asset $a): string => $a->id, $sy), collect($inSy['props']['assets']['data'])->pluck('id')->all());
        $this->assertSame(2, $inSy['props']['assets']['total']);

        $inJp = $this->loadScreen(route('assets.index'), $user, $this->tenantSession($this->other), ['assets']);
        $this->assertEqualsCanonicalizing(array_map(fn (Asset $a): string => $a->id, $jp), collect($inJp['props']['assets']['data'])->pluck('id')->all());
        $this->assertSame(3, $inJp['props']['assets']['total']);
    }

    /** D5 */
    public function test_the_partial_request_is_authorized_like_the_full_request(): void
    {
        $this->assets(1);
        $user = $this->admin();
        $page = $this->actingAs($user)->withSession($this->tenantSession())->get(route('assets.index'))->assertOk()->viewData('page');
        $blocked = $this->userWithRole($this->tenant, $this->roleWith('tanpa-lihat', ['dashboard.view']));

        $this->actingAs($blocked)->withSession($this->tenantSession())->get(route('assets.index'))->assertForbidden();
        $this->partialRequest($page['url'], $page['component'], $page['version'], ['assets'], $blocked, $this->tenantSession())->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->get(route('assets.index'))->assertRedirect(route('login'));
        $this->get(route('assets.index'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $page['version'],
            'X-Inertia-Partial-Component' => $page['component'],
            'X-Inertia-Partial-Data' => 'assets',
        ])->assertRedirect(route('login'));
    }

    /** D6: filter + halaman 2: 27 donasi dari 30; kedua halaman membentuk himpunan donasi persis. */
    public function test_a_filtered_second_page_reports_the_filtered_total_and_exact_rows(): void
    {
        $donasi = $this->assets(27, ['acquisition_source' => 'donasi']);
        $this->assets(3, ['acquisition_source' => 'pembelian'], $donasi[0]);
        $user = $this->admin();

        $first = $this->loadScreen(route('assets.index', ['source' => 'donasi']), $user, $this->tenantSession(), ['assets'])['props']['assets'];
        $second = $this->loadScreen(route('assets.index', ['source' => 'donasi', 'page' => 2]), $user, $this->tenantSession(), ['assets'])['props']['assets'];

        $this->assertSame(2, $second['current_page']);
        $this->assertSame(27, $second['total']);
        $this->assertCount(2, $second['data']);
        $ids = [...collect($first['data'])->pluck('id')->all(), ...collect($second['data'])->pluck('id')->all()];
        $this->assertEqualsCanonicalizing(array_map(fn (Asset $a): string => $a->id, $donasi), $ids);
        $this->assertCount(27, array_unique($ids));
    }

    /** Layar ini tidak mengalihkan: ?page=99 tetap 200 dengan data kosong (perilaku lama), total() tidak ada. */
    public function test_a_page_beyond_the_last_is_not_redirected(): void
    {
        $this->assets(3);

        $this->assertFalse(method_exists(AssetListQuery::class, 'total'));

        $props = $this->loadScreen(route('assets.index', ['page' => 99]), $this->admin(), $this->tenantSession(), ['assets'])['props'];
        $this->assertSame([], $props['assets']['data']);
        $this->assertSame(99, $props['assets']['current_page']);
        $this->assertSame(3, $props['assets']['total']);
    }

    /** Parsial hanya `assets`: options, has_any_asset, draft_count (fn) tidak ikut berjalan. */
    public function test_the_partial_request_does_not_run_the_light_prop_queries(): void
    {
        $this->assets(1);
        $user = $this->admin();

        $this->mockQuery(fn (MockInterface $mock) => $mock->shouldReceive('options')->once()->passthru());
        $page = $this->actingAs($user)->withSession($this->tenantSession())->get(route('assets.index'))->assertOk()->viewData('page');

        $this->mockQuery(fn (MockInterface $mock) => $mock->shouldReceive('options')->never());
        $partial = $this->partialRequest($page['url'], $page['component'], $page['version'], ['assets'], $user, $this->tenantSession())->assertOk();

        $this->assertArrayNotHasKey('options', $partial->json('props'));
        $this->assertArrayNotHasKey('draft_count', $partial->json('props'));
        $this->assertArrayNotHasKey('has_any_asset', $partial->json('props'));
    }

    /** D8: jumlah query permintaan tertunda sama untuk 3 dan 11 baris (foto + pinjaman terlambat ikut). */
    public function test_the_deferred_query_count_is_the_same_for_three_and_eleven_rows(): void
    {
        app(TenantContext::class)->set($this->tenant, remember: false);
        $user = $this->admin();
        $session = $this->tenantSession();
        $count = function (int $rows) use ($user, $session): int {
            return count($this->deferredQueries(route('assets.index'), ['assets'], $user, $session, 'assets.data', $rows));
        };

        $assets = $this->assets(3);
        foreach ($assets as $asset) {
            AssetPhoto::query()->create(['asset_id' => $asset->id, 'path' => "asset-photos/{$asset->id}.jpg", 'is_primary' => true]);
            AssetLoan::factory()->create(['asset_id' => $asset->id, 'planned_return_date' => '2020-01-01']);
        }

        $three = $count(3);

        // 8 aset baru (indeks 0 = aset acuan yang sudah ada) -> total 11 baris.
        $more = $this->assets(9, like: $assets[0]);
        foreach (array_slice($more, 1) as $asset) {
            AssetPhoto::query()->create(['asset_id' => $asset->id, 'path' => "asset-photos/{$asset->id}.jpg", 'is_primary' => true]);
            AssetLoan::factory()->create(['asset_id' => $asset->id, 'planned_return_date' => '2020-01-01']);
        }

        $this->assertSame($three, $count(11));
    }

    /** D9 */
    public function test_a_failing_closure_is_rescued_and_reported(): void
    {
        $this->assets(1);
        $user = $this->admin();
        $page = $this->actingAs($user)->withSession($this->tenantSession())->get(route('assets.index'))->assertOk()->viewData('page');

        Exceptions::fake();
        $this->mockQuery(fn (MockInterface $mock) => $mock->shouldReceive('paginate')->andThrow(new RuntimeException('uji gagal')));

        $partial = $this->partialRequest($page['url'], $page['component'], $page['version'], ['assets'], $user, $this->tenantSession())->assertOk();

        $this->assertSame(['assets'], $partial->json('rescuedProps'));
        Exceptions::assertReported(RuntimeException::class);
    }

    /** D10 */
    public function test_the_partial_response_carries_only_the_row_key(): void
    {
        $this->assets(1);

        $deferred = $this->loadScreen(route('assets.index'), $this->admin(), $this->tenantSession(), ['assets'])['deferred'];

        // `errors` = Inertia::always dari Inertia\Middleware::share (selalu ikut, bukan milik layar).
        $this->assertEqualsCanonicalizing(['errors', 'assets'], array_keys($deferred));
    }
}
