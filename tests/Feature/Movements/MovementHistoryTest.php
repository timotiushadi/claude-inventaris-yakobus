<?php

namespace Tests\Feature\Movements;

use App\Contracts\Assets\AssetTransactionConditions;
use App\Exceptions\AssetTransferException;
use App\Models\Asset;
use App\Models\AssetTransfer;
use App\Models\Location;
use App\Models\MasterStatus;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TransferReason;
use App\Models\User;
use App\Support\Assets\AssetMover;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\LoadsDeferredInertiaProps;
use Tests\TestCase;

/**
 * Checkpoint 5.1b -- SCR-F01 Riwayat Pemindahan: wewenang `movement.view` per
 * role, isolasi tenant (ADR-0001), bentuk payload, nama master terbuang tetap
 * tampil (G-73), urutan, paginasi, batas tanggal WIB, dan tanpa N+1.
 */
class MovementHistoryTest extends TestCase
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
        $this->deferredScreenKeys = ['movements'];
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function actingAsRole(string $roleCode): static
    {
        $user = $this->userWithRole($this->tenant, Role::query()->where('code', $roleCode)->firstOrFail());

        $session = [TenantContext::SESSION_KEY => $this->tenant->id];
        $this->rememberActor($user, $session);

        return $this->actingAs($user)->withSession($session);
    }

    private function room(Location $main, string $name): Location
    {
        // Tanpa pabrik: faker unik untuk kode '#0' hanya punya 10 nilai.
        $room = new Location(['parent_id' => $main->id, 'code' => Location::nextRoomCodeSuggestion($main->id), 'name' => $name, 'is_active' => true]);
        $room->tenant_id = $main->tenant_id;
        $room->save();

        return $room;
    }

    /**
     * Satu aset dengan dua Ruangan dan satu Alasan, tanpa menyentuh faker unik berulang.
     *
     * @return array{asset: Asset, from: Location, to: Location, reason: TransferReason}
     */
    private function world(?Tenant $tenant = null): array
    {
        $tenant ??= $this->tenant;
        $main = Location::factory()->create(['tenant_id' => $tenant->id]);
        $from = $this->room($main, 'Ruang Asal');
        $to = $this->room($main, 'Ruang Tujuan');

        return [
            'asset' => Asset::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $from->id]),
            'from' => $from,
            'to' => $to,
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

    /**
     * @return array<string, array{0: string}>
     */
    public static function roles(): array
    {
        return array_map(fn (string $role): array => [$role], array_combine(
            ['admin', 'inventaris', 'sarpras', 'bendahara', 'sekretariat', 'romo', 'auditor'],
            ['admin', 'inventaris', 'sarpras', 'bendahara', 'sekretariat', 'romo', 'auditor'],
        ));
    }

    #[DataProvider('roles')]
    public function test_every_role_with_movement_view_can_open_the_screen(string $role): void
    {
        $this->actingAsRole($role)->getScreen(route('movements.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('movements/index'));
    }

    public function test_a_role_without_movement_view_is_forbidden(): void
    {
        $user = $this->userWithRole($this->tenant, $this->roleWith('uji-tanpa-pemindahan', ['asset.view']));

        $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->get(route('movements.index'))->assertForbidden();
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('movements.index'))->assertRedirect(route('login'));
    }

    public function test_rows_and_total_never_include_another_tenant(): void
    {
        $mine = $this->world();
        $this->transfer($mine);
        $foreign = $this->world($this->other);
        AssetTransfer::factory()->create([
            'asset_id' => $foreign['asset']->id,
            'from_location_id' => $foreign['from']->id,
            'to_location_id' => $foreign['to']->id,
            'master_transfer_reason_id' => $foreign['reason']->id,
        ]);

        $this->actingAsRole('admin')->getScreen(route('movements.index'))->assertInertia(fn (Assert $page) => $page
            ->has('movements.data', 1)
            ->where('movements.total', 1)
            ->where('movements.data.0.asset.id', $mine['asset']->id));
    }

    public function test_the_row_payload_has_the_agreed_shape(): void
    {
        $world = $this->world();
        $actor = User::factory()->create(['name' => 'Petugas Satu']);
        Carbon::setTestNow('2026-10-09 10:00:00');
        $transfer = $this->transfer($world, ['created_by' => $actor->id]);
        // Aset berada di tujuan baris ini, jadi koreksinya tidak terhalang.
        DB::table('assets')->where('id', $world['asset']->id)->update(['location_id' => $world['to']->id]);

        $this->actingAsRole('inventaris')->getScreen(route('movements.index'))->assertInertia(fn (Assert $page) => $page
            ->where('movements.data.0', [
                'id' => $transfer->id,
                'type' => 'transfer',
                'kind' => 'permanen',
                'occurred_at' => '2026-10-09T10:00:00+00:00',
                'asset' => [
                    'id' => $world['asset']->id,
                    'asset_number' => $world['asset']->asset_number,
                    'name' => $world['asset']->item->name,
                ],
                'from_room' => "{$world['from']->room_number} · Ruang Asal",
                'to_room' => "{$world['to']->room_number} · Ruang Tujuan",
                'reason' => 'Renovasi',
                'actor' => 'Petugas Satu',
                'during_audit_period' => false,
                'is_cancellation' => false,
                'cancels' => null,
                'cancelled_at' => null,
                'correction' => ['blocked_reason' => null],
            ])
            ->where('has_any', true)
            ->where('filters', [])
            ->where('can.view_asset', true)
            ->where('can.move_cta', true));
    }

    public function test_the_cta_needs_both_move_and_scan_and_the_asset_link_needs_asset_view(): void
    {
        $this->actingAsRole('auditor')->getScreen(route('movements.index'))->assertInertia(fn (Assert $page) => $page
            ->where('can.move_cta', false)
            ->where('can.move', false)
            ->where('can.view_asset', true));

        $moveOnly = $this->userWithRole($this->tenant, $this->roleWith('uji-pindah', ['movement.view', 'asset.move']));
        $session = [TenantContext::SESSION_KEY => $this->tenant->id];
        $this->rememberActor($moveOnly, $session);
        $this->actingAs($moveOnly)->withSession($session)
            ->getScreen(route('movements.index'))->assertInertia(fn (Assert $page) => $page
            ->where('can.move_cta', false)
            ->where('can.move', true)
            ->where('can.view_asset', false));
    }

    public function test_a_discarded_room_and_reason_still_show_their_names(): void
    {
        $world = $this->world();
        $this->transfer($world);
        // Pembuangan lewat model ditolak selama Ruangan masih dipakai aset (BR-09); yang diuji di sini hanya pembacaan.
        DB::table('locations')->whereIn('id', [$world['from']->id, $world['to']->id])->update(['deleted_at' => now()]);
        DB::table('master_transfer_reasons')->where('id', $world['reason']->id)->update(['deleted_at' => now()]);

        $this->actingAsRole('admin')->getScreen(route('movements.index'))->assertInertia(fn (Assert $page) => $page
            ->where('movements.data.0.from_room', "{$world['from']->room_number} · Ruang Asal")
            ->where('movements.data.0.to_room', "{$world['to']->room_number} · Ruang Tujuan")
            ->where('movements.data.0.reason', 'Renovasi'));
    }

    public function test_newest_first_with_the_id_as_tie_breaker(): void
    {
        $world = $this->world();
        Carbon::setTestNow('2026-10-09 10:00:00');
        $oldest = $this->transfer($world);
        Carbon::setTestNow('2026-10-09 12:00:00');
        $tieA = $this->transfer($world, ['id' => '00000000-0000-7000-8000-000000000001']);
        $tieB = $this->transfer($world, ['id' => '00000000-0000-7000-8000-000000000002']);

        $this->actingAsRole('admin')->getScreen(route('movements.index'))->assertInertia(fn (Assert $page) => $page
            ->where('movements.data', fn ($rows): bool => collect($rows)->pluck('id')->all() === [$tieB->id, $tieA->id, $oldest->id]));
    }

    public function test_pagination_has_25_rows_per_page(): void
    {
        $world = $this->world();
        $now = now();
        DB::table('asset_transfers')->insert(collect(range(1, 26))->map(fn (int $i): array => [
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->tenant->id,
            'asset_id' => $world['asset']->id,
            'from_location_id' => $world['from']->id,
            'to_location_id' => $world['to']->id,
            'master_transfer_reason_id' => $world['reason']->id,
            'kind' => 'permanen',
            'during_audit_period' => false,
            'is_cancellation' => false,
            'created_by' => User::factory()->create()->id,
            'created_at' => $now->copy()->subMinutes($i),
        ])->all());

        $this->actingAsRole('admin')->getScreen(route('movements.index'))->assertInertia(fn (Assert $page) => $page
            ->has('movements.data', 25)->where('movements.total', 26)->where('movements.last_page', 2)->where('movements.prev_url', null));
        $this->actingAsRole('admin')->getScreen(route('movements.index', ['page' => 2]))->assertInertia(fn (Assert $page) => $page
            ->has('movements.data', 1)->where('movements.current_page', 2));
    }

    public function test_a_page_beyond_the_last_redirects_to_the_last_page(): void
    {
        $this->transfer($this->world());

        $this->actingAsRole('admin')->get(route('movements.index', ['page' => 99]))
            ->assertRedirect(route('movements.index', ['page' => 1]));
    }

    public function test_the_date_range_uses_wib_day_boundaries(): void
    {
        $world = $this->world();
        // WIB = UTC+7: 23.59 WIB tanggal 8 = 16.59 UTC tanggal 8; 00.00 WIB tanggal 9 = 17.00 UTC tanggal 8;
        // 23.30 WIB tanggal 9 = 16.30 UTC tanggal 9; 00.30 WIB tanggal 10 = 17.30 UTC tanggal 9.
        $older = $this->transfer($world, ['created_at' => '2026-10-08 16:59:00']);
        $early = $this->transfer($world, ['created_at' => '2026-10-08 17:00:00']);
        $inside = $this->transfer($world, ['created_at' => '2026-10-09 16:30:00']);
        $outside = $this->transfer($world, ['created_at' => '2026-10-09 17:30:00']);

        $ids = fn (array $query): array => collect($this->actingAsRole('admin')->getScreen(route('movements.index', $query))->viewData('page')['props']['movements']['data'])->pluck('id')->all();

        $this->assertSame([$inside->id, $early->id], $ids(['from' => '2026-10-09', 'to' => '2026-10-09']));
        $this->assertSame([$outside->id], $ids(['from' => '2026-10-10', 'to' => '2026-10-10']));
        $this->assertSame([$outside->id, $inside->id, $early->id], $ids(['from' => '2026-10-09']));
        $this->assertSame([$older->id], $ids(['to' => '2026-10-08']));
    }

    public function test_invalid_filters_are_ignored(): void
    {
        $this->transfer($this->world());

        $this->actingAsRole('admin')->getScreen(route('movements.index', ['from' => 'bukan-tanggal', 'to' => '2026-02-31', 'page' => 'x']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->has('movements.data', 1)->where('filters', []));
    }

    public function test_the_kind_filter_keeps_only_that_form_and_is_echoed_back(): void
    {
        $world = $this->world();
        $permanent = $this->transfer($world, ['kind' => 'permanen', 'created_at' => '2026-10-09 10:00:00']);
        $bulk = $this->transfer($world, ['kind' => 'massal', 'created_at' => '2026-10-09 11:00:00']);

        $visit = fn (array $query) => $this->actingAsRole('admin')->getScreen(route('movements.index', $query));
        $ids = fn (array $query): array => collect($visit($query)->viewData('page')['props']['movements']['data'])->pluck('id')->all();

        $this->assertSame([$bulk->id], $ids(['kind' => 'massal']));
        $this->assertSame([$permanent->id], $ids(['kind' => 'permanen']));
        $this->assertSame([$bulk->id, $permanent->id], $ids([]));
        $visit(['kind' => 'massal'])->assertInertia(fn (Assert $page) => $page->where('filters', ['kind' => 'massal'])->where('movements.total', 1));
    }

    public function test_an_unknown_kind_is_ignored(): void
    {
        $this->transfer($this->world());

        $this->actingAsRole('admin')->getScreen(route('movements.index', ['kind' => 'sementara']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->has('movements.data', 1)->where('filters', []));
    }

    public function test_the_query_count_does_not_grow_with_the_number_of_rows(): void
    {
        $world = $this->world();
        $this->transfer($world);

        // Diukur pada permintaan TERTUNDA, dengan jumlah baris diverifikasi (rescue membuat gagal tetap 200).
        $count = function (int $rows): int {
            $this->actingAsRole('admin');

            return count($this->deferredQueries(route('movements.index'), ['movements'], $this->deferredActor, $this->deferredSession, 'movements.data', $rows));
        };

        $one = $count(1);

        for ($i = 0; $i < 9; $i++) {
            $other = $this->world();
            $this->transfer($other);
        }

        $this->assertSame($one, $count(10));
    }

    public function test_there_is_no_route_to_change_or_delete_movements(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route): bool => str_starts_with($route->uri(), 'movements'));

        // Pemindahan Massal (5.3) hanya MENAMBAH riwayat lewat `POST movements/bulk`; selebihnya baca saja.
        $verbs = $routes->reject(fn ($route): bool => $route->uri() === 'movements/bulk' && in_array('POST', $route->methods(), true))
            ->flatMap(fn ($route) => $route->methods())
            ->unique()->values()->all();

        $this->assertEqualsCanonicalizing(['GET', 'HEAD'], $verbs);
        $this->assertEqualsCanonicalizing(['GET', 'HEAD', 'POST'], $routes->flatMap(fn ($route) => $route->methods())->unique()->values()->all());
    }

    /**
     * @param  array{asset: Asset, from: Location, to: Location, reason: TransferReason}  $world
     */
    private function realMove(array $world): AssetTransfer
    {
        Carbon::setTestNow(Carbon::now()->addMinute());

        return app(AssetMover::class)->move($world['asset'], $world['to']->id, $world['reason']->id, $world['asset']->fresh()->location_id, User::factory()->create());
    }

    /**
     * @return array<string, mixed>
     */
    private function rowOf(AssetTransfer $transfer, string $role = 'admin'): array
    {
        $props = $this->actingAsRole($role)->getScreen(route('movements.index'))->assertOk()->viewData('page')['props'];

        return collect($props['movements']['data'])->firstWhere('id', $transfer->id);
    }

    public function test_correction_and_its_options_are_only_sent_to_holders_of_asset_move(): void
    {
        $world = $this->world();
        $transfer = $this->realMove($world);

        foreach (['admin', 'inventaris', 'sarpras'] as $role) {
            $this->assertSame(['blocked_reason' => null], $this->rowOf($transfer, $role)['correction'], $role);
        }

        foreach (['bendahara', 'sekretariat', 'romo', 'auditor'] as $role) {
            $this->assertNull($this->rowOf($transfer, $role)['correction'], $role);
            $this->actingAsRole($role)->getScreen(route('movements.index'))->assertInertia(fn (Assert $page) => $page->where('correction_options', null));
        }
    }

    public function test_correction_options_list_only_active_reasons_of_the_tenant(): void
    {
        $world = $this->world();
        $this->realMove($world);
        $inactive = TransferReason::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Nonaktif', 'is_active' => false]);
        $foreign = TransferReason::factory()->create(['tenant_id' => $this->other->id, 'name' => 'Milik Tenant Lain']);

        $this->actingAsRole('admin')->getScreen(route('movements.index'))->assertInertia(fn (Assert $page) => $page
            ->where('correction_options.reasons', function ($reasons) use ($world, $inactive, $foreign): bool {
                $ids = collect($reasons)->pluck('id')->all();

                $this->assertSame([$world['reason']->id], $ids);
                $this->assertNotContains($inactive->id, $ids);
                $this->assertNotContains($foreign->id, $ids);
                $this->assertSame(['id', 'name'], array_keys((array) $reasons[0]));

                return true;
            }));
    }

    public function test_the_origin_row_and_the_cancellation_row_mark_each_other_and_have_no_correction(): void
    {
        $world = $this->world();
        $transfer = $this->realMove($world);
        Carbon::setTestNow(Carbon::now()->addMinute());
        $cancellation = app(AssetMover::class)->cancelTransfer($transfer, $world['reason']->id, User::factory()->create());

        $origin = $this->rowOf($transfer);
        $this->assertSame($cancellation->created_at->toIso8601String(), $origin['cancelled_at']);
        $this->assertNull($origin['cancels']);
        $this->assertNull($origin['correction'], 'Baris yang sudah dibatalkan memakai penanda, bukan tombol.');
        $this->assertFalse($origin['is_cancellation']);

        $row = $this->rowOf($cancellation);
        $this->assertTrue($row['is_cancellation']);
        $this->assertSame(['id' => $transfer->id, 'occurred_at' => $transfer->created_at->toIso8601String()], $row['cancels']);
        $this->assertNull($row['cancelled_at']);
        $this->assertNull($row['correction'], 'Pembatalan atas pembatalan dilarang.');
    }

    public function test_only_the_latest_row_of_an_asset_is_offered_and_older_rows_explain_why(): void
    {
        $world = $this->world();
        $first = $this->realMove($world);
        $back = $this->room($world['to']->parent, 'Ruang Ketiga');
        $second = $this->realMove([...$world, 'to' => $back]);

        $this->assertSame(['blocked_reason' => null], $this->rowOf($second)['correction']);
        $this->assertSame(
            ['blocked_reason' => AssetTransferException::messageFor(AssetTransferException::REASON_TRANSFER_NOT_LATEST)],
            $this->rowOf($first)['correction'],
        );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function correctionScenarios(): array
    {
        return [
            'boleh' => ['allowed'],
            'status mengunci' => ['locked'],
            'dipinjam' => ['on_loan'],
            'asal nonaktif' => ['origin_inactive'],
            'asal dibuang' => ['origin_discarded'],
            'asal placeholder' => ['origin_placeholder'],
            'PO aktif' => ['in_po'],
            'penjaga lokasi' => ['location_guard'],
            'bukan terbaru' => ['not_latest'],
            'sudah dibatalkan' => ['already_cancelled'],
            'baris pembatalan' => ['cancellation_row'],
        ];
    }

    private function bindActivePurchaseOrder(): void
    {
        $this->app->bind(AssetTransactionConditions::class, fn () => new class implements AssetTransactionConditions
        {
            public function isInActivePurchaseOrder(Asset $asset): bool
            {
                return true;
            }

            public function runningAuditPeriodId(string $tenantId): ?string
            {
                return null;
            }
        });
    }

    /**
     * TES KESEPAKATAN: `correction.blocked_reason === null` jika dan hanya jika
     * `cancelTransfer` berhasil; baris tanpa `correction` (sudah dibatalkan atau
     * baris pembatalan) selalu ditolak penulis.
     */
    #[DataProvider('correctionScenarios')]
    public function test_the_hint_agrees_with_the_writer(string $scenario): void
    {
        $world = $this->world();
        $transfer = $this->realMove($world);
        $locking = MasterStatus::factory()->create(['mengunci_transaksi' => true, 'is_system' => false]);
        $user = User::factory()->create();

        match ($scenario) {
            'locked' => DB::table('assets')->where('id', $world['asset']->id)->update(['master_status_id' => $locking->id]),
            'on_loan' => DB::table('assets')->where('id', $world['asset']->id)->update(['is_on_loan' => true]),
            'origin_inactive' => DB::table('locations')->where('id', $world['from']->id)->update(['is_active' => false]),
            'origin_discarded' => DB::table('locations')->where('id', $world['from']->id)->update(['deleted_at' => now()]),
            'origin_placeholder' => DB::table('locations')->where('id', $world['from']->parent_id)->update(['code' => Location::CODE_UNKNOWN]),
            'in_po' => $this->bindActivePurchaseOrder(),
            'location_guard' => DB::table('assets')->where('id', $world['asset']->id)->update(['location_id' => $this->room($world['to']->parent, 'Ruang Lain')->id]),
            'not_latest' => $this->realMove([...$world, 'to' => $this->room($world['to']->parent, 'Ruang Ketiga')]),
            'already_cancelled' => app(AssetMover::class)->cancelTransfer($transfer, $world['reason']->id, $user),
            'cancellation_row' => $transfer = app(AssetMover::class)->cancelTransfer($transfer, $world['reason']->id, $user),
            default => null,
        };

        // Dipecahkan SESUDAH skenario: kondisi transaksi (mis. PO aktif) dibaca konstruktor.
        $mover = app(AssetMover::class);
        $correction = $this->rowOf($transfer)['correction'];

        try {
            $mover->cancelTransfer(AssetTransfer::query()->findOrFail($transfer->id), $world['reason']->id, $user);
            $succeeded = true;
        } catch (AssetTransferException) {
            $succeeded = false;
        }

        if (in_array($scenario, ['already_cancelled', 'cancellation_row'], true)) {
            $this->assertNull($correction);
            $this->assertFalse($succeeded);

            return;
        }

        $this->assertNotNull($correction);
        $this->assertSame($succeeded, $correction['blocked_reason'] === null);
        $this->assertSame($scenario === 'allowed', $succeeded);
    }

    public function test_the_query_count_with_correction_does_not_grow_with_the_number_of_rows(): void
    {
        $count = function (int $rows): int {
            $this->actingAsRole('admin');

            return count($this->deferredQueries(route('movements.index'), ['movements'], $this->deferredActor, $this->deferredSession, 'movements.data', $rows));
        };

        // Satu pasang pembatalan sejak awal supaya kedua pemuatan penanda sudah ikut terhitung.
        $first = $this->world();
        app(AssetMover::class)->cancelTransfer($this->realMove($first), $first['reason']->id, User::factory()->create());
        $one = $count(2);

        for ($i = 0; $i < 9; $i++) {
            $world = $this->world();
            $transfer = $this->realMove($world);

            if ($i % 3 === 0) {
                app(AssetMover::class)->cancelTransfer($transfer, $world['reason']->id, User::factory()->create());
            }
        }

        // 2 baris awal (asal + pembatalan) + 9 aset baru dengan pemindahan (+3 pembatalan di i = 0, 3, 6).
        $this->assertSame($one, $count(2 + 9 + 3), 'Penanda dan petunjuk koreksi tidak menambah kueri per baris.');
    }
}
