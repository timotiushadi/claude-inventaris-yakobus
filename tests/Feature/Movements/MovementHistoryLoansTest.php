<?php

namespace Tests\Feature\Movements;

use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\AssetTransfer;
use App\Models\Borrower;
use App\Models\Location;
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
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\LoadsDeferredInertiaProps;
use Tests\TestCase;

/**
 * Checkpoint 5.4b -- SCR-F01 Riwayat Pemindahan yang kini memuat dua jenis baris
 * (pemindahan dan peminjaman) lewat satu kueri union ringan lalu hydrate per jenis.
 * Yang dijaga: urutan dan paginasi melintasi dua jenis, filter Bentuk, rentang tanggal
 * WIB di kedua bagian, ISOLASI TENANT di KEDUA bagian union, `has_any`, jumlah kueri tetap,
 * dan logika koreksi yang tidak berubah.
 */
class MovementHistoryLoansTest extends TestCase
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

    private function actingAsRole(string $roleCode = 'admin'): static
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
     * Peminjaman tertutup (tidak bentrok dengan UNIQUE peminjaman terbuka), pada aset sendiri.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function loan(?Tenant $tenant = null, array $overrides = []): AssetLoan
    {
        $asset = Asset::factory()->create(['tenant_id' => ($tenant ?? $this->tenant)->id]);

        return AssetLoan::factory()->returned()->create(['asset_id' => $asset->id, ...$overrides]);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<string>
     */
    private function ids(array $query = []): array
    {
        $props = $this->actingAsRole()->getScreen(route('movements.index', $query))->assertOk()->viewData('page')['props'];

        return collect($props['movements']['data'])->pluck('id')->all();
    }

    public function test_a_loan_row_has_the_agreed_shape_and_no_rooms(): void
    {
        $actor = User::factory()->create(['name' => 'Petugas Pinjam']);
        $borrower = Borrower::factory()->create(['tenant_id' => $this->tenant->id, 'phone' => '0812-RAHASIA-77', 'address' => 'Jl. Rahasia 99']);
        Carbon::setTestNow('2026-10-09 10:00:00');
        $loan = $this->loan(null, [
            'borrower_id' => $borrower->id, 'created_by' => $actor->id,
            'loan_date' => '2026-10-01', 'planned_return_date' => '2026-10-08', 'actual_return_date' => '2026-10-09',
        ]);

        $response = $this->actingAsRole('romo')->getScreen(route('movements.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('movements.data.0', [
                'id' => $loan->id,
                'type' => 'loan',
                'kind' => 'peminjaman',
                'occurred_at' => '2026-10-09T10:00:00+00:00',
                'asset' => ['id' => $loan->asset->id, 'asset_number' => $loan->asset->asset_number, 'name' => $loan->asset->item->name],
                'borrower' => ['name' => $borrower->name, 'institution' => $borrower->institution, 'internal_tenant' => null],
                'loan_date' => '2026-10-01',
                'planned_return_date' => '2026-10-08',
                'actual_return_date' => '2026-10-09',
                'state' => 'returned',
                'actor' => 'Petugas Pinjam',
            ])
            ->where('has_any', true));
        // Dibaca pada respons TERTUNDA, dengan kontrol positif (peminjam memang ada di sana).
        $this->assertStringContainsString($borrower->name, $this->lastDeferredPartial->getContent());
        $this->assertStringNotContainsString('RAHASIA', $this->lastDeferredPartial->getContent());
        $this->assertStringNotContainsString('RAHASIA', $response->getContent());
    }

    public function test_the_two_kinds_are_interleaved_newest_first(): void
    {
        $world = $this->world();
        $oldest = $this->transfer($world, ['created_at' => '2026-10-09 08:00:00']);
        $loanMid = $this->loan(null, ['created_at' => '2026-10-09 09:00:00']);
        $newest = $this->transfer($world, ['created_at' => '2026-10-09 10:00:00']);
        $loanNewest = $this->loan(null, ['created_at' => '2026-10-09 11:00:00']);

        $this->assertSame([$loanNewest->id, $newest->id, $loanMid->id, $oldest->id], $this->ids());
    }

    public function test_the_id_breaks_ties_across_kinds(): void
    {
        $world = $this->world();
        $transfer = $this->transfer($world, ['id' => '00000000-0000-7000-8000-000000000001', 'created_at' => '2026-10-09 08:00:00']);
        $loan = $this->loan(null, ['id' => '00000000-0000-7000-8000-000000000002', 'created_at' => '2026-10-09 08:00:00']);

        $this->assertSame([$loan->id, $transfer->id], $this->ids());
    }

    public function test_pagination_crosses_both_kinds(): void
    {
        $world = $this->world();
        $actor = User::factory()->create();
        $borrower = Borrower::factory()->create(['tenant_id' => $this->tenant->id]);
        $base = Carbon::parse('2026-10-09 12:00:00');
        $expected = [];
        $transfers = [];
        $loans = [];

        foreach (range(1, 28) as $i) {
            $id = (string) Str::uuid7();
            $expected[] = [$base->copy()->subMinutes($i)->toDateTimeString(), $id];

            if ($i % 2 === 0) {
                $transfers[] = [
                    'id' => $id, 'tenant_id' => $this->tenant->id, 'asset_id' => $world['asset']->id,
                    'from_location_id' => $world['from']->id, 'to_location_id' => $world['to']->id,
                    'master_transfer_reason_id' => $world['reason']->id, 'kind' => 'permanen',
                    'during_audit_period' => false, 'is_cancellation' => false, 'created_by' => $actor->id,
                    'created_at' => $base->copy()->subMinutes($i),
                ];
            } else {
                $loans[] = [
                    'id' => $id, 'tenant_id' => $this->tenant->id, 'asset_id' => $world['asset']->id,
                    'borrower_id' => $borrower->id, 'loan_date' => '2026-10-01', 'planned_return_date' => '2026-10-05',
                    'actual_return_date' => '2026-10-04', 'returned_by_name' => 'Pak Budi', 'created_by' => $actor->id,
                    'returned_by' => $actor->id, 'created_at' => $base->copy()->subMinutes($i), 'updated_at' => $base->copy()->subMinutes($i),
                ];
            }
        }

        DB::table('asset_transfers')->insert($transfers);
        DB::table('asset_loans')->insert($loans);

        $first = $this->actingAsRole()->getScreen(route('movements.index'))->viewData('page')['props']['movements'];
        $second = $this->actingAsRole()->getScreen(route('movements.index', ['page' => 2]))->viewData('page')['props']['movements'];

        $this->assertSame(28, $first['total']);
        $this->assertSame(2, $first['last_page']);
        $this->assertCount(25, $first['data']);
        $this->assertCount(3, $second['data']);

        $all = array_merge(array_column($first['data'], 'id'), array_column($second['data'], 'id'));
        $this->assertSame(array_column($expected, 1), $all);
        $this->assertCount(28, array_unique($all));
        $this->assertContains('loan', array_column($first['data'], 'type'));
        $this->assertContains('transfer', array_column($first['data'], 'type'));
    }

    public function test_the_kind_filter_selects_the_right_part_of_the_union(): void
    {
        $world = $this->world();
        $permanent = $this->transfer($world, ['kind' => 'permanen', 'created_at' => '2026-10-09 10:00:00']);
        $bulk = $this->transfer($world, ['kind' => 'massal', 'created_at' => '2026-10-09 11:00:00']);
        $loan = $this->loan(null, ['created_at' => '2026-10-09 12:00:00']);

        $this->assertSame([$loan->id], $this->ids(['kind' => 'peminjaman']));
        $this->assertSame([$permanent->id], $this->ids(['kind' => 'permanen']));
        $this->assertSame([$bulk->id], $this->ids(['kind' => 'massal']));
        $this->assertSame([$loan->id, $bulk->id, $permanent->id], $this->ids());

        $this->actingAsRole()->getScreen(route('movements.index', ['kind' => 'peminjaman']))->assertInertia(fn (Assert $page) => $page
            ->where('filters', ['kind' => 'peminjaman'])->where('movements.total', 1));
    }

    public function test_the_date_range_uses_wib_boundaries_for_both_kinds(): void
    {
        $world = $this->world();
        // WIB = UTC+7: 23.59 WIB tanggal 8 = 16.59 UTC tanggal 8; 00.00 WIB tanggal 9 = 17.00 UTC tanggal 8;
        // 23.30 WIB tanggal 9 = 16.30 UTC tanggal 9; 00.30 WIB tanggal 10 = 17.30 UTC tanggal 9.
        $transferBefore = $this->transfer($world, ['created_at' => '2026-10-08 16:59:00']);
        $loanEarly = $this->loan(null, ['created_at' => '2026-10-08 17:00:00']);
        $transferInside = $this->transfer($world, ['created_at' => '2026-10-09 16:30:00']);
        $loanOutside = $this->loan(null, ['created_at' => '2026-10-09 17:30:00']);

        $this->assertSame([$transferInside->id, $loanEarly->id], $this->ids(['from' => '2026-10-09', 'to' => '2026-10-09']));
        $this->assertSame([$loanOutside->id], $this->ids(['from' => '2026-10-10', 'to' => '2026-10-10']));
        $this->assertSame([$transferBefore->id], $this->ids(['to' => '2026-10-08']));
        $this->assertSame([$loanEarly->id], $this->ids(['from' => '2026-10-09', 'to' => '2026-10-09', 'kind' => 'peminjaman']));
    }

    public function test_the_union_never_leaks_another_tenant_in_either_part(): void
    {
        $mineWorld = $this->world();
        $mineTransfer = $this->transfer($mineWorld, ['created_at' => '2026-10-09 10:00:00']);
        $mineLoan = $this->loan(null, ['created_at' => '2026-10-09 11:00:00']);

        $foreignWorld = $this->world($this->other);
        AssetTransfer::factory()->create([
            'asset_id' => $foreignWorld['asset']->id, 'from_location_id' => $foreignWorld['from']->id,
            'to_location_id' => $foreignWorld['to']->id, 'master_transfer_reason_id' => $foreignWorld['reason']->id,
            'created_at' => '2026-10-09 12:00:00',
        ]);
        $this->loan($this->other, ['created_at' => '2026-10-09 13:00:00']);
        $this->loan($this->other, ['created_at' => '2026-10-09 14:00:00']);

        $this->assertSame([$mineLoan->id, $mineTransfer->id], $this->ids());
        $this->assertSame([$mineLoan->id], $this->ids(['kind' => 'peminjaman']));

        $this->actingAsRole()->getScreen(route('movements.index'))->assertInertia(fn (Assert $page) => $page->where('movements.total', 2));
    }

    public function test_has_any_is_true_with_only_loans_and_false_with_nothing(): void
    {
        $this->actingAsRole()->getScreen(route('movements.index'))->assertInertia(fn (Assert $page) => $page
            ->where('has_any', false)->where('movements.total', 0));

        $this->loan();

        $this->actingAsRole()->getScreen(route('movements.index'))->assertInertia(fn (Assert $page) => $page
            ->where('has_any', true)->where('movements.total', 1)->where('movements.data.0.type', 'loan'));
    }

    public function test_a_foreign_only_history_still_counts_as_empty(): void
    {
        $this->loan($this->other);

        $this->actingAsRole()->getScreen(route('movements.index'))->assertInertia(fn (Assert $page) => $page
            ->where('has_any', false)->where('movements.total', 0));
    }

    public function test_the_query_count_does_not_grow_with_the_number_of_rows(): void
    {
        $world = $this->world();
        $this->transfer($world);
        // Peminjam Internal sejak awal: kueri `internalTenant` baru ada bila ada yang Internal.
        $first = Borrower::factory()->create(['tenant_id' => $this->tenant->id, 'internal_tenant_id' => $this->other->id]);
        $this->loan(null, ['borrower_id' => $first->id]);

        // Diukur pada permintaan TERTUNDA; Peminjam Internal ikut supaya N+1 `internalTenant` terdeteksi.
        $count = function (int $rows): int {
            $this->actingAsRole();

            return count($this->deferredQueries(route('movements.index'), ['movements'], $this->deferredActor, $this->deferredSession, 'movements.data', $rows));
        };

        $one = $count(2);

        for ($i = 0; $i < 2; $i++) {
            $this->transfer($world);
            $internal = Borrower::factory()->create(['tenant_id' => $this->tenant->id, 'internal_tenant_id' => $this->other->id]);
            $this->loan(null, ['borrower_id' => $internal->id]);
        }

        $this->assertSame($one, $count(6));
    }

    public function test_correction_logic_is_unchanged_and_only_applies_to_transfer_rows(): void
    {
        $world = $this->world();
        Carbon::setTestNow('2026-10-09 10:00:00');
        $transfer = app(AssetMover::class)->move($world['asset'], $world['to']->id, $world['reason']->id, $world['asset']->fresh()->location_id, User::factory()->create());
        Carbon::setTestNow('2026-10-09 11:00:00');
        $cancellation = app(AssetMover::class)->cancelTransfer($transfer, $world['reason']->id, User::factory()->create());
        $loan = $this->loan(null, ['created_at' => '2026-10-09 12:00:00']);

        $rows = collect($this->actingAsRole()->getScreen(route('movements.index'))->viewData('page')['props']['movements']['data'])->keyBy('id');

        $this->assertSame([$loan->id, $cancellation->id, $transfer->id], $rows->keys()->all());
        $this->assertArrayNotHasKey('correction', $rows[$loan->id]);
        $this->assertArrayNotHasKey('cancels', $rows[$loan->id]);
        $this->assertTrue($rows[$cancellation->id]['is_cancellation']);
        $this->assertSame($transfer->id, $rows[$cancellation->id]['cancels']['id']);
        $this->assertNull($rows[$cancellation->id]['correction']);
        $this->assertSame($cancellation->created_at->toIso8601String(), $rows[$transfer->id]['cancelled_at']);
        $this->assertNull($rows[$transfer->id]['correction']);
    }
}
