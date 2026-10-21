<?php

namespace Tests\Feature\Movements;

use App\Enums\InterTenantTransferStatus;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\InterTenantTransfer;
use App\Models\InterTenantTransferStep;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use App\Support\Transfers\TransferLedgerListQuery;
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
 * #192 (G-191), Buku Perpindahan Antar Tenant: prop `transfers` TERTUNDA. Test D1-D10 untuk layar
 * ini. Isolasi dua sisi dan daftar putih payload dibuktikan pada respons TERTUNDA (permintaan
 * parsial), selalu dengan kontrol positif pada respons yang sama.
 */
class TransferLedgerDeferredTest extends TestCase
{
    use BuildsTenantRoles, LoadsDeferredInertiaProps, RefreshDatabase;

    private Tenant $sy;

    private Tenant $jp;

    private Tenant $ag;

    /** @var array<string, Asset> aset bersama per tenant asal (kode Lokasi pabrik hanya 10 nilai unik). */
    private array $sharedAssets = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([TenantSeeder::class, RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class, MasterStatusSeeder::class]);
        $this->sy = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->jp = Tenant::query()->where('code', 'JP')->firstOrFail();
        $this->ag = Tenant::query()->where('code', 'AG')->firstOrFail();
        app(TenantContext::class)->set($this->sy, remember: false);
        $this->travelTo('2026-10-12 03:00:00');
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function transfer(Tenant $from, Tenant $to, array $attributes = []): InterTenantTransfer
    {
        $context = app(TenantContext::class);
        $context->set($from, remember: false);

        $transfer = InterTenantTransfer::factory()->create([
            'from_tenant_id' => $from->id,
            'to_tenant_id' => $to->id,
            'from_asset_id' => ($this->sharedAssets[$from->id] ??= Asset::factory()->create(['tenant_id' => $from->id]))->id,
            ...$attributes,
        ]);

        $context->set($this->sy, remember: false);

        return $transfer;
    }

    private function heldLoanTransfer(): InterTenantTransfer
    {
        app(TenantContext::class)->set($this->sy, remember: false);
        $asset = Asset::factory()->create(['tenant_id' => $this->sy->id]);
        $loan = AssetLoan::factory()->returned()->create(['asset_id' => $asset->id]);

        return $this->transfer($this->sy, $this->jp, [
            'status' => InterTenantTransferStatus::Berjalan,
            'from_asset_id' => $asset->id,
            'asset_loan_id' => $loan->id,
        ]);
    }

    private function admin(Tenant $tenant): User
    {
        return $this->userWithRole($tenant, Role::query()->where('code', 'admin')->firstOrFail());
    }

    /** @return array<string, mixed> */
    private function tenantSession(Tenant $tenant): array
    {
        return [TenantContext::SESSION_KEY => $tenant->id];
    }

    /** Spy parsial; `flushController()` karena rute menyimpan instance controller (lihat trait). */
    private function mockQuery(callable $expect): void
    {
        // Dengan argumen konstruktor: `partialMock()` melewatinya sehingga `$context` tak terinisialisasi.
        $mock = Mockery::mock(TransferLedgerListQuery::class, [app(TenantContext::class)])->makePartial();
        $expect($mock);
        $this->app->instance(TransferLedgerListQuery::class, $mock);
        Route::getRoutes()->getByName('transfer-ledger.index')->flushController();
    }

    /** D1 */
    public function test_the_initial_response_defers_only_the_rows(): void
    {
        $this->transfer($this->sy, $this->jp);

        $page = $this->actingAs($this->admin($this->sy))->withSession($this->tenantSession($this->sy))->get(route('transfer-ledger.index'))->assertOk()->viewData('page');

        $this->assertSame(['default' => ['transfers']], $page['deferredProps']);
        $this->assertArrayNotHasKey('transfers', $page['props']);
        $this->assertEqualsCanonicalizing(
            ['filters', 'has_any', 'held_count', 'can'],
            array_values(array_diff(array_keys($page['props']), $page['sharedProps'])),
        );
        $this->assertTrue($page['props']['has_any']);
    }

