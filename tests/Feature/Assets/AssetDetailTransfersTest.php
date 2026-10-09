<?php

namespace Tests\Feature\Assets;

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
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 5.1b -- sisi baca aksi Pindahkan dan tab Riwayat Pemindahan di
 * Detail Aset (SCR-C03, SCR-F02): `can.move` per role, alasan terhalang, pilihan
 * tujuan yang SEJALAN dengan {@see AssetMover}, dan riwayat yang hanya dikirim
 * kepada pemegang `movement.view`.
 */
class AssetDetailTransfersTest extends TestCase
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

    /**
     * @param  list<string>  $capabilities
     */
    private function actingAsCustomRole(array $capabilities): static
    {
        $user = $this->userWithRole($this->tenant, $this->roleWith('uji-peran', $capabilities));

        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function asset(array $overrides = [], string $statusCode = 'BAIK'): Asset
    {
        return Asset::factory()->create([
            'tenant_id' => $this->tenant->id,
            'master_status_id' => MasterStatus::query()->where('code', $statusCode)->firstOrFail()->id,
            ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function room(?Location $main = null, ?Tenant $tenant = null, array $overrides = []): Location
    {
        $main ??= Location::factory()->create(['tenant_id' => ($tenant ?? $this->tenant)->id]);

        // Tanpa pabrik: faker unik untuk kode '#0' hanya punya 10 nilai dan tiap Lokasi memakainya.
        $room = new Location([
            'parent_id' => $main->id,
            'code' => Location::nextRoomCodeSuggestion($main->id),
            'name' => 'Ruang '.Str::random(8),
            'is_active' => true,
            ...$overrides,
        ]);
        $room->tenant_id = $main->tenant_id;
        $room->save();

        return $room;
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function moveCapability(): array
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

    #[DataProvider('moveCapability')]
    public function test_can_move_follows_the_asset_move_capability(string $role, bool $expected): void
    {
        $asset = $this->asset();
        $this->room();

        $this->actingAsRole($role)->get(route('assets.show', $asset))->assertOk()->assertInertia(function (Assert $page) use ($asset, $expected): void {
            $page->where('asset.location_id', $asset->location_id)
                ->where('can.move', $expected)
                ->where('move_blocked_reason', null);

            if ($expected) {
                $page->has('transfer_options.rooms', 1)->has('transfer_options.reasons');
            } else {
                $page->where('transfer_options', null);
            }
        });
    }

    public function test_a_status_made_by_admin_that_locks_transactions_gives_the_status_locked_reason(): void
    {
        $locking = MasterStatus::factory()->create(['mengunci_transaksi' => true, 'is_system' => false]);
        $asset = $this->asset(['master_status_id' => $locking->id]);

        $this->assertFalse($locking->isOwnedByProcess());
        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->where('can.move', true)
            ->where('move_blocked_reason', AssetTransferException::messageFor(AssetTransferException::REASON_STATUS_LOCKED))
            ->where('transfer_options', null));
    }

    public function test_an_asset_on_loan_gives_the_on_loan_reason(): void
    {
        $asset = $this->asset(['is_on_loan' => true]);

        $this->actingAsRole('inventaris')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->where('move_blocked_reason', __('validation.custom.asset_transfer.on_loan'))
            ->where('transfer_options', null));
    }

    public function test_a_role_without_asset_move_gets_no_reason_and_no_options_even_when_blocked(): void
    {
        $asset = $this->asset(['is_on_loan' => true]);

        $this->actingAsRole('auditor')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->where('can.move', false)
            ->where('move_blocked_reason', null)
            ->where('transfer_options', null));
    }

    public function test_room_options_exclude_what_the_mover_would_reject(): void
    {
        $asset = $this->asset();
        // Satu Lokasi Utama bersama: faker unik untuk kode '#0' hanya punya 10 nilai.
        $shared = Location::factory()->create(['tenant_id' => $this->tenant->id]);
        $good = $this->room($shared, overrides: ['name' => 'Ruang Baik']);
        $inactive = $this->room($shared);
        $inactive->forceFill(['is_active' => false])->save();
        $discarded = $this->room($shared);
        $discarded->delete();
        $placeholderMain = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => Location::CODE_UNKNOWN]);
        $placeholder = $this->room($placeholderMain);
        $foreign = $this->room(tenant: $this->other);
        $codedNinetyNine = $this->room($shared, overrides: ['code' => '99']);
        $mainIds = Location::query()->where('level', Location::LEVEL_UTAMA)->pluck('id');

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(function (Assert $page) use ($asset, $good, $inactive, $discarded, $placeholder, $foreign, $codedNinetyNine, $mainIds): void {
            $page->where('transfer_options.rooms', function ($rooms) use ($asset, $good, $inactive, $discarded, $placeholder, $foreign, $codedNinetyNine, $mainIds): bool {
                $rooms = collect($rooms);
                $ids = $rooms->pluck('id');

                $this->assertTrue($ids->contains($good->id));
                $this->assertTrue($ids->contains($codedNinetyNine->id), 'Ruangan berkode 99 di bawah Lokasi Utama lain bukan placeholder (G-103).');
                foreach ([$asset->location_id, $inactive->id, $discarded->id, $placeholder->id, $foreign->id] as $excluded) {
                    $this->assertFalse($ids->contains($excluded));
                }
                $this->assertSame(
                    ['id' => $good->id, 'label' => "{$good->room_number} · Ruang Baik", 'main_location' => $good->parent->name],
                    $rooms->firstWhere('id', $good->id),
                );
                $this->assertCount(0, $ids->intersect($mainIds), 'Lokasi Utama bukan tujuan.');

                return true;
            });
        });
    }

    public function test_reasons_are_only_active_not_discarded_and_of_this_tenant(): void
    {
        $asset = $this->asset();
        $active = TransferReason::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Renovasi']);
        TransferReason::factory()->create(['tenant_id' => $this->tenant->id, 'is_active' => false]);
        TransferReason::factory()->create(['tenant_id' => $this->tenant->id])->delete();
        TransferReason::factory()->create(['tenant_id' => $this->other->id]);

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->where('transfer_options.reasons', [['id' => $active->id, 'name' => 'Renovasi']]));
    }

    public function test_every_offered_room_is_accepted_by_the_mover_and_a_deactivated_one_is_rejected(): void
    {
        $asset = $this->asset();
        $inactiveMain = Location::factory()->create(['tenant_id' => $this->tenant->id, 'is_active' => false]);
        $underInactiveMain = $this->room($inactiveMain);
        $this->room();
        $reason = TransferReason::factory()->create(['tenant_id' => $this->tenant->id]);

        $rooms = [];
        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(function (Assert $page) use (&$rooms): void {
            $page->where('transfer_options.rooms', function ($offered) use (&$rooms): bool {
                $rooms = collect($offered)->pluck('id')->all();

                return true;
            });
        });
        $this->assertContains($underInactiveMain->id, $rooms, 'Lokasi Utama nonaktif tidak menyaring Ruangan: penulis juga tidak menolaknya.');

        $mover = app(AssetMover::class);
        $user = User::factory()->create();

        foreach ($rooms as $roomId) {
            $current = Asset::query()->findOrFail($asset->id);
            $mover->move($current, $roomId, $reason->id, $current->location_id, $user);
            $this->assertSame($roomId, Asset::query()->findOrFail($asset->id)->location_id);
        }

        $gone = Location::query()->whereKey($rooms[0])->firstOrFail();
        $gone->forceFill(['is_active' => false])->save();
        $current = Asset::query()->findOrFail($asset->id);

        $this->expectException(AssetTransferException::class);
        $mover->move($current, $gone->id, $reason->id, $current->location_id, $user);
    }

    public function test_transfers_are_sent_in_full_newest_first_with_trashed_names_to_the_holder_of_movement_view(): void
    {
        $asset = $this->asset();
        $from = $asset->location;
        $mid = $this->room(overrides: ['name' => 'Ruang Tengah']);
        $last = $this->room(overrides: ['name' => 'Ruang Akhir']);
        $reason = TransferReason::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Alasan Lama']);
        $actor = User::factory()->create(['name' => 'Petugas Satu']);

        Carbon::setTestNow('2026-10-09 10:00:00');
        $first = AssetTransfer::factory()->create(['asset_id' => $asset->id, 'from_location_id' => $from->id, 'to_location_id' => $mid->id, 'master_transfer_reason_id' => $reason->id, 'created_by' => $actor->id]);
        Carbon::setTestNow('2026-10-09 11:00:00');
        $second = AssetTransfer::factory()->create(['asset_id' => $asset->id, 'from_location_id' => $mid->id, 'to_location_id' => $last->id, 'master_transfer_reason_id' => $reason->id, 'created_by' => $actor->id]);
        $mid->delete();
        $reason->delete();
        Carbon::setTestNow('2026-10-09 12:00:00');
        AssetTransfer::factory()->count(60)->create(['asset_id' => $asset->id, 'from_location_id' => $last->id, 'to_location_id' => $last->id]);

        $this->actingAsRole('romo')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->has('transfers', 62)
            ->where('transfers', function ($rows) use ($first, $second, $mid, $last, $from): bool {
                $rows = collect($rows);

                $this->assertSame([
                    'id' => $second->id,
                    'created_at' => '2026-10-09T11:00:00+00:00',
                    'kind' => 'permanen',
                    'from_room' => "{$mid->room_number} · Ruang Tengah",
                    'to_room' => "{$last->room_number} · Ruang Akhir",
                    'reason' => 'Alasan Lama',
                    'actor' => 'Petugas Satu',
                    'during_audit_period' => false,
                    'is_cancellation' => false,
                    'cancels' => null,
                    'cancelled_at' => null,
                ], $rows->firstWhere('id', $second->id));
                $this->assertSame("{$from->room_number} · {$from->name}", $rows->firstWhere('id', $first->id)['from_room']);
                $this->assertGreaterThan(
                    $rows->search(fn (array $row): bool => $row['id'] === $second->id),
                    $rows->search(fn (array $row): bool => $row['id'] === $first->id),
                    'Terbaru di atas.',
                );

                return true;
            }));
    }

    public function test_a_custom_role_with_asset_view_but_without_movement_view_gets_no_transfers(): void
    {
        $asset = $this->asset();
        AssetTransfer::factory()->create(['asset_id' => $asset->id]);

        $this->actingAsCustomRole(['asset.view'])->get(route('assets.show', $asset))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('transfers', [])
            ->where('can.move', false)
            ->where('tabs', fn ($tabs): bool => ! collect($tabs)->contains('movement_history')));
    }

    public function test_transfers_of_another_tenant_never_appear(): void
    {
        $asset = $this->asset();
        $own = AssetTransfer::factory()->create(['asset_id' => $asset->id]);
        // Baris asing: menunjuk aset INI tetapi bertenant lain; hanya TenantScope yang membuangnya.
        $foreign = AssetTransfer::factory()->create(['asset_id' => $asset->id, 'tenant_id' => $this->other->id]);

        $this->assertSame(2, DB::table('asset_transfers')->where('asset_id', $asset->id)->count());
        $this->assertSame($this->other->id, DB::table('asset_transfers')->where('id', $foreign->id)->value('tenant_id'));

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->where('transfers', fn ($rows): bool => collect($rows)->pluck('id')->all() === [$own->id]));
    }

    public function test_the_tab_marks_cancelled_and_cancelling_rows_but_never_carries_a_correction_action(): void
    {
        $asset = $this->asset();
        $to = $this->room();
        $reason = TransferReason::factory()->create(['tenant_id' => $this->tenant->id]);
        $mover = app(AssetMover::class);
        $user = User::factory()->create();
        $transfer = $mover->move($asset, $to->id, $reason->id, $asset->location_id, $user);
        Carbon::setTestNow(Carbon::now()->addMinute());
        $cancellation = $mover->cancelTransfer($transfer, $reason->id, $user);

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->where('transfers', function ($rows) use ($transfer, $cancellation): bool {
                $rows = collect($rows);
                $origin = $rows->firstWhere('id', $transfer->id);
                $row = $rows->firstWhere('id', $cancellation->id);

                $this->assertSame($cancellation->created_at->toIso8601String(), $origin['cancelled_at']);
                $this->assertNull($origin['cancels']);
                $this->assertTrue($row['is_cancellation']);
                $this->assertSame(['id' => $transfer->id, 'occurred_at' => $transfer->created_at->toIso8601String()], $row['cancels']);
                $this->assertNull($row['cancelled_at']);

                foreach ($rows as $each) {
                    $this->assertArrayNotHasKey('correction', $each, 'Tombol Koreksi hanya di SCR-F01.');
                }

                return true;
            }));
    }
}
