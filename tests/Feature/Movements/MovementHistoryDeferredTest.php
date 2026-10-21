<?php

namespace Tests\Feature\Movements;

use App\Models\Asset;
use App\Models\AssetTransfer;
use App\Models\Location;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TransferReason;
use App\Models\User;
use App\Support\Movements\MovementHistoryQuery;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Mockery\MockInterface;
use RuntimeException;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\LoadsDeferredInertiaProps;
use Tests\TestCase;

/**
 * #192 (G-191), Riwayat Pemindahan: prop `movements` dikirim TERTUNDA. Test D1-D10 untuk layar ini:
 * bentuk respons awal, kueri baris hanya di permintaan tertunda, isolasi tenant pada respons
 * tertunda, wewenang parsial, total() (union sama dengan paginate()), rescue, dan prop ringan.
 */
class MovementHistoryDeferredTest extends TestCase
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
        app(TenantContext::class)->set($this->tenant);
    }

    /**
     * Satu aset, dua Ruangan, satu Alasan. Dipakai ulang untuk puluhan baris: kode lokasi pabrik
     * hanya punya 10 nilai unik.
     *
     * @return array{asset: Asset, from: Location, to: Location, reason: TransferReason}
     */
    private function world(Tenant $tenant): array
    {
        $main = Location::factory()->create(['tenant_id' => $tenant->id]);
        $rooms = [];

        foreach (['Ruang Asal', 'Ruang Tujuan'] as $name) {
            $room = new Location(['parent_id' => $main->id, 'code' => Location::nextRoomCodeSuggestion($main->id), 'name' => $name, 'is_active' => true]);
            $room->tenant_id = $tenant->id;
            $room->save();
            $rooms[] = $room;
        }

        return [
            'asset' => Asset::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $rooms[0]->id]),
            'from' => $rooms[0],
            'to' => $rooms[1],
            'reason' => TransferReason::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Renovasi']),
        ];
    }

    /**
     * @param  array{asset: Asset, from: Location, to: Location, reason: TransferReason}  $world
     * @param  array<string, mixed>  $overrides
     */
    private function transfer(array $world, array $overrides = []): AssetTransfer
    {
        return AssetTransfer::factory()->create([
            'asset_id' => $world['asset']->id,
            'from_location_id' => $world['from']->id,
            'to_location_id' => $world['to']->id,
            'master_transfer_reason_id' => $world['reason']->id,
            ...$overrides,
        ]);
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
     * @param  array<string, mixed>  $query
     * @return list<string>
     */
    private function ids(array $query = [], ?Tenant $tenant = null, ?User $user = null): array
    {
        $screen = $this->loadScreen(route('movements.index', $query), $user ?? $this->admin($tenant), $this->tenantSession($tenant), ['movements']);

        return collect($screen['props']['movements']['data'])->pluck('id')->all();
    }

    /** Spy parsial; `flushController()` karena rute menyimpan instance controller (lihat trait). */
    private function mockQuery(callable $expect): void
    {
        $this->partialMock(MovementHistoryQuery::class, $expect);
        Route::getRoutes()->getByName('movements.index')->flushController();
    }

    /** D1 */
    public function test_the_initial_response_defers_only_the_rows(): void
    {
        $this->transfer($this->world($this->tenant));

        $page = $this->actingAs($this->admin())->withSession($this->tenantSession())->get(route('movements.index'))->assertOk()->viewData('page');

        $this->assertSame(['default' => ['movements']], $page['deferredProps']);
        $this->assertArrayNotHasKey('movements', $page['props']);
        $this->assertEqualsCanonicalizing(
            ['filters', 'has_any', 'correction_options', 'can'],
            array_values(array_diff(array_keys($page['props']), $page['sharedProps'])),
        );
        $this->assertTrue($page['props']['has_any']);
        $this->assertArrayHasKey('reasons', $page['props']['correction_options']);
    }

    /** D2 */
    public function test_the_row_query_runs_only_in_the_deferred_request(): void
    {
        $this->transfer($this->world($this->tenant));
        $user = $this->admin();

        $this->mockQuery(fn (MockInterface $mock) => $mock->shouldReceive('paginate')->never());
        $page = $this->actingAs($user)->withSession($this->tenantSession())->get(route('movements.index'))->assertOk()->viewData('page');

        $this->mockQuery(fn (MockInterface $mock) => $mock->shouldReceive('paginate')->once()->passthru());
        $partial = $this->partialRequest($page['url'], $page['component'], $page['version'], ['movements'], $user, $this->tenantSession())->assertOk();

        $this->assertCount(1, $partial->json('props.movements.data'));
    }

    /** D4 (ISOLASI) */
    public function test_the_deferred_rows_follow_the_tenant_in_the_session(): void
    {
        $sy = $this->transfer($this->world($this->tenant));
        $jp = $this->transfer($this->world($this->other));
        $user = $this->admin();
        $this->userWithRole($this->other, Role::query()->where('code', 'admin')->firstOrFail(), $user);

        $inSy = $this->loadScreen(route('movements.index'), $user, $this->tenantSession(), ['movements']);
        $this->assertSame([$sy->id], collect($inSy['props']['movements']['data'])->pluck('id')->all());
        $this->assertSame(1, $inSy['props']['movements']['total']);

        $inJp = $this->loadScreen(route('movements.index'), $user, $this->tenantSession($this->other), ['movements']);
        $this->assertSame([$jp->id], collect($inJp['props']['movements']['data'])->pluck('id')->all());
        $this->assertSame(1, $inJp['props']['movements']['total']);
    }

    /** D5 */
    public function test_the_partial_request_is_authorized_like_the_full_request(): void
    {
        $this->transfer($this->world($this->tenant));
        $user = $this->admin();
        $page = $this->actingAs($user)->withSession($this->tenantSession())->get(route('movements.index'))->assertOk()->viewData('page');
        $blocked = $this->userWithRole($this->tenant, $this->roleWith('uji-tanpa-pemindahan', ['asset.view']));

        $this->actingAs($blocked)->withSession($this->tenantSession())->get(route('movements.index'))->assertForbidden();
        $this->partialRequest($page['url'], $page['component'], $page['version'], ['movements'], $blocked, $this->tenantSession())->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->get(route('movements.index'))->assertRedirect(route('login'));
        $this->get(route('movements.index'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $page['version'],
            'X-Inertia-Partial-Component' => $page['component'],
            'X-Inertia-Partial-Data' => 'movements',
        ])->assertRedirect(route('login'));
    }

    /** D6: filter Bentuk + halaman 2: 27 massal dari 30, meta dan himpunan baris persis. */
    public function test_a_filtered_second_page_reports_the_filtered_total_and_exact_rows(): void
    {
        $world = $this->world($this->tenant);
        $bulk = [];

        for ($i = 0; $i < 27; $i++) {
            $bulk[] = $this->transfer($world, ['kind' => 'massal', 'created_at' => date('Y-m-d H:i:s', strtotime('2026-09-01 10:00:00 +'.$i.' minutes'))]);
        }

        foreach ([0, 1, 2] as $i) {
            $this->transfer($world, ['kind' => 'permanen', 'created_at' => date('Y-m-d H:i:s', strtotime('2026-09-02 10:00:00 +'.$i.' minutes'))]);
        }

        $props = $this->loadScreen(route('movements.index', ['kind' => 'massal', 'page' => 2]), $this->admin(), $this->tenantSession(), ['movements'])['props'];

        $this->assertSame(2, $props['movements']['current_page']);
        $this->assertSame(27, $props['movements']['total']);
        // Terbaru di atas: halaman 2 = dua yang tertua (indeks 1 dan 0).
        $this->assertSame([$bulk[1]->id, $bulk[0]->id], collect($props['movements']['data'])->pluck('id')->all());
    }

    /** total() setuju dengan filter (3 dari 30 lolos) -> halaman 2 dialihkan ke halaman 1. */
    public function test_the_redirect_decision_uses_the_filtered_total(): void
    {
        $world = $this->world($this->tenant);

        for ($i = 0; $i < 27; $i++) {
            $this->transfer($world, ['kind' => 'permanen']);
        }

        for ($i = 0; $i < 3; $i++) {
            $this->transfer($world, ['kind' => 'massal']);
        }

        $this->actingAs($this->admin())->withSession($this->tenantSession())->get(route('movements.index', ['kind' => 'massal', 'page' => 2]))
            ->assertRedirect(route('movements.index', ['kind' => 'massal', 'page' => 1]));
    }

    /** D7 */
    public function test_out_of_range_pages_redirect_and_page_one_skips_the_total_count(): void
    {
        $world = $this->world($this->tenant);

        for ($i = 0; $i < 30; $i++) {
            $this->transfer($world);
        }

        $user = $this->admin();
        $this->actingAs($user)->withSession($this->tenantSession())->get(route('movements.index', ['page' => 2]))->assertOk();
        $this->actingAs($user)->withSession($this->tenantSession())->get(route('movements.index', ['page' => 3]))
            ->assertRedirect(route('movements.index', ['page' => 2]));

        $this->mockQuery(fn (MockInterface $mock) => $mock->shouldReceive('total')->never());
        $this->actingAs($user)->withSession($this->tenantSession())->get(route('movements.index', ['page' => 1]))->assertOk();
        $this->actingAs($user)->withSession($this->tenantSession())->get(route('movements.index'))->assertOk();

        $this->mockQuery(fn (MockInterface $mock) => $mock->shouldReceive('total')->once()->passthru());
        $this->actingAs($user)->withSession($this->tenantSession())->get(route('movements.index', ['page' => 2]))->assertOk();
    }

    /** Tanpa baris: ?page=5 tidak dialihkan; ?page=-1 diabaikan tanpa total(). */
    public function test_an_empty_list_with_a_far_page_is_not_redirected_and_a_negative_page_is_ignored(): void
    {
        $props = $this->loadScreen(route('movements.index', ['page' => 5]), $this->admin(), $this->tenantSession(), ['movements'])['props'];
        $this->assertSame([], $props['movements']['data']);
        $this->assertSame(5, $props['movements']['current_page']);
        $this->assertSame(0, $props['movements']['total']);

        $this->transfer($this->world($this->tenant));
        $this->mockQuery(fn (MockInterface $mock) => $mock->shouldReceive('total')->never());
        $props = $this->loadScreen(route('movements.index', ['page' => -1]), $this->admin(), $this->tenantSession(), ['movements'])['props'];
        $this->assertSame(1, $props['movements']['current_page']);
        $this->assertCount(1, $props['movements']['data']);
    }

    /** Parsial hanya `movements`: has_any dan correction_options (fn) tidak ikut berjalan. */
    public function test_the_partial_request_does_not_run_the_light_prop_queries(): void
    {
        $this->transfer($this->world($this->tenant));
        $user = $this->admin();

        $this->mockQuery(fn (MockInterface $mock) => $mock->shouldReceive('hasAny')->once()->passthru());
        $page = $this->actingAs($user)->withSession($this->tenantSession())->get(route('movements.index'))->assertOk()->viewData('page');

        $this->mockQuery(fn (MockInterface $mock) => $mock->shouldReceive('hasAny')->never());
        $partial = $this->partialRequest($page['url'], $page['component'], $page['version'], ['movements'], $user, $this->tenantSession())->assertOk();

        $this->assertArrayNotHasKey('correction_options', $partial->json('props'));
    }

    /** D9 */
    public function test_a_failing_closure_is_rescued_and_reported(): void
    {
        $this->transfer($this->world($this->tenant));
        $user = $this->admin();
        $page = $this->actingAs($user)->withSession($this->tenantSession())->get(route('movements.index'))->assertOk()->viewData('page');

        Exceptions::fake();
        $this->mockQuery(fn (MockInterface $mock) => $mock->shouldReceive('paginate')->andThrow(new RuntimeException('uji gagal')));

        $partial = $this->partialRequest($page['url'], $page['component'], $page['version'], ['movements'], $user, $this->tenantSession())->assertOk();

        $this->assertSame(['movements'], $partial->json('rescuedProps'));
        Exceptions::assertReported(RuntimeException::class);
    }

    /** D10 */
    public function test_the_partial_response_carries_only_the_row_key(): void
    {
        $this->transfer($this->world($this->tenant));

        $deferred = $this->loadScreen(route('movements.index'), $this->admin(), $this->tenantSession(), ['movements'])['deferred'];

        // `errors` = Inertia::always dari Inertia\Middleware::share (selalu ikut, bukan milik layar).
        $this->assertEqualsCanonicalizing(['errors', 'movements'], array_keys($deferred));
    }

    /** Pemisahan: ids() helper dipakai D6-lain; kontrol bahwa himpunan lengkap tanpa filter. */
    public function test_the_unfiltered_set_matches_what_total_counts(): void
    {
        $world = $this->world($this->tenant);
        $made = [];

        for ($i = 0; $i < 5; $i++) {
            $made[] = $this->transfer($world)->id;
        }

        $this->assertEqualsCanonicalizing($made, $this->ids());
        app(TenantContext::class)->set($this->tenant);
        $this->assertSame(5, app(MovementHistoryQuery::class)->total([]));
    }
}
