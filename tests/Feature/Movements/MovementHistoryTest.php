<?php

namespace Tests\Feature\Movements;

use App\Models\Asset;
use App\Models\AssetTransfer;
use App\Models\Location;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TransferReason;
use App\Models\User;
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
use Tests\TestCase;

/**
 * Checkpoint 5.1b -- SCR-F01 Riwayat Pemindahan: wewenang `movement.view` per
 * role, isolasi tenant (ADR-0001), bentuk payload, nama master terbuang tetap
 * tampil (G-73), urutan, paginasi, batas tanggal WIB, dan tanpa N+1.
 */
class MovementHistoryTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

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

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function actingAsRole(string $roleCode): static
    {
        $user = $this->userWithRole($this->tenant, Role::query()->where('code', $roleCode)->firstOrFail());

        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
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
        $this->actingAsRole($role)->get(route('movements.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('movements/index'));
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

        $this->actingAsRole('admin')->get(route('movements.index'))->assertInertia(fn (Assert $page) => $page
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

        $this->actingAsRole('inventaris')->get(route('movements.index'))->assertInertia(fn (Assert $page) => $page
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
            ])
            ->where('has_any', true)
            ->where('filters', [])
            ->where('can.view_asset', true)
            ->where('can.move_cta', true));
    }

    public function test_the_cta_needs_both_move_and_scan_and_the_asset_link_needs_asset_view(): void
    {
        $this->actingAsRole('auditor')->get(route('movements.index'))->assertInertia(fn (Assert $page) => $page
            ->where('can.move_cta', false)
            ->where('can.view_asset', true));

        $moveOnly = $this->userWithRole($this->tenant, $this->roleWith('uji-pindah', ['movement.view', 'asset.move']));
        $this->actingAs($moveOnly)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->get(route('movements.index'))->assertInertia(fn (Assert $page) => $page
            ->where('can.move_cta', false)
            ->where('can.view_asset', false));
    }

    public function test_a_discarded_room_and_reason_still_show_their_names(): void
    {
        $world = $this->world();
        $this->transfer($world);
        // Pembuangan lewat model ditolak selama Ruangan masih dipakai aset (BR-09); yang diuji di sini hanya pembacaan.
        DB::table('locations')->whereIn('id', [$world['from']->id, $world['to']->id])->update(['deleted_at' => now()]);
        DB::table('master_transfer_reasons')->where('id', $world['reason']->id)->update(['deleted_at' => now()]);

        $this->actingAsRole('admin')->get(route('movements.index'))->assertInertia(fn (Assert $page) => $page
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

        $this->actingAsRole('admin')->get(route('movements.index'))->assertInertia(fn (Assert $page) => $page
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

        $this->actingAsRole('admin')->get(route('movements.index'))->assertInertia(fn (Assert $page) => $page
            ->has('movements.data', 25)->where('movements.total', 26)->where('movements.last_page', 2)->where('movements.prev_url', null));
        $this->actingAsRole('admin')->get(route('movements.index', ['page' => 2]))->assertInertia(fn (Assert $page) => $page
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

        $ids = fn (array $query): array => collect($this->actingAsRole('admin')->get(route('movements.index', $query))->viewData('page')['props']['movements']['data'])->pluck('id')->all();

        $this->assertSame([$inside->id, $early->id], $ids(['from' => '2026-10-09', 'to' => '2026-10-09']));
        $this->assertSame([$outside->id], $ids(['from' => '2026-10-10', 'to' => '2026-10-10']));
        $this->assertSame([$outside->id, $inside->id, $early->id], $ids(['from' => '2026-10-09']));
        $this->assertSame([$older->id], $ids(['to' => '2026-10-08']));
    }

    public function test_invalid_filters_are_ignored(): void
    {
        $this->transfer($this->world());

        $this->actingAsRole('admin')->get(route('movements.index', ['from' => 'bukan-tanggal', 'to' => '2026-02-31', 'page' => 'x']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->has('movements.data', 1)->where('filters', []));
    }

    public function test_the_query_count_does_not_grow_with_the_number_of_rows(): void
    {
        $world = $this->world();
        $this->transfer($world);

        $count = function (): int {
            $this->actingAsRole('admin');
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('movements.index'))->assertOk();

            return count(DB::getQueryLog());
        };

        $one = $count();

        for ($i = 0; $i < 9; $i++) {
            $other = $this->world();
            $this->transfer($other);
        }

        $this->assertSame($one, $count());
    }

    public function test_there_is_no_route_to_change_or_delete_movements(): void
    {
        $verbs = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route): bool => str_starts_with($route->uri(), 'movements'))
            ->flatMap(fn ($route) => $route->methods())
            ->unique()->values()->all();

        $this->assertEqualsCanonicalizing(['GET', 'HEAD'], $verbs);
    }
}
