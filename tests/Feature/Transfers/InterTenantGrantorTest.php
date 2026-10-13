<?php

namespace Tests\Feature\Transfers;

use App\Contracts\Assets\AssetTransactionConditions;
use App\Enums\AssetStatusChangeSource;
use App\Enums\GrantBaStatus;
use App\Enums\InterTenantTransferStatus as S;
use App\Enums\InterTenantTransferType;
use App\Exceptions\InterTenantGrantException as Ex;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\InterTenantGrantValuation;
use App\Models\InterTenantTransfer;
use App\Models\InterTenantTransferCounter;
use App\Models\Location;
use App\Models\MasterStatus;
use App\Models\User;
use App\Support\Assets\AssetStatusChanger;
use App\Support\Transfers\GrantDocumentFiles;
use App\Support\Transfers\InterTenantGrantor;
use App\Support\Transfers\InterTenantTransferLedger;
use Database\Seeders\MasterStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\BuildsInterTenantWorld;
use Tests\TestCase;

/**
 * Penulis proses Hibah sisi asal (checkpoint 5.6a tahap A2): ajukan, BA final, batal, dan
 * satu sumber aturan larangan.
 */
class InterTenantGrantorTest extends TestCase
{
    use BuildsInterTenantWorld, RefreshDatabase;

    private User $user;

