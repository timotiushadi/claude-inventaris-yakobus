<?php

namespace Tests\Feature\Movements;

use App\Contracts\Assets\AssetTransactionConditions;
use App\Enums\AssetTransferKind;
use App\Exceptions\AssetTransferException;
use App\Models\Asset;
use App\Models\AssetTransfer;
use App\Models\Location;
use App\Models\MasterStatus;
use App\Models\Tenant;
use App\Models\TransferReason;
use App\Models\User;
use App\Support\Assets\AssetMover;
use App\Support\Assets\BulkTransferResult;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Tests\Concerns\CapturesLogRecords;
use Tests\TestCase;

/**
 * Checkpoint 5.3 (tahap A) -- {@see AssetMover::moveMany()}: satu transaksi untuk batch,
 * savepoint per aset, urutan kunci menurut id, dan aset tak terlihat ditolak per aset
 * tanpa bocor. Kunci baris sungguhan diuji di grup `mysql` (BulkTransferConcurrencyTest).
 */
class BulkTransferTest extends TestCase
{
    use CapturesLogRecords, RefreshDatabase;

    private Tenant $tenant;

    private User $user;

    private Location $room;

    private TransferReason $reason;

    /** @var array<string, mixed>|null */
    private ?array $shared = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterStatusSeeder::class);
        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        $this->user = User::factory()->create();
        app(TenantContext::class)->set($this->tenant);
        $this->room = $this->makeRoom();
        $this->reason = TransferReason::factory()->create(['tenant_id' => $this->tenant->id]);
    }

    private function makeRoom(?Tenant $tenant = null): Location
    {
        $tenant ??= $this->tenant;

        return Location::factory()->room(Location::factory()->create(['tenant_id' => $tenant->id]))->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function asset(array $overrides = [], string $statusCode = 'BAIK'): Asset
    {
        // Kategori, Jenis Barang, Divisi, dan Ruangan asal dipakai bersama: kode Lokasi Utama
        // dari faker unik hanya punya 10 nilai, jadi 100 aset tidak boleh membuat 100 lokasi.
        $this->shared ??= (function (): array {
            $template = Asset::factory()->create(['tenant_id' => $this->tenant->id, 'master_status_id' => MasterStatus::query()->where('code', 'BAIK')->firstOrFail()->id]);

            return $template->only(['master_category_id', 'master_item_id', 'division_id', 'location_id']);
        })();

        return Asset::factory()->create([
            'tenant_id' => $this->tenant->id,
            ...$this->shared,
            'master_status_id' => MasterStatus::query()->where('code', $statusCode)->firstOrFail()->id,
            ...$overrides,
        ]);
    }

    /**
     * Aset terurut menurut id (urutan proses moveMany), supaya peran per indeks pasti.
     *
     * @return list<Asset>
     */
    private function assets(int $count): array
    {
        $assets = array_map(fn (): Asset => $this->asset(), range(1, $count));
        usort($assets, fn (Asset $x, Asset $y): int => strcmp($x->id, $y->id));

        return $assets;
    }

    /**
     * @return array{asset_id: string, to_location_id: string, master_transfer_reason_id: string, expected_location_id: string}
     */
    private function item(Asset $asset, ?Location $to = null): array
    {
        return [
            'asset_id' => $asset->id,
            'to_location_id' => ($to ?? $this->room)->id,
            'master_transfer_reason_id' => $this->reason->id,
            'expected_location_id' => $asset->location_id,
        ];
    }

    /**
     * @param  list<Asset>  $assets
     * @return list<array{asset_id: string, to_location_id: string, master_transfer_reason_id: string, expected_location_id: string}>
     */
    private function items(array $assets): array
    {
        return array_map(fn (Asset $asset): array => $this->item($asset), $assets);
    }

    /**
     * @param  list<array{asset_id: string, to_location_id: string, master_transfer_reason_id: string, expected_location_id: string}>  $items
     */
    private function moveMany(array $items, bool $confirmed = false): BulkTransferResult
    {
        return app(AssetMover::class)->moveMany($items, $this->user, $confirmed);
    }

    private function locationOf(Asset $asset): string
    {
        return Asset::query()->findOrFail($asset->id)->location_id;
    }

    private function bindConditions(?string $periodId = null, ?string $throwOnAssetId = null): void
    {
        $this->app->bind(AssetTransactionConditions::class, fn () => new class($periodId, $throwOnAssetId) implements AssetTransactionConditions
        {
            public function __construct(private ?string $periodId, private ?string $throwOnAssetId) {}

            public function isInActivePurchaseOrder(Asset $asset): bool
            {
                if ($asset->id === $this->throwOnAssetId) {
                    throw new RuntimeException('galat tak terduga');
                }

                return false;
            }

            public function runningAuditPeriodId(string $tenantId): ?string
            {
                return $this->periodId;
            }
        });
    }

    public function test_a_mixed_batch_moves_the_eligible_assets_and_rejects_the_rest_with_their_own_reason(): void
    {
        $a = $this->assets(6);
        $lockedStatus = MasterStatus::query()->where('code', 'DALAM_PROSES_PENGHAPUSAN')->firstOrFail();
        Asset::unlocking(['master_status_id'], fn () => $a[1]->forceFill(['master_status_id' => $lockedStatus->id])->save());
        Asset::unlocking(['is_on_loan'], fn () => $a[3]->forceFill(['is_on_loan' => true])->save());
        $inactive = $this->makeRoom();
        $inactive->forceFill(['is_active' => false])->save();

        $items = $this->items($a);
        $items[4]['to_location_id'] = $inactive->id;
        shuffle($items);

        $result = $this->moveMany($items);

        $this->assertSame([
            $a[1]->id => AssetTransferException::REASON_STATUS_LOCKED,
            $a[3]->id => AssetTransferException::REASON_ON_LOAN,
            $a[4]->id => AssetTransferException::REASON_DESTINATION_UNAVAILABLE,
        ], $result->rejected);
        $this->assertSame([$a[0]->id, $a[2]->id, $a[5]->id], array_map(fn (AssetTransfer $t): string => $t->asset_id, $result->moved));

        foreach ([1, 3, 4] as $i) {
            $this->assertNotSame($this->room->id, $this->locationOf($a[$i]));
            $this->assertSame(0, AssetTransfer::query()->where('asset_id', $a[$i]->id)->count());
        }

        foreach ([0, 2, 5] as $i) {
            $this->assertSame($this->room->id, $this->locationOf($a[$i]));
        }

        $rows = AssetTransfer::query()->get();
        $this->assertCount(3, $rows);
        $this->assertNotNull($result->batchId);
        $this->assertSame([$result->batchId], $rows->pluck('transfer_batch_id')->unique()->values()->all());
        $this->assertSame([AssetTransferKind::Massal], $rows->pluck('kind')->unique()->values()->all());
    }

    public function test_a_rejection_in_the_middle_does_not_undo_the_assets_before_and_after_it(): void
    {
        $a = $this->assets(3);
        Asset::unlocking(['is_on_loan'], fn () => $a[1]->forceFill(['is_on_loan' => true])->save());

        $result = $this->moveMany($this->items($a));

        $this->assertSame([$a[1]->id => AssetTransferException::REASON_ON_LOAN], $result->rejected);
        $this->assertSame($this->room->id, $this->locationOf($a[0]));
        $this->assertSame($this->room->id, $this->locationOf($a[2]));
        $this->assertSame(2, AssetTransfer::query()->count());
    }

    public function test_an_unexpected_failure_rolls_back_the_whole_batch(): void
    {
        $a = $this->assets(5);
        $before = array_map(fn (Asset $asset): string => $asset->location_id, $a);
        $this->bindConditions(throwOnAssetId: $a[2]->id);

        try {
            $this->moveMany($this->items($a));
            $this->fail('Galat tak terduga seharusnya membatalkan seluruh batch.');
        } catch (RuntimeException $e) {
            $this->assertSame('galat tak terduga', $e->getMessage());
        }

        $this->assertSame(0, AssetTransfer::query()->count());
        $this->assertSame($before, array_map(fn (Asset $asset): string => $this->locationOf($asset), $a));
    }

    public function test_a_hundred_assets_can_be_moved_in_one_batch(): void
    {
        $result = $this->moveMany($this->items($this->assets(100)));

        $this->assertCount(100, $result->moved);
        $this->assertSame([], $result->rejected);
        $this->assertSame(100, AssetTransfer::query()->where('transfer_batch_id', $result->batchId)->count());
    }

    public function test_more_than_a_hundred_items_is_a_code_path_error(): void
    {
        $items = $this->items($this->assets(101));

        $this->expectException(InvalidArgumentException::class);

        $this->moveMany($items);
    }

    public function test_duplicate_asset_ids_even_in_different_letter_case_are_a_code_path_error(): void
    {
        $asset = $this->asset();
        $upper = [...$this->item($asset), 'asset_id' => strtoupper($asset->id)];

        try {
            $this->moveMany([$this->item($asset), $upper]);
            $this->fail('Id ganda seharusnya ditolak.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, AssetTransfer::query()->count());
        }
    }

    public function test_an_uppercase_asset_id_is_normalised_and_moved(): void
    {
        $asset = $this->asset();

        $result = $this->moveMany([[...$this->item($asset), 'asset_id' => strtoupper($asset->id)]]);

        $this->assertCount(1, $result->moved);
        $this->assertSame($this->room->id, $this->locationOf($asset));
    }

    public function test_a_single_asset_batch_is_still_a_bulk_transfer(): void
    {
        $result = $this->moveMany([$this->item($this->asset())]);

        $row = AssetTransfer::query()->sole();
        $this->assertSame(AssetTransferKind::Massal, $row->kind);
        $this->assertSame($result->batchId, $row->transfer_batch_id);
    }

    public function test_other_tenant_and_random_ids_get_the_identical_rejection_without_touching_anything(): void
    {
        $other = Tenant::factory()->create(['code' => 'JP']);
        $foreign = Asset::factory()->create(['tenant_id' => $other->id, 'master_status_id' => MasterStatus::query()->where('code', 'BAIK')->firstOrFail()->id]);
        $foreignLocation = $foreign->location_id;
        $mine = $this->asset();
        $random = strtolower((string) Str::uuid7());

        $result = $this->moveMany([
            $this->item($mine),
            [...$this->item($mine), 'asset_id' => $foreign->id, 'expected_location_id' => $foreignLocation],
            [...$this->item($mine), 'asset_id' => $random],
        ]);

        $this->assertEqualsCanonicalizing([
            $foreign->id => AssetTransferException::REASON_ASSET_UNAVAILABLE,
            $random => AssetTransferException::REASON_ASSET_UNAVAILABLE,
        ], $result->rejected);
        $this->assertCount(2, $result->rejected);
        $this->assertSame(
            AssetTransferException::messageFor($result->rejected[$foreign->id]),
            AssetTransferException::messageFor($result->rejected[$random]),
        );
        $this->assertSame('Aset tidak ditemukan.', AssetTransferException::messageFor(AssetTransferException::REASON_ASSET_UNAVAILABLE));
        $this->assertCount(1, $result->moved);
        $this->assertSame($foreignLocation, Asset::withoutGlobalScopes()->findOrFail($foreign->id)->location_id);
        $this->assertSame(0, AssetTransfer::withoutGlobalScopes()->where('asset_id', $foreign->id)->count());
    }

    public function test_repeating_the_same_request_rejects_every_asset_as_stale_without_duplicate_rows(): void
    {
        $items = $this->items($this->assets(3));

        $first = $this->moveMany($items);
        $second = $this->moveMany($items);

        $this->assertCount(3, $first->moved);
        $this->assertSame([], $second->moved);
        $this->assertNull($second->batchId);
        $this->assertCount(3, $second->rejected);
        $this->assertSame([AssetTransferException::REASON_STALE_LOCATION], array_values(array_unique($second->rejected)));
        $this->assertSame(3, AssetTransfer::query()->count());
    }

    public function test_history_rows_are_written_in_ascending_asset_id_order_even_for_reversed_input(): void
    {
        $assets = array_reverse($this->assets(6));

        $result = $this->moveMany($this->items($assets));

        $expected = collect($assets)->pluck('id')->sort(SORT_STRING)->values()->all();
        $this->assertSame($expected, array_map(fn (AssetTransfer $t): string => $t->asset_id, $result->moved));
        $this->assertSame($expected, DB::table('asset_transfers')->orderBy('rowid')->pluck('asset_id')->all());
    }

    public function test_rejections_are_logged_at_info_and_never_as_errors(): void
    {
        $handler = $this->captureLogRecords();
        $a = $this->assets(2);
        Asset::unlocking(['is_on_loan'], fn () => $a[0]->forceFill(['is_on_loan' => true])->save());

        $this->moveMany([
            ...$this->items($a),
            [...$this->item($a[0]), 'asset_id' => strtolower((string) Str::uuid7())],
        ]);

        $records = $handler->getRecords();
        $this->assertCount(2, array_filter($records, fn ($record): bool => $record->level->getName() === 'INFO'));
        $this->assertSame([], array_filter($records, fn ($record): bool => $record->level->value >= 400));
    }

    public function test_a_running_audit_period_requires_confirmation_for_every_asset(): void
    {
        $this->bindConditions(periodId: (string) Str::uuid());
        $items = $this->items($this->assets(3));

        $unconfirmed = $this->moveMany($items);

        $this->assertSame([], $unconfirmed->moved);
        $this->assertCount(3, $unconfirmed->rejected);
        $this->assertSame([AssetTransferException::REASON_AUDIT_CONFIRMATION_REQUIRED], array_values(array_unique($unconfirmed->rejected)));
        $this->assertSame(0, AssetTransfer::query()->count());

        $confirmed = $this->moveMany($items, confirmed: true);

        $this->assertCount(3, $confirmed->moved);
        $this->assertSame(3, AssetTransfer::query()->where('during_audit_period', true)->count());
    }

    public function test_one_batch_reports_each_destination_and_reason_problem_per_asset_while_the_others_pass(): void
    {
        $other = Tenant::factory()->create(['code' => 'JP']);
        $a = $this->assets(8);

        $inactiveReason = TransferReason::factory()->create(['tenant_id' => $this->tenant->id, 'is_active' => false]);
        $foreignReason = TransferReason::factory()->create(['tenant_id' => $other->id]);
        $activeReason = TransferReason::factory()->create(['tenant_id' => $this->tenant->id]);
        $placeholderMain = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => Location::CODE_UNKNOWN, 'name' => 'Tidak Diketahui']);
        $placeholder = Location::factory()->room($placeholderMain)->create();
        $foreignRoom = $this->makeRoom($other);
        $currentRoom = Location::query()->findOrFail($a[3]->location_id);
        $staleRoom = $this->makeRoom();

        $items = $this->items($a);
        $items[0]['master_transfer_reason_id'] = $inactiveReason->id;
        $items[1]['master_transfer_reason_id'] = $foreignReason->id;
        $items[2]['to_location_id'] = $placeholder->id;
        $items[3]['to_location_id'] = $currentRoom->id;
        $items[4]['to_location_id'] = $foreignRoom->id;
        $items[5]['expected_location_id'] = $staleRoom->id;
        $items[6]['master_transfer_reason_id'] = $activeReason->id;

        $result = $this->moveMany($items);

        $this->assertSame([
            $a[0]->id => AssetTransferException::REASON_REASON_UNAVAILABLE,
            $a[1]->id => AssetTransferException::REASON_REASON_UNAVAILABLE,
            $a[2]->id => AssetTransferException::REASON_DESTINATION_PLACEHOLDER,
            $a[3]->id => AssetTransferException::REASON_SAME_LOCATION,
            $a[4]->id => AssetTransferException::REASON_DESTINATION_UNAVAILABLE,
            $a[5]->id => AssetTransferException::REASON_STALE_LOCATION,
        ], $result->rejected);
        $this->assertSame([$a[6]->id, $a[7]->id], array_map(fn (AssetTransfer $t): string => $t->asset_id, $result->moved));
        $this->assertSame($this->room->id, $this->locationOf($a[6]));
        $this->assertSame($this->room->id, $this->locationOf($a[7]));
        $this->assertSame(2, AssetTransfer::query()->count());

        foreach ([0, 1, 2, 3, 4, 5] as $i) {
            $this->assertSame($a[$i]->location_id, $this->locationOf($a[$i]), "Aset [{$i}] yang ditolak tidak boleh berpindah.");
        }
    }

    public function test_a_custom_locking_status_attached_before_the_batch_rejects_that_asset_as_status_locked(): void
    {
        $a = $this->assets(4);
        $newStatus = MasterStatus::factory()->create(['name' => 'Dikunci Admin', 'mengunci_transaksi' => true, 'is_system' => false]);
        Asset::unlocking(['master_status_id'], fn () => $a[3]->forceFill(['master_status_id' => $newStatus->id])->save());

        $result = $this->moveMany($this->items($a));

        $this->assertSame([$a[3]->id => AssetTransferException::REASON_STATUS_LOCKED], $result->rejected);
        $this->assertCount(3, $result->moved);
    }

    public function test_destination_and_reason_are_per_asset(): void
    {
        $a = $this->assets(2);
        $roomB = $this->makeRoom();
        $reasonB = TransferReason::factory()->create(['tenant_id' => $this->tenant->id]);

        $this->moveMany([
            $this->item($a[0]),
            [...$this->item($a[1], $roomB), 'master_transfer_reason_id' => $reasonB->id],
        ]);

        $this->assertSame($this->room->id, $this->locationOf($a[0]));
        $this->assertSame($roomB->id, $this->locationOf($a[1]));
        $this->assertSame($reasonB->id, AssetTransfer::query()->where('asset_id', $a[1]->id)->sole()->master_transfer_reason_id);
    }
}
