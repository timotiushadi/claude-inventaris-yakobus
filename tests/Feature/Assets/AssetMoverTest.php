<?php

namespace Tests\Feature\Assets;

use App\Contracts\Assets\AssetTransactionConditions;
use App\Enums\AssetTransferKind;
use App\Exceptions\AssetStatusException;
use App\Exceptions\AssetTransferException;
use App\Models\Asset;
use App\Models\AssetChildItem;
use App\Models\AssetTransfer;
use App\Models\Location;
use App\Models\MasterStatus;
use App\Models\Tenant;
use App\Models\TransferReason;
use App\Models\User;
use App\Support\Assets\AssetMover;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Checkpoint 5.1a -- penulis tunggal `AssetMover` (G-70, G-72, G-73, G-74,
 * G-75, G-76; BR-130, BR-137..BR-143): lokasi dan baris riwayat berubah
 * bersama dalam satu transaksi, larangan tidak meninggalkan baris apa pun, dan
 * kolom lain aset tidak tersentuh. Kunci baris sungguhan diuji di grup `mysql`
 * (AssetTransferConcurrencyTest); test ini membuktikan logikanya.
 */
class AssetMoverTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterStatusSeeder::class);
        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        $this->user = User::factory()->create();
        app(TenantContext::class)->set($this->tenant);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function statusOf(string $code): MasterStatus
    {
        return MasterStatus::query()->where('code', $code)->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function asset(array $overrides = [], string $statusCode = 'BAIK'): Asset
    {
        return Asset::factory()->create([
            'tenant_id' => $this->tenant->id,
            'master_status_id' => $this->statusOf($statusCode)->id,
            ...$overrides,
        ]);
    }

    private function room(?Tenant $tenant = null): Location
    {
        $tenant ??= $this->tenant;

        return Location::factory()->room(Location::factory()->create(['tenant_id' => $tenant->id]))->create();
    }

    private function reason(?Tenant $tenant = null): TransferReason
    {
        return TransferReason::factory()->create(['tenant_id' => ($tenant ?? $this->tenant)->id]);
    }

    private function mover(): AssetMover
    {
        return app(AssetMover::class);
    }

    private function move(Asset $asset, ?string $toId = null, ?string $reasonId = null, ?string $expectedId = null, bool $confirmed = false): AssetTransfer
    {
        return $this->mover()->move(
            $asset,
            $toId ?? $this->room()->id,
            $reasonId ?? $this->reason()->id,
            $expectedId ?? $asset->location_id,
            $this->user,
            $confirmed,
        );
    }

    /**
     * Pemindahan harus ditolak dengan alasan tertentu tanpa meninggalkan baris
     * riwayat dan tanpa mengubah lokasi.
     *
     * @param  callable(): mixed  $attempt
     */
    private function assertRejected(Asset $asset, string $reason, callable $attempt): void
    {
        $locationBefore = Asset::query()->findOrFail($asset->id)->location_id;

        try {
            $attempt();
            $this->fail("Pemindahan seharusnya ditolak dengan alasan [{$reason}].");
        } catch (AssetTransferException $exception) {
            $this->assertSame($reason, $exception->reason);
            $this->assertSame($asset->id, $exception->assetId);
        }

        $this->assertSame(0, AssetTransfer::query()->where('asset_id', $asset->id)->count(), 'Penolakan tidak boleh meninggalkan baris riwayat.');
        $this->assertSame($locationBefore, Asset::query()->findOrFail($asset->id)->location_id);
    }

    public function test_moving_changes_the_location_and_writes_exactly_one_correct_history_row(): void
    {
        $asset = $this->asset();
        $from = $asset->location_id;
        $to = $this->room();
        $reason = $this->reason();

        $transfer = $this->mover()->move($asset, $to->id, $reason->id, $from, $this->user);

        $this->assertSame($to->id, $asset->location_id, 'Instans pemanggil ikut segar.');
        $this->assertSame($to->id, Asset::query()->findOrFail($asset->id)->location_id);
        $this->assertSame($this->user->id, Asset::query()->findOrFail($asset->id)->updated_by);
        $this->assertSame(1, AssetTransfer::query()->count());

        $row = AssetTransfer::query()->findOrFail($transfer->id);
        $this->assertSame($asset->id, $row->asset_id);
        $this->assertSame($this->tenant->id, $row->tenant_id);
        $this->assertSame($from, $row->from_location_id);
        $this->assertSame($to->id, $row->to_location_id);
        $this->assertSame($reason->id, $row->master_transfer_reason_id);
        $this->assertSame(AssetTransferKind::Permanen, $row->kind);
        $this->assertNull($row->transfer_batch_id);
        $this->assertFalse($row->during_audit_period);
        $this->assertNull($row->stock_opname_period_id);
        $this->assertFalse($row->is_cancellation);
        $this->assertNull($row->cancels_transfer_id);
        $this->assertSame($this->user->id, $row->created_by);
    }

    public function test_other_asset_columns_do_not_change(): void
    {
        $asset = $this->asset(['location_needs_verification' => true]);
        $columns = [
            'asset_number', 'division_id', 'master_status_id', 'is_on_loan', 'location_needs_verification',
            'book_value_accounting', 'book_value_tax', 'master_item_id', 'master_category_id',
        ];
        $before = Asset::query()->findOrFail($asset->id)->only($columns);

        $this->move($asset);

        $after = Asset::query()->findOrFail($asset->id);
        $this->assertSame($before, $after->only($columns));
        $this->assertTrue($after->location_needs_verification, 'Penanda verifikasi lokasi tidak dilepas (G-74).');
        $this->assertSame(0, DB::table('asset_status_histories')->count());
    }

    public function test_type_b_components_are_untouched(): void
    {
        $asset = $this->asset();
        $component = AssetChildItem::factory()->typeB()->create(['asset_id' => $asset->id]);
        $before = AssetChildItem::query()->findOrFail($component->id);

        Carbon::setTestNow(Carbon::now()->addHour());
        $this->move($asset);

        $after = AssetChildItem::query()->findOrFail($component->id);
        $this->assertEquals($before->updated_at, $after->updated_at);
        $this->assertSame($before->master_status_id, $after->master_status_id);
        $this->assertSame(1, AssetChildItem::query()->where('asset_id', $asset->id)->count());
    }

    public function test_a_stale_expected_location_is_rejected(): void
    {
        $asset = $this->asset();
        $someoneElsesRoom = $this->room();

        $this->assertRejected($asset, AssetTransferException::REASON_STALE_LOCATION, fn () => $this->move($asset, expectedId: $someoneElsesRoom->id));
    }

    public function test_stale_data_is_checked_before_the_locked_status(): void
    {
        $asset = $this->asset(statusCode: 'DALAM_PROSES_PENGHAPUSAN');
        $other = $this->room();

        $this->assertRejected($asset, AssetTransferException::REASON_STALE_LOCATION, fn () => $this->move($asset, expectedId: $other->id));
    }

    public function test_the_locked_row_decides_not_the_instance_of_the_caller(): void
    {
        $asset = $this->asset();
        $stale = Asset::query()->findOrFail($asset->id);

        $this->move($asset, $this->room()->id);

        // Instans `$stale` masih memegang lokasi lama; yang diadu adalah baris terkunci.
        $this->assertSame(1, AssetTransfer::query()->count());

        try {
            $this->mover()->move($stale, $this->room()->id, $this->reason()->id, $stale->location_id, $this->user);
            $this->fail('Pemindahan dengan lokasi basi seharusnya ditolak.');
        } catch (AssetTransferException $exception) {
            $this->assertSame(AssetTransferException::REASON_STALE_LOCATION, $exception->reason);
        }

        $this->assertSame(1, AssetTransfer::query()->count());
    }

    public function test_an_admin_made_status_that_locks_transactions_blocks_the_move(): void
    {
        $locking = MasterStatus::factory()->create(['mengunci_transaksi' => true, 'is_system' => false]);
        $asset = $this->asset(['master_status_id' => $locking->id]);

        $this->assertFalse($locking->isOwnedByProcess(), 'Bukan milik proses, tetapi tetap melarang (G-72 butir 1).');
        $this->assertRejected($asset, AssetTransferException::REASON_STATUS_LOCKED, fn () => $this->move($asset));
    }

    public function test_a_built_in_locking_status_blocks_the_move(): void
    {
        $asset = $this->asset(statusCode: 'DALAM_PROSES_PENGHAPUSAN');

        $this->assertRejected($asset, AssetTransferException::REASON_STATUS_LOCKED, fn () => $this->move($asset));
    }

    public function test_statuses_that_do_not_lock_transactions_may_move(): void
    {
        $custom = MasterStatus::factory()->create(['mengunci_transaksi' => false, 'is_system' => false]);

        foreach ([$this->statusOf('RUSAK_RINGAN')->id, $custom->id] as $statusId) {
            $asset = $this->asset(['master_status_id' => $statusId]);
            $to = $this->room();

            $this->move($asset, $to->id);

            $this->assertSame($to->id, Asset::query()->findOrFail($asset->id)->location_id);
        }
    }

    public function test_an_asset_on_loan_is_rejected(): void
    {
        $asset = $this->asset(['is_on_loan' => true]);

        $this->assertRejected($asset, AssetTransferException::REASON_ON_LOAN, fn () => $this->move($asset));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function unavailableDestinations(): array
    {
        return [
            'ruangan nonaktif' => ['inactive_room'],
            'ruangan dibuang' => ['discarded_room'],
            'lokasi utama' => ['main_location'],
            'ruangan tenant lain' => ['other_tenant_room'],
            'id acak' => ['random_id'],
        ];
    }

    #[DataProvider('unavailableDestinations')]
    public function test_destinations_that_are_not_active_rooms_of_the_tenant_are_rejected(string $case): void
    {
        $asset = $this->asset();

        $toId = match ($case) {
            'inactive_room' => tap($this->room(), fn (Location $room) => $room->update(['is_active' => false]))->id,
            'discarded_room' => tap($this->room(), fn (Location $room) => $room->discard())->id,
            'main_location' => Location::factory()->create(['tenant_id' => $this->tenant->id])->id,
            'other_tenant_room' => $this->room(Tenant::factory()->create(['code' => 'JP']))->id,
            'random_id' => (string) Str::uuid(),
        };

        $this->assertRejected($asset, AssetTransferException::REASON_DESTINATION_UNAVAILABLE, fn () => $this->move($asset, $toId));
    }

    public function test_the_unknown_placeholder_room_is_not_a_destination_but_a_plain_room_coded_99_is(): void
    {
        $asset = $this->asset();
        $placeholderMain = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => Location::CODE_UNKNOWN, 'name' => 'Tidak Diketahui']);
        $placeholderRoom = Location::factory()->room($placeholderMain)->create();

        // Definisi pemilik: Ruangan yang induknya Lokasi Utama kode 99; Lokasi Utama itu sendiri bukan Ruangan.
        $this->assertTrue($placeholderRoom->isUnknownPlaceholderRoom());
        $this->assertFalse($placeholderMain->isUnknownPlaceholderRoom());

        $this->assertRejected($asset, AssetTransferException::REASON_DESTINATION_PLACEHOLDER, fn () => $this->move($asset, $placeholderRoom->id));

        $ordinaryMain = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '30']);
        $ordinaryRoom99 = Location::factory()->room($ordinaryMain)->create(['code' => '99']);
        $this->assertFalse($ordinaryRoom99->isUnknownPlaceholderRoom());

        $this->move($asset, $ordinaryRoom99->id);

        $this->assertSame($ordinaryRoom99->id, Asset::query()->findOrFail($asset->id)->location_id);
    }

    public function test_moving_to_the_current_location_is_rejected(): void
    {
        $asset = $this->asset();

        $this->assertRejected($asset, AssetTransferException::REASON_SAME_LOCATION, fn () => $this->move($asset, $asset->location_id));
    }

    public function test_moving_out_of_the_placeholder_room_is_allowed_and_keeps_the_verification_mark(): void
    {
        $placeholderMain = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => Location::CODE_UNKNOWN, 'name' => 'Tidak Diketahui']);
        $placeholderRoom = Location::factory()->room($placeholderMain)->create();
        $asset = $this->asset(['location_id' => $placeholderRoom->id, 'location_needs_verification' => true]);
        $to = $this->room();

        $this->move($asset, $to->id);

        $fresh = Asset::query()->findOrFail($asset->id);
        $this->assertSame($to->id, $fresh->location_id);
        $this->assertTrue($fresh->location_needs_verification);
    }

    public function test_reasons_that_are_inactive_discarded_or_of_another_tenant_are_rejected(): void
    {
        $asset = $this->asset();
        $inactive = $this->reason();
        $inactive->update(['is_active' => false]);
        $discarded = $this->reason();
        $discarded->discard();
        $foreign = $this->reason(Tenant::factory()->create(['code' => 'JP']));

        foreach ([$inactive->id, $discarded->id, $foreign->id, (string) Str::uuid()] as $reasonId) {
            $this->assertRejected($asset, AssetTransferException::REASON_REASON_UNAVAILABLE, fn () => $this->move($asset, reasonId: $reasonId));
        }
    }

    public function test_an_asset_in_an_active_purchase_order_is_rejected(): void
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
        $asset = $this->asset();

        $this->assertRejected($asset, AssetTransferException::REASON_IN_ACTIVE_PURCHASE_ORDER, fn () => $this->move($asset));
    }

    public function test_blocking_reason_is_null_for_a_normal_asset_and_matches_every_rejection_of_move(): void
    {
        $this->assertNull($this->mover()->blockingReason($this->asset()));

        $locking = MasterStatus::factory()->create(['mengunci_transaksi' => true, 'is_system' => false]);
        $cases = [
            AssetTransferException::REASON_STATUS_LOCKED => $this->asset(['master_status_id' => $locking->id]),
            AssetTransferException::REASON_ON_LOAN => $this->asset(['is_on_loan' => true]),
        ];

        foreach ($cases as $reason => $asset) {
            $this->assertSame($reason, $this->mover()->blockingReason($asset));
            $this->assertRejected($asset, $reason, fn () => $this->move($asset));
        }
    }

    public function test_blocking_reason_reports_the_purchase_order_reason_like_move(): void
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
        $asset = $this->asset();

        $this->assertSame(AssetTransferException::REASON_IN_ACTIVE_PURCHASE_ORDER, $this->mover()->blockingReason($asset));
        $this->assertRejected($asset, AssetTransferException::REASON_IN_ACTIVE_PURCHASE_ORDER, fn () => $this->move($asset));
    }

    public function test_a_locking_status_wins_over_being_on_loan(): void
    {
        $asset = $this->asset(['is_on_loan' => true], 'DALAM_PROSES_PENGHAPUSAN');

        $this->assertSame(AssetTransferException::REASON_STATUS_LOCKED, $this->mover()->blockingReason($asset));
        $this->assertRejected($asset, AssetTransferException::REASON_STATUS_LOCKED, fn () => $this->move($asset));
    }

    public function test_the_screen_text_of_a_reason_is_the_same_as_the_validation_message(): void
    {
        $this->assertSame(
            __('validation.custom.asset_transfer.on_loan'),
            AssetTransferException::messageFor(AssetTransferException::REASON_ON_LOAN),
        );
    }

    public function test_a_running_audit_period_needs_confirmation_and_marks_the_history_row(): void
    {
        $periodId = (string) Str::uuid();
        $this->app->bind(AssetTransactionConditions::class, fn () => new class($periodId) implements AssetTransactionConditions
        {
            public function __construct(private string $periodId) {}

            public function isInActivePurchaseOrder(Asset $asset): bool
            {
                return false;
            }

            public function runningAuditPeriodId(string $tenantId): ?string
            {
                return $this->periodId;
            }
        });
        $asset = $this->asset();

        $this->assertRejected($asset, AssetTransferException::REASON_AUDIT_CONFIRMATION_REQUIRED, fn () => $this->move($asset));

        $transfer = $this->move($asset, confirmed: true);

        $row = AssetTransfer::query()->findOrFail($transfer->id);
        $this->assertTrue($row->during_audit_period);
        $this->assertSame($periodId, $row->stock_opname_period_id);
    }

    public function test_three_moves_in_a_row_form_a_consistent_chain(): void
    {
        $asset = $this->asset();
        $start = $asset->location_id;
        $rooms = [$this->room(), $this->room(), $this->room()];

        foreach ($rooms as $index => $room) {
            Carbon::setTestNow(Carbon::parse('2026-10-09 08:00:00')->addMinutes($index));
            $this->move($asset, $room->id);
        }

        $rows = AssetTransfer::query()->where('asset_id', $asset->id)->orderBy('created_at')->get();
        $this->assertCount(3, $rows);
        $this->assertSame($start, $rows[0]->from_location_id);
        $this->assertSame($rows[0]->to_location_id, $rows[1]->from_location_id);
        $this->assertSame($rows[1]->to_location_id, $rows[2]->from_location_id);
        $this->assertSame($rooms[2]->id, Asset::query()->findOrFail($asset->id)->location_id);
        $this->assertSame($rows[2]->to_location_id, Asset::query()->findOrFail($asset->id)->location_id);
    }

    public function test_an_uppercase_expected_uuid_is_not_a_false_stale_location(): void
    {
        $asset = $this->asset();
        $to = $this->room();
        $from = $asset->location_id;

        $transfer = $this->move($asset, $to->id, expectedId: strtoupper($from));

        $this->assertSame($to->id, Asset::query()->findOrFail($asset->id)->location_id);
        $this->assertSame($from, $transfer->from_location_id);
    }

    public function test_a_failure_after_the_history_row_is_written_rolls_everything_back(): void
    {
        $asset = $this->asset();
        $locationBefore = $asset->location_id;
        $armed = true;

        // Terjadi SETELAH baris asset_transfers ditulis, masih di dalam transaksi.
        Asset::updating(function () use (&$armed): void {
            if ($armed) {
                throw new \RuntimeException('galat uji setelah riwayat ditulis');
            }
        });

        try {
            $this->move($asset);
            $this->fail('Galat uji seharusnya dilempar.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('galat uji setelah riwayat ditulis', $exception->getMessage());
        } finally {
            $armed = false;
        }

        $this->assertSame(0, AssetTransfer::query()->count(), 'Baris riwayat harus ikut dibatalkan.');
        $this->assertSame($locationBefore, Asset::query()->findOrFail($asset->id)->location_id);
    }

    public function test_changing_the_location_outside_the_mover_is_still_rejected(): void
    {
        $asset = $this->asset();
        $room = $this->room();

        $this->expectException(AssetStatusException::class);
        $asset->update(['location_id' => $room->id]);
    }
}