    private InterTenantGrantor $grantor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterStatusSeeder::class);
        $this->buildTenants();
        $this->user = User::factory()->create();
        $this->grantor = app(InterTenantGrantor::class);
        Storage::fake(GrantDocumentFiles::DISK);
    }

    private function statusOf(string $code): MasterStatus
    {
        return MasterStatus::query()->where('code', $code)->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function asset(array $attributes = []): Asset
    {
        return $this->assetInActiveTenant(['master_status_id' => $this->statusOf('BAIK')->id, ...$attributes]);
    }

    /**
     * Jalur BA milik catatan itu, dengan berkas yang sungguh ada di disk (palsu).
     */
    private function doc(InterTenantTransfer $transfer): string
    {
        $path = 'grants/'.$transfer->from_tenant_id.'/'.$transfer->id.'-'.fake()->uuid().'.pdf';
        Storage::disk(GrantDocumentFiles::DISK)->put($path, 'ba');

        return $path;
    }

    private function reasonOf(callable $call): ?string
    {
        try {
            $call();
        } catch (Ex $e) {
            return $e->reason;
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function stepsOf(InterTenantTransfer $transfer): array
    {
        return DB::table('inter_tenant_transfer_steps')->where('inter_tenant_transfer_id', $transfer->id)
            ->orderBy('created_at')->pluck('step')->sort()->values()->all();
    }

    private function bindConditions(bool $purchaseOrder, ?string $auditPeriod = null): void
    {
        $this->app->bind(AssetTransactionConditions::class, fn () => new class($purchaseOrder, $auditPeriod) implements AssetTransactionConditions
        {
            public function __construct(private bool $po, private ?string $period) {}

            public function isInActivePurchaseOrder(Asset $asset): bool
            {
                return $this->po;
            }

            public function runningAuditPeriodId(string $tenantId): ?string
            {
                return $this->period;
            }
        });
        $this->grantor = app(InterTenantGrantor::class);
    }

    private function counterTotal(): int
    {
        return (int) InterTenantTransferCounter::query()->sum('last_number');
    }

    // ---- request ----

    public function test_request_writes_the_ledger_row_with_a_draft_ba_and_leaves_the_asset_alone(): void
    {
        $asset = $this->asset();
        $before = DB::table('assets')->where('id', $asset->id)->first();

        $transfer = $this->grantor->request($asset, $this->destination, $this->user);

        $year = now()->setTimezone('Asia/Jakarta')->year;
        $this->assertSame("SY-BP-{$year}-0001", $transfer->transfer_number);
        $this->assertSame(InterTenantTransferType::Hibah, $transfer->type);
        $this->assertSame(S::Diajukan, $transfer->status);
        $this->assertSame(GrantBaStatus::Draft, $transfer->ba_status);
        $this->assertNull($transfer->ba_number);
        $this->assertNull($transfer->document_path);
        $this->assertSame($this->origin->id, $transfer->from_tenant_id);
        $this->assertSame($this->destination->id, $transfer->to_tenant_id);
        $this->assertSame($asset->asset_number, $transfer->from_asset_number);
        $this->assertNotSame('', $transfer->from_room_text);
        $this->assertNotSame('', $transfer->item_description);
        $this->assertSame(['diajukan'], $this->stepsOf($transfer));
        $this->assertEquals($before, DB::table('assets')->where('id', $asset->id)->first());
        $this->assertSame(1, $this->counterTotal());
    }

    public function test_hibah_and_pinjam_share_the_numbering_counter(): void
    {
        $first = $this->grantor->request($this->asset(), $this->destination, $this->user);
        $second = $this->grantor->request($this->asset(), $this->destination, $this->user);

        $this->assertStringEndsWith('-0001', $first->transfer_number);
        $this->assertStringEndsWith('-0002', $second->transfer_number);
        $this->assertSame(2, $this->counterTotal());
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function ungrantableStatuses(): iterable
    {
        yield 'Dihapus' => ['DIHAPUS', Ex::REASON_STATUS_NOT_GRANTABLE];
        yield 'Nonaktif (Diganti)' => ['NONAKTIF_DIGANTI', Ex::REASON_STATUS_NOT_GRANTABLE];
        yield 'Dalam Proses Penghapusan' => ['DALAM_PROSES_PENGHAPUSAN', Ex::REASON_STATUS_NOT_GRANTABLE];
        yield 'Dihibahkan' => ['DIHIBAHKAN', Ex::REASON_ALREADY_GRANTED];
    }

    #[DataProvider('ungrantableStatuses')]
    public function test_request_refuses_assets_that_cannot_be_granted_by_status(string $code, string $reason): void
    {
        $asset = $this->asset(['master_status_id' => $this->statusOf($code)->id]);

        $this->assertSame($reason, $this->reasonOf(fn () => $this->grantor->request($asset, $this->destination, $this->user)));
        $this->assertSame(0, InterTenantTransfer::query()->count());
        $this->assertSame(0, $this->counterTotal(), 'Nomor tidak boleh terpakai oleh pengajuan yang ditolak.');
    }

    public function test_the_status_is_recognised_by_code_not_by_name(): void
    {
        $this->statusOf('DIHAPUS')->update(['name' => 'Sudah Keluar']);
        $asset = $this->asset(['master_status_id' => $this->statusOf('DIHAPUS')->id]);

        $this->assertSame(Ex::REASON_STATUS_NOT_GRANTABLE, $this->grantor->blockingReason($asset, $this->destination));
    }

    public function test_request_refuses_an_asset_on_loan(): void
    {
        $flagged = $this->asset();
        DB::table('assets')->where('id', $flagged->id)->update(['is_on_loan' => true]);

        $this->assertSame(Ex::REASON_ON_LOAN, $this->reasonOf(fn () => $this->grantor->request($flagged->fresh(), $this->destination, $this->user)));

        // Peminjaman terbuka tanpa penanda (keadaan macet) juga melarang.
        $stuck = $this->asset();
        AssetLoan::factory()->create(['asset_id' => $stuck->id, 'borrower_id' => $this->plainBorrower()->id]);

        $this->assertSame(Ex::REASON_ON_LOAN, $this->reasonOf(fn () => $this->grantor->request($stuck, $this->destination, $this->user)));
    }

    public function test_a_locking_status_does_not_forbid_a_grant(): void
    {
        $locking = MasterStatus::factory()->create(['mengunci_transaksi' => true]);
        $asset = $this->asset(['master_status_id' => $locking->id]);

        $this->assertNull($this->grantor->blockingReason($asset, $this->destination));
        $this->assertInstanceOf(InterTenantTransfer::class, $this->grantor->request($asset, $this->destination, $this->user));

        $lost = $this->asset(['master_status_id' => $this->statusOf('HILANG')->id]);
        $this->assertNull($this->grantor->blockingReason($lost, $this->destination));
    }

    public function test_request_refuses_a_second_open_grant_for_the_same_asset(): void
    {
        $asset = $this->asset();
        $this->grantor->request($asset, $this->destination, $this->user);

        $this->assertSame(Ex::REASON_GRANT_ALREADY_OPEN, $this->reasonOf(fn () => $this->grantor->request($asset, $this->destination, $this->user)));
        $this->assertSame(1, InterTenantTransfer::query()->count());
    }

    public function test_request_refuses_a_same_inactive_or_deleted_target_tenant(): void
    {
        $asset = $this->asset();

        $this->assertSame(Ex::REASON_SAME_TENANT, $this->reasonOf(fn () => $this->grantor->request($asset, $this->origin, $this->user)));

        $this->destination->update(['is_active' => false]);
        $this->assertSame(Ex::REASON_TARGET_TENANT_UNAVAILABLE, $this->reasonOf(fn () => $this->grantor->request($asset, $this->destination->fresh(), $this->user)));

        $this->destination->update(['is_active' => true]);
        $this->destination->delete();
        $this->assertSame(Ex::REASON_TARGET_TENANT_UNAVAILABLE, $this->reasonOf(fn () => $this->grantor->request($asset, $this->destination, $this->user)));
        $this->assertSame(0, $this->counterTotal());
    }

    public function test_request_refuses_an_incomplete_acquisition_date(): void
    {
        foreach (['acquired_day', 'acquired_month'] as $column) {
            $asset = $this->asset([$column => null]);

            $this->assertSame(Ex::REASON_ACQUISITION_DATE_INCOMPLETE, $this->reasonOf(fn () => $this->grantor->request($asset, $this->destination, $this->user)), $column);
        }
    }

    public function test_an_active_purchase_order_forbids_but_a_running_audit_period_does_not(): void
    {
        $asset = $this->asset();

        $this->bindConditions(purchaseOrder: true);
        $this->assertSame(Ex::REASON_IN_ACTIVE_PURCHASE_ORDER, $this->reasonOf(fn () => $this->grantor->request($asset, $this->destination, $this->user)));

        $this->bindConditions(purchaseOrder: false, auditPeriod: 'periode-berjalan');
        $this->assertInstanceOf(InterTenantTransfer::class, $this->grantor->request($asset, $this->destination, $this->user));
    }

    public function test_the_last_layer_unique_index_is_mapped_to_grant_already_open(): void
    {
        $asset = $this->asset();
        $ledger = app(InterTenantTransferLedger::class);
        $ledger->prepare();
        DB::transaction(fn () => $ledger->recordGrantRequested($asset, $this->destination, $this->user));

        $reason = $this->reasonOf(fn () => DB::transaction(fn () => $ledger->recordGrantRequested($asset, $this->destination, $this->user)));

        $this->assertSame(Ex::REASON_GRANT_ALREADY_OPEN, $reason);
        $this->assertSame(1, InterTenantTransfer::query()->count());
    }

    // ---- closeAtOrigin ----

    public function test_close_at_origin_writes_the_snapshot_steps_ba_and_the_granted_status(): void
    {
        $asset = $this->asset(['book_value_accounting' => '7000000.00', 'book_value_tax' => '6500000.00', 'purchase_price' => '10000000.00', 'other_costs' => '500000.00', 'acquisition_value' => '10500000.00', 'useful_life_years' => 8]);
        $transfer = $this->grantor->request($asset, $this->destination, $this->user);
        $path = $this->doc($transfer);

        $closed = $this->grantor->closeAtOrigin($transfer, ' BA/012/2026 ', $path, $this->user);

        $this->assertSame(S::DitutupDiAsal, $closed->fresh()->status);
        $fresh = $closed->fresh();
        $this->assertSame(GrantBaStatus::Final, $fresh->ba_status);
        $this->assertSame('BA/012/2026', $fresh->ba_number);
        $this->assertSame($path, $fresh->document_path);
        $this->assertSame(['diajukan', 'ditutup_di_asal'], $this->stepsOf($transfer));

        $valuation = InterTenantGrantValuation::query()->where('inter_tenant_transfer_id', $transfer->id)->firstOrFail();
        $this->assertEquals(10000000, $valuation->purchase_price);
        $this->assertEquals(500000, $valuation->other_costs);
        $this->assertEquals(10500000, $valuation->acquisition_value);
        $this->assertEquals(7000000, $valuation->book_value_accounting);
        $this->assertEquals(6500000, $valuation->book_value_tax);
        $this->assertSame([$asset->acquired_day, $asset->acquired_month, $asset->acquired_year], [$valuation->acquired_day, $valuation->acquired_month, $valuation->acquired_year]);
        $this->assertSame(8, $valuation->useful_life_years);
        $this->assertSame($asset->tax_group->value, $valuation->tax_group);

        $reloaded = $asset->fresh();
        $this->assertSame(MasterStatus::CODE_GRANTED, $reloaded->status->code);
        $history = $reloaded->statusHistories()->latest('created_at')->firstOrFail();
        $this->assertSame(AssetStatusChangeSource::InterTenantGrant, $history->source_type);
        $this->assertSame($transfer->id, $history->source_id);
        $this->assertEquals(7000000, $reloaded->book_value_accounting);

        // Kondisi Dalam Proses berlaku sampai Selesai.
        $this->assertTrue(InterTenantTransfer::query()->inGrantProcess()->whereKey($transfer->id)->exists());
    }

    public function test_close_at_origin_refreshes_the_room_and_description_to_the_state_at_that_time(): void
    {
        $asset = $this->asset();
        $transfer = $this->grantor->request($asset, $this->destination, $this->user);
        $requestedRoom = $transfer->from_room_text;

        $newRoom = Location::factory()->room(Location::factory()->create(['tenant_id' => $this->origin->id]))->create(['tenant_id' => $this->origin->id]);
        DB::table('assets')->where('id', $asset->id)->update(['location_id' => $newRoom->id, 'name_note' => 'tanpa sandaran']);

        $this->grantor->closeAtOrigin($transfer, 'BA/1', $this->doc($transfer), $this->user);

        $fresh = $transfer->fresh();
        $this->assertNotSame($requestedRoom, $fresh->from_room_text);
        $this->assertStringContainsString($newRoom->name, $fresh->from_room_text);
        $this->assertStringContainsString('tanpa sandaran', $fresh->item_description);
    }

    public function test_close_at_origin_repeats_the_prohibitions_and_leaves_no_half_writes(): void
    {
        $cases = [
            Ex::REASON_ON_LOAN => fn (Asset $a) => DB::table('assets')->where('id', $a->id)->update(['is_on_loan' => true]),
            Ex::REASON_STATUS_NOT_GRANTABLE => fn (Asset $a) => DB::table('assets')->where('id', $a->id)->update(['master_status_id' => $this->statusOf('DIHAPUS')->id]),
            Ex::REASON_ACQUISITION_DATE_INCOMPLETE => fn (Asset $a) => DB::table('assets')->where('id', $a->id)->update(['acquired_day' => null]),
        ];

        foreach ($cases as $reason => $mutate) {
            $asset = $this->asset();
            $transfer = $this->grantor->request($asset, $this->destination, $this->user);
            $mutate($asset);
            $statusBefore = DB::table('assets')->where('id', $asset->id)->value('master_status_id');

            $this->assertSame($reason, $this->reasonOf(fn () => $this->grantor->closeAtOrigin($transfer, 'BA/1', $this->doc($transfer), $this->user)), $reason);

            $this->assertSame(S::Diajukan, $transfer->fresh()->status);
            $this->assertNull($transfer->fresh()->document_path);
            $this->assertSame(['diajukan'], $this->stepsOf($transfer));
            $this->assertSame(0, InterTenantGrantValuation::query()->where('inter_tenant_transfer_id', $transfer->id)->count());
            $this->assertSame($statusBefore, DB::table('assets')->where('id', $asset->id)->value('master_status_id'));
        }
    }

    public function test_close_at_origin_repeats_the_purchase_order_check(): void
    {
        $transfer = $this->grantor->request($this->asset(), $this->destination, $this->user);
        $this->bindConditions(purchaseOrder: true);

        $this->assertSame(Ex::REASON_IN_ACTIVE_PURCHASE_ORDER, $this->reasonOf(fn () => $this->grantor->closeAtOrigin($transfer, 'BA/1', $this->doc($transfer), $this->user)));
    }

    public function test_close_at_origin_refuses_a_target_tenant_that_became_inactive_or_deleted_meanwhile(): void
    {
        // Default arsitek (G-174 butir 3): Dihibahkan tidak dapat dibatalkan, jadi BA final ditolak.
        $inactive = $this->grantor->request($this->asset(), $this->destination, $this->user);
        $this->destination->update(['is_active' => false]);

        $this->assertSame(Ex::REASON_TARGET_TENANT_UNAVAILABLE, $this->reasonOf(fn () => $this->grantor->closeAtOrigin($inactive, 'BA/1', $this->doc($inactive), $this->user)));
        $this->assertSame(S::Diajukan, $inactive->fresh()->status);
        $this->assertSame(['diajukan'], $this->stepsOf($inactive));
        $this->assertSame(0, InterTenantGrantValuation::query()->count());
        $this->assertSame('BAIK', $inactive->fromAsset->status->code);

        // Dihapus lunak sama dengan nonaktif; aktif kembali membuat BA final boleh lagi.
        $this->destination->update(['is_active' => true]);
        $this->destination->delete();
        $this->assertSame(Ex::REASON_TARGET_TENANT_UNAVAILABLE, $this->reasonOf(fn () => $this->grantor->closeAtOrigin($inactive, 'BA/1', $this->doc($inactive), $this->user)));

        $this->destination->restore();
        $this->assertSame(S::DitutupDiAsal, $this->grantor->closeAtOrigin($inactive, 'BA/1', $this->doc($inactive), $this->user)->fresh()->status);
    }

    public function test_deactivating_the_target_tenant_after_closing_at_origin_changes_nothing(): void
    {
        $asset = $this->asset();
        $transfer = $this->grantor->request($asset, $this->destination, $this->user);
        $this->grantor->closeAtOrigin($transfer, 'BA/1', $this->doc($transfer), $this->user);
        $before = [$transfer->fresh()->getAttributes(), $this->stepsOf($transfer), InterTenantGrantValuation::query()->count(), $asset->fresh()->master_status_id];

        $this->destination->update(['is_active' => false]);

        $this->assertSame($before[0], $transfer->fresh()->getAttributes());
        $this->assertSame($before[1], $this->stepsOf($transfer));
        $this->assertSame($before[2], InterTenantGrantValuation::query()->count());
        $this->assertSame($before[3], $asset->fresh()->master_status_id);
        $this->assertSame(S::DitutupDiAsal, $transfer->fresh()->status);
    }

    public function test_close_at_origin_happens_exactly_once(): void
    {
        $transfer = $this->grantor->request($this->asset(), $this->destination, $this->user);
        $this->grantor->closeAtOrigin($transfer, 'BA/1', $this->doc($transfer), $this->user);

        $this->assertSame(Ex::REASON_GRANT_ALREADY_CLOSED, $this->reasonOf(fn () => $this->grantor->closeAtOrigin($transfer, 'BA/2', $this->doc($transfer), $this->user)));
        $this->assertSame('BA/1', $transfer->fresh()->ba_number);
        $this->assertSame(1, InterTenantGrantValuation::query()->count());
        $this->assertSame(['diajukan', 'ditutup_di_asal'], $this->stepsOf($transfer));
    }

    public function test_close_at_origin_after_a_cancel_is_a_conflict(): void
    {
        $transfer = $this->grantor->request($this->asset(), $this->destination, $this->user);
        $this->grantor->cancel($transfer, 'Keliru', $this->user);

        $this->assertSame(Ex::REASON_GRANT_ALREADY_CANCELLED, $this->reasonOf(fn () => $this->grantor->closeAtOrigin($transfer, 'BA/1', $this->doc($transfer), $this->user)));
    }

    public function test_close_at_origin_validates_the_ba_number_and_the_document_path(): void
    {
        $transfer = $this->grantor->request($this->asset(), $this->destination, $this->user);

        $this->assertSame(Ex::REASON_BA_NUMBER_REQUIRED, $this->reasonOf(fn () => $this->grantor->closeAtOrigin($transfer, '   ', $this->doc($transfer), $this->user)));
        // Jalur mentah, jalur tenant lain, jalur catatan lain, dan jalur bentuk benar tanpa berkas: semuanya ditolak.
        $other = $this->grantor->request($this->asset(), $this->destination, $this->user);
        $missing = 'grants/'.$this->origin->id.'/'.$transfer->id.'-'.fake()->uuid().'.pdf';
        $foreign = 'grants/'.$this->destination->id.'/'.$transfer->id.'-'.fake()->uuid().'.pdf';
        Storage::disk(GrantDocumentFiles::DISK)->put($foreign, 'ba');

        foreach (['grants/lain/x.pdf', $foreign, $this->doc($other), $missing] as $path) {
            $this->assertSame(Ex::REASON_DOCUMENT_REQUIRED, $this->reasonOf(fn () => $this->grantor->closeAtOrigin($transfer, 'BA/1', $path, $this->user)), $path);
        }

        $this->assertSame(S::Diajukan, $transfer->fresh()->status);
    }

    public function test_a_failure_after_the_ledger_writes_rolls_everything_back(): void
    {
        $asset = $this->asset();
        $transfer = $this->grantor->request($asset, $this->destination, $this->user);

        $this->app->bind(AssetStatusChanger::class, fn () => new class extends AssetStatusChanger
        {
            public function markGrantedInterTenant(Asset $asset, string $transferId, User $by, string $note): never
            {
                throw new RuntimeException('Pengubah status gagal.');
            }
        });
        $failing = app(InterTenantGrantor::class);

        try {
            $failing->closeAtOrigin($transfer, 'BA/1', $this->doc($transfer), $this->user);
            $this->fail('Harus melempar.');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }

        $fresh = $transfer->fresh();
        $this->assertSame(S::Diajukan, $fresh->status);
        $this->assertSame(GrantBaStatus::Draft, $fresh->ba_status);
        $this->assertNull($fresh->ba_number);
        $this->assertSame(['diajukan'], $this->stepsOf($transfer));
        $this->assertSame(0, InterTenantGrantValuation::query()->count());
        $this->assertSame('BAIK', $asset->fresh()->status->code);
    }

    public function test_the_uploaded_file_is_stored_before_and_removed_when_the_transaction_fails(): void
    {
        $ok = $this->grantor->request($this->asset(), $this->destination, $this->user);
        $closed = $this->grantor->closeAtOriginWithUpload($ok, 'BA/1', UploadedFile::fake()->create('ba.pdf', 100, 'application/pdf'), $this->user);
        $this->assertTrue(GrantDocumentFiles::belongsToTransfer($closed->fresh()->document_path, $this->origin->id, $closed->id));
        Storage::disk(GrantDocumentFiles::DISK)->assertExists($closed->fresh()->document_path);

        $bad = $this->asset();
        $badTransfer = $this->grantor->request($bad, $this->destination, $this->user);
        DB::table('assets')->where('id', $bad->id)->update(['is_on_loan' => true]);
        $before = Storage::disk(GrantDocumentFiles::DISK)->allFiles();

        $this->assertSame(Ex::REASON_ON_LOAN, $this->reasonOf(fn () => $this->grantor->closeAtOriginWithUpload($badTransfer, 'BA/2', UploadedFile::fake()->create('ba2.pdf', 100, 'application/pdf'), $this->user)));
        $this->assertSame($before, Storage::disk(GrantDocumentFiles::DISK)->allFiles(), 'Berkas yang kalah harus dibuang.');
    }

    // ---- cancel ----

    public function test_cancel_records_the_reason_the_step_and_releases_the_asset(): void
    {
        $asset = $this->asset();
        $transfer = $this->grantor->request($asset, $this->destination, $this->user);

        $cancelled = $this->grantor->cancel($transfer, '  Salah pilih aset  ', $this->user);

        $fresh = $cancelled->fresh();
        $this->assertSame(S::Dibatalkan, $fresh->status);
        $this->assertSame('Salah pilih aset', $fresh->cancel_reason);
        $this->assertSame(['diajukan', 'dibatalkan'], $this->stepsOf($transfer));
        $this->assertFalse(InterTenantTransfer::query()->inGrantProcess()->whereKey($transfer->id)->exists());
        $this->assertSame('BAIK', $asset->fresh()->status->code);

        // Aset bebas: hibah baru boleh diajukan.
        $this->assertInstanceOf(InterTenantTransfer::class, $this->grantor->request($asset, $this->destination, $this->user));
    }

    public function test_cancel_is_only_while_requested_and_only_once(): void
    {
        $closed = $this->grantor->request($this->asset(), $this->destination, $this->user);
        $this->grantor->closeAtOrigin($closed, 'BA/1', $this->doc($closed), $this->user);
        $this->assertSame(Ex::REASON_GRANT_ALREADY_CLOSED, $this->reasonOf(fn () => $this->grantor->cancel($closed, 'Terlambat', $this->user)));
        $this->assertSame(S::DitutupDiAsal, $closed->fresh()->status);

        $cancelled = $this->grantor->request($this->asset(), $this->destination, $this->user);
        $this->grantor->cancel($cancelled, 'Satu', $this->user);
        $this->assertSame(Ex::REASON_GRANT_ALREADY_CANCELLED, $this->reasonOf(fn () => $this->grantor->cancel($cancelled, 'Dua', $this->user)));
        $this->assertSame('Satu', $cancelled->fresh()->cancel_reason);
    }

    public function test_cancel_requires_a_bounded_reason(): void
    {
        $transfer = $this->grantor->request($this->asset(), $this->destination, $this->user);

        $this->assertSame(Ex::REASON_CANCEL_REASON_REQUIRED, $this->reasonOf(fn () => $this->grantor->cancel($transfer, '   ', $this->user)));
        $this->assertSame(Ex::REASON_CANCEL_REASON_TOO_LONG, $this->reasonOf(fn () => $this->grantor->cancel($transfer, str_repeat('a', 1001), $this->user)));
        $this->assertNotNull($this->grantor->cancel($transfer, str_repeat('a', 1000), $this->user));
    }

    public function test_the_destination_tenant_cannot_run_the_origin_process(): void
    {
        $transfer = $this->grantor->request($this->asset(), $this->destination, $this->user);
        $this->context->set($this->destination, remember: false);

        $this->expectException(Ex::class);
        $this->grantor->cancel($transfer, 'Curang', $this->user);
    }

    // ---- penolakan dirender ----

    public function test_conflicts_render_409_and_prohibitions_render_422(): void
    {
        $request = Request::create('/x', 'POST', server: ['HTTP_ACCEPT' => 'application/json']);

        $conflict = Ex::grantAlreadyOpen('a')->render($request);
        $this->assertSame(409, $conflict->getStatusCode());
        $this->assertSame(Ex::REASON_GRANT_ALREADY_OPEN, json_decode((string) $conflict->getContent(), true)['reason']);

        $this->assertSame(422, Ex::forBlockingReason(Ex::REASON_ON_LOAN, 'a')->render($request)->getStatusCode());
        $this->assertNull((new Ex('tanpa alasan'))->render($request));
        $this->assertFalse((new Ex('tanpa alasan'))->report());
        $this->assertTrue(Ex::grantAlreadyOpen('a')->report());
    }

    public function test_every_reason_has_user_text(): void
    {
        $reasons = [...Ex::BLOCKING_REASONS, ...Ex::CONFLICT_REASONS, Ex::REASON_BA_NUMBER_REQUIRED, Ex::REASON_DOCUMENT_REQUIRED, Ex::REASON_CANCEL_REASON_REQUIRED, Ex::REASON_CANCEL_REASON_TOO_LONG];

        foreach (array_unique($reasons) as $reason) {
            $this->assertNotSame("validation.custom.inter_tenant_grant.{$reason}", Ex::messageFor($reason), $reason);
        }

        foreach (Ex::CONFLICT_REASONS as $reason) {
            $this->assertNotSame("ui.inter_tenant_grant.flash.{$reason}", __("ui.inter_tenant_grant.flash.{$reason}"), $reason);
        }
    }
}