    /** D2 */
    public function test_the_row_query_runs_only_in_the_deferred_request(): void
    {
        $this->transfer($this->sy, $this->jp);
        $user = $this->admin($this->sy);
        $session = $this->tenantSession($this->sy);

        $this->mockQuery(fn (MockInterface $mock) => $mock->shouldReceive('paginate')->never());
        $page = $this->actingAs($user)->withSession($session)->get(route('transfer-ledger.index'))->assertOk()->viewData('page');

        $this->mockQuery(fn (MockInterface $mock) => $mock->shouldReceive('paginate')->once()->passthru());
        $partial = $this->partialRequest($page['url'], $page['component'], $page['version'], ['transfers'], $user, $session)->assertOk();

        $this->assertCount(1, $partial->json('props.transfers.data'));
    }

    /** D4 (ISOLASI dua sisi): pengguna anggota dua tenant; sesi SY = sisi asal, sesi JP = sisi tujuan. */
    public function test_the_deferred_rows_follow_the_tenant_in_the_session_and_the_destination_side_is_the_whitelist(): void
    {
        $actor = User::factory()->create(['name' => 'Pelaku Rahasia Wxyz']);
        $outgoing = $this->transfer($this->sy, $this->jp, ['from_room_text' => 'RUANG-RAHASIA-D4', 'note' => 'CATATAN-RAHASIA-D4']);
        $reverse = $this->transfer($this->jp, $this->sy, ['from_room_text' => 'RUANG-JP-D4', 'note' => 'CATATAN-JP-D4']);
        app(TenantContext::class)->set($this->sy, remember: false);
        InterTenantTransferStep::factory()->create([
            'inter_tenant_transfer_id' => $outgoing->id,
            'step' => InterTenantTransferStatus::Berjalan,
            'occurred_at' => '2026-10-09 03:00:00',
            'actor_id' => $actor->id,
        ]);

        $user = $this->admin($this->sy);
        $this->userWithRole($this->jp, Role::query()->where('code', 'admin')->firstOrFail(), $user);

        // Sesi SY: sisi asal untuk $outgoing (nilai asal terkirim = kontrol positif), sisi tujuan untuk $reverse.
        $inSy = $this->loadScreen(route('transfer-ledger.index'), $user, $this->tenantSession($this->sy), ['transfers']);
        $numbers = collect($inSy['props']['transfers']['data'])->pluck('transfer_number')->all();
        $this->assertEqualsCanonicalizing([$outgoing->transfer_number, $reverse->transfer_number], $numbers);
        $this->assertStringContainsString('RUANG-RAHASIA-D4', $inSy['partial']->getContent());
        $this->assertStringContainsString('Pelaku Rahasia Wxyz', $inSy['partial']->getContent());
        // Sisi tujuan di sesi SY (baris $reverse) tidak memuat nilai asal JP.
        $this->assertStringNotContainsString('RUANG-JP-D4', $inSy['partial']->getContent());
        $this->assertStringNotContainsString('CATATAN-JP-D4', $inSy['partial']->getContent());

        // Sesi JP: $outgoing sekarang sisi tujuan -> daftar putih; tidak ada nilai asal SY.
        $inJp = $this->loadScreen(route('transfer-ledger.index'), $user, $this->tenantSession($this->jp), ['transfers']);
        $rows = collect($inJp['props']['transfers']['data']);
        $this->assertEqualsCanonicalizing([$outgoing->transfer_number, $reverse->transfer_number, ...[]], $rows->pluck('transfer_number')->all());
        $incoming = $rows->firstWhere('transfer_number', $outgoing->transfer_number);
        $this->assertSame('in', $incoming['direction']);
        $keys = array_keys($incoming);
        sort($keys);
        $this->assertSame([
            'asset_number', 'counterparty_code', 'direction', 'held', 'held_step', 'item_description',
            'status', 'steps', 'transfer_number', 'type',
        ], $keys);
        $this->assertStringContainsString('RUANG-JP-D4', $inJp['partial']->getContent(), 'kontrol positif: JP memang asal baris $reverse');
        $this->assertStringNotContainsString('RUANG-RAHASIA-D4', $inJp['partial']->getContent());
        $this->assertStringNotContainsString('CATATAN-RAHASIA-D4', $inJp['partial']->getContent());
        $this->assertStringNotContainsString('Pelaku Rahasia Wxyz', $inJp['partial']->getContent());

        // Tenant ketiga (AG): tidak melihat apa pun, dan tidak ada nilai kedua sisi.
        $third = $this->loadScreen(route('transfer-ledger.index'), $this->admin($this->ag), $this->tenantSession($this->ag), ['transfers']);
        $this->assertSame([], $third['props']['transfers']['data']);
        $this->assertStringNotContainsString($outgoing->transfer_number, $third['partial']->getContent());
        $this->assertStringNotContainsString($reverse->transfer_number, $third['partial']->getContent());
    }

