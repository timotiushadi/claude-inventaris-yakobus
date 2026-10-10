<?php

namespace Tests\Feature\Assets;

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
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Checkpoint 5.2 -- koreksi pemindahan lewat `AssetMover::cancelTransfer()` (BR-143,
 * G-84, G-70, G-72): baris pembatalan hanya-tambah, lokasi kembali ke Ruangan asal,
 * dan setiap larangan menolak tanpa meninggalkan baris atau mengubah lokasi. Kunci
 * baris sungguhan diuji di grup `mysql` (AssetTransferCancellationConcurrencyTest).
 */
class AssetTransferCancellationTest extends TestCase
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
        Carbon::setTestNow('2026-10-09 08:00:00');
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
    private function asset(array $overrides = []): Asset
    {
        return Asset::factory()->create([
            'tenant_id' => $this->tenant->id,
            'master_status_id' => $this->statusOf('BAIK')->id,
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

    /**
     * Pindahkan aset ke Ruangan baru (menit berikutnya) dan kembalikan baris riwayatnya.
     */
    private function move(Asset $asset, ?Location $to = null): AssetTransfer
    {
        Carbon::setTestNow(Carbon::now()->addMinute());

        return $this->mover()->move(
            $asset,
            ($to ?? $this->room())->id,
            $this->reason()->id,
            Asset::query()->findOrFail($asset->id)->location_id,
            $this->user,
        );
    }

    private function cancel(AssetTransfer $transfer, ?string $reasonId = null, bool $confirmed = false): AssetTransfer
    {
        Carbon::setTestNow(Carbon::now()->addMinute());

        return $this->mover()->cancelTransfer($transfer, $reasonId ?? $this->reason()->id, $this->user, $confirmed);
    }

    /**
     * Koreksi harus ditolak dengan alasan tertentu tanpa baris baru dan tanpa
     * mengubah lokasi aset.
     *
     * @param  callable(): mixed  $attempt
     */
    private function assertRejected(AssetTransfer $transfer, string $reason, callable $attempt): void
    {
        $asset = Asset::query()->findOrFail($transfer->asset_id);
        $locationBefore = $asset->location_id;
        $updatedBefore = $asset->updated_at;
        $rowsBefore = AssetTransfer::query()->where('asset_id', $asset->id)->count();

        try {
            $attempt();
            $this->fail("Koreksi seharusnya ditolak dengan alasan [{$reason}].");
        } catch (AssetTransferException $exception) {
            $this->assertSame($reason, $exception->reason);
            $this->assertSame($asset->id, $exception->assetId);
            $this->assertSame($transfer->id, $exception->transferId);
        }

        $fresh = Asset::query()->findOrFail($asset->id);
        $this->assertSame($rowsBefore, AssetTransfer::query()->where('asset_id', $asset->id)->count(), 'Penolakan tidak boleh meninggalkan baris riwayat.');
        $this->assertSame($locationBefore, $fresh->location_id);
        $this->assertEquals($updatedBefore, $fresh->updated_at);
    }

    /**
     * @param  array{in_po?: bool, period?: string|null}  $state
     */
    private function bindConditions(array $state): void
    {
        $this->app->bind(AssetTransactionConditions::class, fn () => new class($state) implements AssetTransactionConditions
        {
            /**
             * @param  array{in_po?: bool, period?: string|null}  $state
             */
            public function __construct(private array $state) {}

            public function isInActivePurchaseOrder(Asset $asset): bool
            {
                return $this->state['in_po'] ?? false;
            }

            public function runningAuditPeriodId(string $tenantId): ?string
            {
                return $this->state['period'] ?? null;
            }
        });
    }

    public function test_cancelling_returns_the_asset_and_writes_one_complete_cancellation_row(): void
    {
        $asset = $this->asset();
        $origin = $asset->location_id;
        $transfer = $this->move($asset);
        $asset = Asset::query()->findOrFail($asset->id);
        $afterMove = $asset->updated_at;
        $before = $asset->only(['asset_number', 'division_id', 'master_status_id', 'is_on_loan', 'book_value_accounting', 'book_value_tax']);
        $originalRow = AssetTransfer::query()->findOrFail($transfer->id)->getAttributes();
        $reason = $this->reason();

        $cancellation = $this->cancel($transfer, $reason->id);

        $fresh = Asset::query()->findOrFail($asset->id);
        $this->assertSame($origin, $fresh->location_id);
        $this->assertSame($this->user->id, $fresh->updated_by);
        $this->assertTrue($fresh->updated_at->gt($afterMove), 'updated_at aset naik, jadi form Edit yang terbuka menjadi basi.');
        $this->assertSame($before, $fresh->only(array_keys($before)), 'Divisi, nomor, status, dan nilai tidak tersentuh.');

        $row = AssetTransfer::query()->findOrFail($cancellation->id);
        $this->assertSame($asset->id, $row->asset_id);
        $this->assertSame($this->tenant->id, $row->tenant_id);
        $this->assertSame($transfer->to_location_id, $row->from_location_id);
        $this->assertSame($transfer->from_location_id, $row->to_location_id);
        $this->assertSame($reason->id, $row->master_transfer_reason_id);
        $this->assertSame($transfer->kind, $row->kind);
        $this->assertSame(AssetTransferKind::Permanen, $row->kind);
        $this->assertNull($row->transfer_batch_id);
        $this->assertTrue($row->is_cancellation);
        $this->assertSame($transfer->id, $row->cancels_transfer_id);
        $this->assertFalse($row->during_audit_period);
        $this->assertNull($row->stock_opname_period_id);
        $this->assertSame($this->user->id, $row->created_by);

        $this->assertSame(2, AssetTransfer::query()->where('asset_id', $asset->id)->count());
        $this->assertSame($originalRow, AssetTransfer::query()->findOrFail($transfer->id)->getAttributes(), 'Riwayat lama tidak berubah.');
        $this->assertSame($cancellation->id, $transfer->fresh()->cancellation->id);
    }

    public function test_the_kind_of_the_origin_row_is_copied_to_the_cancellation(): void
    {
        $asset = $this->asset();
        $transfer = $this->move($asset);
        DB::table('asset_transfers')->where('id', $transfer->id)->update(['kind' => AssetTransferKind::Massal->value]);

        $cancellation = $this->cancel($transfer->fresh());

        $this->assertSame(AssetTransferKind::Massal, AssetTransfer::query()->findOrFail($cancellation->id)->kind);
    }

    public function test_the_caller_asset_instance_is_refreshed_when_it_is_loaded_on_the_transfer(): void
    {
        $asset = $this->asset();
        $origin = $asset->location_id;
        $transfer = $this->move($asset)->load('asset');

        $this->cancel($transfer);

        $this->assertSame($origin, $transfer->asset->location_id);
    }

    public function test_a_cancellation_row_cannot_be_corrected(): void
    {
        $asset = $this->asset();
        $transfer = $this->move($asset);
        $cancellation = $this->cancel($transfer);

        $this->assertRejected($cancellation, AssetTransferException::REASON_CANCELLATION_NOT_CORRECTABLE, fn () => $this->cancel($cancellation));
    }

    public function test_only_the_latest_transfer_can_be_corrected(): void
    {
        $asset = $this->asset();
        $first = $this->move($asset);
        $second = $this->move($asset);

        $this->assertRejected($first, AssetTransferException::REASON_TRANSFER_NOT_LATEST, fn () => $this->cancel($first));

        $this->cancel($second);
    }

    public function test_correcting_the_same_row_twice_is_rejected_as_already_cancelled(): void
    {
        $asset = $this->asset();
        $transfer = $this->move($asset);
        $this->cancel($transfer);

        $this->assertRejected($transfer, AssetTransferException::REASON_ALREADY_CANCELLED, fn () => $this->cancel($transfer));
        $this->assertRejected($transfer->fresh(), AssetTransferException::REASON_ALREADY_CANCELLED, fn () => $this->cancel($transfer->fresh()));
    }

    public function test_after_a_cancellation_the_older_row_is_not_latest_but_a_new_move_can_be_corrected(): void
    {
        $asset = $this->asset();
        $first = $this->move($asset);
        $second = $this->move($asset);
        $this->cancel($second);

        $this->assertRejected($first, AssetTransferException::REASON_TRANSFER_NOT_LATEST, fn () => $this->cancel($first));

        $third = $this->move($asset);
        $this->cancel($third);

        $this->assertSame(5, AssetTransfer::query()->where('asset_id', $asset->id)->count());
    }

    public function test_a_guard_rejects_when_the_asset_is_not_at_the_destination_of_the_row(): void
    {
        $asset = $this->asset();
        $transfer = $this->move($asset);
        DB::table('assets')->where('id', $asset->id)->update(['location_id' => $this->room()->id]);

        $this->assertRejected($transfer, AssetTransferException::REASON_TRANSFER_NOT_LATEST, fn () => $this->cancel($transfer));
    }

    public function test_a_locking_status_blocks_the_correction_including_admin_made_ones(): void
    {
        $custom = MasterStatus::factory()->create(['mengunci_transaksi' => true, 'is_system' => false]);

        foreach ([$this->statusOf('DALAM_PROSES_PENGHAPUSAN')->id, $custom->id] as $statusId) {
            $asset = $this->asset();
            $transfer = $this->move($asset);
            DB::table('assets')->where('id', $asset->id)->update(['master_status_id' => $statusId]);

            $this->assertRejected($transfer, AssetTransferException::REASON_STATUS_LOCKED, fn () => $this->cancel($transfer));
        }
    }

    public function test_an_asset_on_loan_blocks_the_correction(): void
    {
        $asset = $this->asset();
        $transfer = $this->move($asset);
        DB::table('assets')->where('id', $asset->id)->update(['is_on_loan' => true]);

        $this->assertRejected($transfer, AssetTransferException::REASON_ON_LOAN, fn () => $this->cancel($transfer));
    }

    public function test_an_active_purchase_order_blocks_the_correction(): void
    {
        $asset = $this->asset();
        $transfer = $this->move($asset);
        $this->bindConditions(['in_po' => true]);

        $this->assertRejected($transfer, AssetTransferException::REASON_IN_ACTIVE_PURCHASE_ORDER, fn () => $this->cancel($transfer));
    }

    public function test_an_origin_room_that_is_inactive_or_discarded_blocks_the_correction(): void
    {
        $inactiveAsset = $this->asset();
        $inactiveOrigin = $inactiveAsset->location;
        $inactiveTransfer = $this->move($inactiveAsset);
        $inactiveOrigin->update(['is_active' => false]);

        $this->assertRejected($inactiveTransfer, AssetTransferException::REASON_ORIGIN_UNAVAILABLE, fn () => $this->cancel($inactiveTransfer));

        $discardedAsset = $this->asset();
        $discardedOrigin = $discardedAsset->location;
        $discardedTransfer = $this->move($discardedAsset);
        $discardedOrigin->discard();

        $this->assertRejected($discardedTransfer, AssetTransferException::REASON_ORIGIN_UNAVAILABLE, fn () => $this->cancel($discardedTransfer));
    }

    public function test_an_inactive_main_location_above_the_origin_room_does_not_block(): void
    {
        $asset = $this->asset();
        $origin = $asset->location;
        $transfer = $this->move($asset);
        $origin->parent->update(['is_active' => false]);

        $this->cancel($transfer);

        $this->assertSame($origin->id, Asset::query()->findOrFail($asset->id)->location_id);
    }

    public function test_the_unknown_placeholder_origin_blocks_the_correction_and_keeps_the_verification_mark_untouched(): void
    {
        $placeholderMain = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => Location::CODE_UNKNOWN, 'name' => 'Tidak Diketahui']);
        $placeholderRoom = Location::factory()->room($placeholderMain)->create();
        $asset = $this->asset(['location_id' => $placeholderRoom->id, 'location_needs_verification' => true]);
        $transfer = $this->move($asset);

        $this->assertRejected($transfer, AssetTransferException::REASON_ORIGIN_PLACEHOLDER, fn () => $this->cancel($transfer));
        $this->assertTrue(Asset::query()->findOrFail($asset->id)->location_needs_verification);
    }

    public function test_the_verification_mark_is_not_touched_by_a_successful_correction(): void
    {
        $asset = $this->asset(['location_needs_verification' => true]);
        $transfer = $this->move($asset);

        $this->cancel($transfer);

        $this->assertTrue(Asset::query()->findOrFail($asset->id)->location_needs_verification);
    }

    public function test_reasons_that_are_inactive_discarded_or_of_another_tenant_are_rejected(): void
    {
        $asset = $this->asset();
        $transfer = $this->move($asset);
        $inactive = $this->reason();
        $inactive->update(['is_active' => false]);
        $discarded = $this->reason();
        $discarded->discard();
        $foreign = $this->reason(Tenant::factory()->create(['code' => 'JP']));

        foreach ([$inactive->id, $discarded->id, $foreign->id, (string) Str::uuid()] as $reasonId) {
            $this->assertRejected($transfer, AssetTransferException::REASON_REASON_UNAVAILABLE, fn () => $this->cancel($transfer, $reasonId));
        }
    }

    public function test_a_running_audit_period_needs_confirmation_and_marks_only_the_cancellation_row(): void
    {
        $asset = $this->asset();
        $transfer = $this->move($asset);
        $periodId = (string) Str::uuid();
        $this->bindConditions(['period' => $periodId]);

        $this->assertRejected($transfer, AssetTransferException::REASON_AUDIT_CONFIRMATION_REQUIRED, fn () => $this->cancel($transfer));

        $cancellation = $this->cancel($transfer, confirmed: true);

        $row = AssetTransfer::query()->findOrFail($cancellation->id);
        $this->assertTrue($row->during_audit_period);
        $this->assertSame($periodId, $row->stock_opname_period_id);
        $this->assertFalse(AssetTransfer::query()->findOrFail($transfer->id)->during_audit_period, 'Penanda baris asal tidak disentuh.');
        $this->assertNull(AssetTransfer::query()->findOrFail($transfer->id)->stock_opname_period_id);
    }

    public function test_the_unique_guard_turns_a_slipped_duplicate_into_already_cancelled(): void
    {
        $asset = $this->asset();
        $transfer = $this->move($asset);
        $this->cancel($transfer);
        $countBefore = AssetTransfer::query()->count();
        $locationBefore = Asset::query()->findOrFail($asset->id)->location_id;

        // Simulasi aturan yang terlewat (kunci aset dilangkahi): aturan tunggal dibuat lolos,
        // sehingga hanya UNIQUE `cancels_transfer_id` yang tersisa sebagai penjaga.
        $blind = new class(app(AssetTransactionConditions::class)) extends AssetMover
        {
            public function correctionBlockingReason(AssetTransfer $transfer, Asset $asset, ?AssetTransfer $latest, bool $lockStatus = false): ?string
            {
                return null;
            }
        };

        try {
            $blind->cancelTransfer($transfer->fresh(), $this->reason()->id, $this->user);
            $this->fail('Pembatalan ganda seharusnya ditolak UNIQUE.');
        } catch (AssetTransferException $exception) {
            $this->assertSame(AssetTransferException::REASON_ALREADY_CANCELLED, $exception->reason);
        }

        $this->assertSame($countBefore, AssetTransfer::query()->count());
        $this->assertSame($locationBefore, Asset::query()->findOrFail($asset->id)->location_id);
    }

    public function test_only_the_cancellation_unique_violation_is_mapped_to_already_cancelled(): void
    {
        $mysql = new UniqueConstraintViolationException('mysql', 'insert into `asset_transfers` ...', [], new \Exception("SQLSTATE[23000]: Duplicate entry 'x' for key 'asset_transfers.asset_transfers_cancels_transfer_id_unique'"));
        $sqlite = new UniqueConstraintViolationException('sqlite', 'insert into "asset_transfers" ...', [], new \Exception('UNIQUE constraint failed: asset_transfers.cancels_transfer_id'));
        $other = new UniqueConstraintViolationException('mysql', 'insert into `asset_transfers` ...', [], new \Exception("SQLSTATE[23000]: Duplicate entry 'x' for key 'asset_transfers.PRIMARY'"));

        $this->assertTrue(AssetMover::isCancellationUniqueViolation($mysql));
        $this->assertTrue(AssetMover::isCancellationUniqueViolation($sqlite));
        $this->assertFalse(AssetMover::isCancellationUniqueViolation($other));
    }

    public function test_an_unrelated_unique_violation_is_rethrown_not_reported_as_already_cancelled(): void
    {
        $asset = $this->asset();
        $transfer = $this->move($asset);
        $armed = true;

        AssetTransfer::creating(function () use (&$armed): void {
            if ($armed) {
                throw new UniqueConstraintViolationException('sqlite', 'insert ...', [], new \Exception('UNIQUE constraint failed: asset_transfers.id'));
            }
        });

        try {
            $this->cancel($transfer);
            $this->fail('Pelanggaran unik lain seharusnya dilempar ulang.');
        } catch (UniqueConstraintViolationException) {
            $this->addToAssertionCount(1);
        } finally {
            $armed = false;
        }
    }

    public function test_a_failure_after_the_cancellation_row_is_written_rolls_everything_back(): void
    {
        $asset = $this->asset();
        $transfer = $this->move($asset);
        $locationBefore = Asset::query()->findOrFail($asset->id)->location_id;
        $armed = true;

        Asset::updating(function () use (&$armed): void {
            if ($armed) {
                throw new \RuntimeException('galat uji setelah riwayat ditulis');
            }
        });

        try {
            $this->cancel($transfer);
            $this->fail('Galat uji seharusnya dilempar.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('galat uji setelah riwayat ditulis', $exception->getMessage());
        } finally {
            $armed = false;
        }

        $this->assertSame(1, AssetTransfer::query()->where('asset_id', $asset->id)->count(), 'Baris pembatalan ikut dibatalkan.');
        $this->assertSame($locationBefore, Asset::query()->findOrFail($asset->id)->location_id);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function agreementScenarios(): array
    {
        return [
            'boleh' => ['allowed'],
            'terkunci' => ['locked'],
            'dipinjam' => ['on_loan'],
            'asal nonaktif' => ['origin_inactive'],
            'asal dibuang' => ['origin_discarded'],
            'bukan terbaru' => ['not_latest'],
            'sudah dibatalkan' => ['already_cancelled'],
            'baris pembatalan' => ['cancellation_row'],
        ];
    }

    /**
     * Kesepakatan: petunjuk tanpa kunci (`correctionBlockingReason`) null jika dan
     * hanya jika penulis (`cancelTransfer`) berhasil, dan alasannya sama.
     */
    #[DataProvider('agreementScenarios')]
    public function test_the_rule_check_without_locks_agrees_with_the_writer(string $scenario): void
    {
        $locking = MasterStatus::factory()->create(['mengunci_transaksi' => true, 'is_system' => false]);
        $asset = $this->asset();
        $transfer = $this->move($asset);

        match ($scenario) {
            'locked' => DB::table('assets')->where('id', $asset->id)->update(['master_status_id' => $locking->id]),
            'on_loan' => DB::table('assets')->where('id', $asset->id)->update(['is_on_loan' => true]),
            'origin_inactive' => Location::query()->whereKey($transfer->from_location_id)->update(['is_active' => false]),
            'origin_discarded' => Location::query()->whereKey($transfer->from_location_id)->firstOrFail()->discard(),
            'not_latest' => $this->move($asset),
            'already_cancelled' => $this->cancel($transfer),
            'cancellation_row' => $transfer = $this->cancel($transfer),
            default => null,
        };

        $fresh = AssetTransfer::query()->findOrFail($transfer->id);
        $freshAsset = Asset::query()->findOrFail($asset->id);
        $predicted = $this->mover()->correctionBlockingReason($fresh, $freshAsset, $freshAsset->transfers()->first());

        try {
            $this->cancel($fresh);
            $actual = null;
        } catch (AssetTransferException $exception) {
            $actual = $exception->reason;
        }

        $this->assertSame($predicted, $actual);
        $this->assertSame($scenario === 'allowed', $actual === null);
    }
}