    /** D5 */
    public function test_the_partial_request_is_authorized_like_the_full_request(): void
    {
        $this->transfer($this->sy, $this->jp);
        $user = $this->admin($this->sy);
        $session = $this->tenantSession($this->sy);
        $page = $this->actingAs($user)->withSession($session)->get(route('transfer-ledger.index'))->assertOk()->viewData('page');
        $blocked = $this->userWithRole($this->sy, $this->roleWith('uji-tanpa-pemindahan', ['asset.view']));

        $this->actingAs($blocked)->withSession($session)->get(route('transfer-ledger.index'))->assertForbidden();
        $this->partialRequest($page['url'], $page['component'], $page['version'], ['transfers'], $blocked, $session)->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->get(route('transfer-ledger.index'))->assertRedirect(route('login'));
        $this->get(route('transfer-ledger.index'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $page['version'],
            'X-Inertia-Partial-Component' => $page['component'],
            'X-Inertia-Partial-Data' => 'transfers',
        ])->assertRedirect(route('login'));
    }

    /** D6: filter Arah + halaman 2: 27 keluar (SY -> JP) dari 30, 3 masuk (JP -> SY). */
    public function test_a_filtered_second_page_reports_the_filtered_total_and_exact_rows(): void
    {
        $out = [];

        for ($i = 0; $i < 27; $i++) {
            $out[] = $this->transfer($this->sy, $this->jp, ['created_at' => date('Y-m-d H:i:s', strtotime('2026-09-01 10:00:00 +'.$i.' minutes'))]);
        }

        for ($i = 0; $i < 3; $i++) {
            $this->transfer($this->jp, $this->sy, ['created_at' => '2026-09-02 10:00:00']);
        }

        $props = $this->loadScreen(route('transfer-ledger.index', ['direction' => 'out', 'page' => 2]), $this->admin($this->sy), $this->tenantSession($this->sy), ['transfers'])['props'];

        $this->assertSame(2, $props['transfers']['current_page']);
        $this->assertSame(27, $props['transfers']['total']);
        $this->assertSame([$out[1]->id, $out[0]->id], collect($props['transfers']['data'])->pluck('id')->all());
    }

    /** total() mengikuti cabang `status=tertahan` (held()): 2 Tertahan dari 30 -> halaman 2 dialihkan ke 1. */
    public function test_the_redirect_decision_uses_the_held_branch(): void
    {
        for ($i = 0; $i < 28; $i++) {
            $this->transfer($this->sy, $this->jp, ['status' => InterTenantTransferStatus::Berjalan]);
        }

        $this->heldLoanTransfer();
        $this->heldLoanTransfer();

        $this->actingAs($this->admin($this->sy))->withSession($this->tenantSession($this->sy))
            ->get(route('transfer-ledger.index', ['status' => 'tertahan', 'page' => 2]))
            ->assertRedirect(route('transfer-ledger.index', ['status' => 'tertahan', 'page' => 1]));
    }

    /** D7 */
    public function test_out_of_range_pages_redirect_and_page_one_skips_the_total_count(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->transfer($this->sy, $this->jp);
        }

        $user = $this->admin($this->sy);
        $session = $this->tenantSession($this->sy);
        $this->actingAs($user)->withSession($session)->get(route('transfer-ledger.index', ['page' => 2]))->assertOk();
        $this->actingAs($user)->withSession($session)->get(route('transfer-ledger.index', ['page' => 3]))
            ->assertRedirect(route('transfer-ledger.index', ['page' => 2]));

        $this->mockQuery(fn (MockInterface $mock) => $mock->shouldReceive('total')->never());
        $this->actingAs($user)->withSession($session)->get(route('transfer-ledger.index', ['page' => 1]))->assertOk();
        $this->actingAs($user)->withSession($session)->get(route('transfer-ledger.index'))->assertOk();

        $this->mockQuery(fn (MockInterface $mock) => $mock->shouldReceive('total')->once()->passthru());
        $this->actingAs($user)->withSession($session)->get(route('transfer-ledger.index', ['page' => 2]))->assertOk();
    }

    /** Tanpa baris: ?page=5 tidak dialihkan; ?page=-1 diabaikan tanpa total(). */
    public function test_an_empty_list_with_a_far_page_is_not_redirected_and_a_negative_page_is_ignored(): void
    {
        $user = $this->admin($this->sy);
        $session = $this->tenantSession($this->sy);

        $props = $this->loadScreen(route('transfer-ledger.index', ['page' => 5]), $user, $session, ['transfers'])['props'];
        $this->assertSame([], $props['transfers']['data']);
        $this->assertSame(5, $props['transfers']['current_page']);
        $this->assertSame(0, $props['transfers']['total']);

        $this->transfer($this->sy, $this->jp);
        $this->mockQuery(fn (MockInterface $mock) => $mock->shouldReceive('total')->never());
        $props = $this->loadScreen(route('transfer-ledger.index', ['page' => -1]), $user, $session, ['transfers'])['props'];
        $this->assertSame(1, $props['transfers']['current_page']);
        $this->assertCount(1, $props['transfers']['data']);
    }

    /** Parsial hanya `transfers`: has_any dan held_count (fn) tidak ikut berjalan. */
    public function test_the_partial_request_does_not_run_the_light_prop_queries(): void
    {
        $this->transfer($this->sy, $this->jp);
        $user = $this->admin($this->sy);
        $session = $this->tenantSession($this->sy);

        $this->mockQuery(function (MockInterface $mock): void {
            $mock->shouldReceive('hasAny')->once()->passthru();
            $mock->shouldReceive('heldCount')->once()->passthru();
        });
        $page = $this->actingAs($user)->withSession($session)->get(route('transfer-ledger.index'))->assertOk()->viewData('page');

        $this->mockQuery(function (MockInterface $mock): void {
            $mock->shouldReceive('hasAny')->never();
            $mock->shouldReceive('heldCount')->never();
        });
        $this->partialRequest($page['url'], $page['component'], $page['version'], ['transfers'], $user, $session)->assertOk();
    }

    /** D9 */
    public function test_a_failing_closure_is_rescued_and_reported(): void
    {
        $this->transfer($this->sy, $this->jp);
        $user = $this->admin($this->sy);
        $session = $this->tenantSession($this->sy);
        $page = $this->actingAs($user)->withSession($session)->get(route('transfer-ledger.index'))->assertOk()->viewData('page');

        Exceptions::fake();
        $this->mockQuery(fn (MockInterface $mock) => $mock->shouldReceive('paginate')->andThrow(new RuntimeException('uji gagal')));

        $partial = $this->partialRequest($page['url'], $page['component'], $page['version'], ['transfers'], $user, $session)->assertOk();

        $this->assertSame(['transfers'], $partial->json('rescuedProps'));
        Exceptions::assertReported(RuntimeException::class);
    }

    /** D10 */
    public function test_the_partial_response_carries_only_the_row_key(): void
    {
        $this->transfer($this->sy, $this->jp);

        $deferred = $this->loadScreen(route('transfer-ledger.index'), $this->admin($this->sy), $this->tenantSession($this->sy), ['transfers'])['deferred'];

        // `errors` = Inertia::always dari Inertia\Middleware::share (selalu ikut, bukan milik layar).
        $this->assertEqualsCanonicalizing(['errors', 'transfers'], array_keys($deferred));
    }
}
