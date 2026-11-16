<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Exceptions\AssetLoanException;
use App\Exceptions\AssetStatusException;
use App\Exceptions\AssetTransferException;
use App\Exceptions\InterTenantGrantException;
use App\Exceptions\MaintenanceRecordException;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\AssetMaintenance;
use App\Models\Borrower;
use App\Models\InterTenantTransfer;
use App\Models\Location;
use App\Models\MasterStatus;
use App\Models\MasterUnit;
use App\Models\TransferReason;
use App\Models\User;
use App\Models\WorkType;
use App\Support\Assets\AssetEditor;
use App\Support\Assets\AssetLoanRecorder;
use App\Support\Assets\AssetMover;
use App\Support\Assets\AssetStatusChanger;
use App\Support\Assets\ChildItems\ChildItemEditor;
use App\Support\Maintenance\MaintenanceRecorder;
use App\Support\Maintenance\MaintenanceScheduleEditor;
use App\Support\Tenancy\TenantContext;
use App\Support\Transfers\InterTenantGrantor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\TestCase;

/**
 * Checkpoint 6.5a, S14 -- SETIAP penulis aset bertanya "aset dalam PO aktif" lewat penanda baris asetnya, dengan PO
 * aktif yang SUNGGUHAN (klaim lewat inti Lifecycle, bukan tiruan kontrak): pindah tunggal, pindah massal, koreksi,
 * pinjam, ajukan hibah, BA final hibah, ubah status manual, dan catat pemeliharaan internal ditolak; pengembalian
 * pinjaman SELALU boleh (G-86); edit jadwal, Item Anak, dan penetapan status oleh proses hibah (bukan jalur manual)
 * tetap berjalan (G-217, G-193). Tiap penolakan memakai kontrol positif (aset bebas berhasil) supaya tidak lulus
 * palsu karena sebab lain.
 */
class PurchaseOrderCallersTest extends TestCase
{
    use BuildsPurchaseOrders, RefreshDatabase;

    private Location $r1;

    private Location $r2;

    private TransferReason $reason;

    private Borrower $borrower;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        $main = Location::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->r1 = Location::factory()->room($main)->create();
        $this->r2 = Location::factory()->room($main)->create();
        $this->reason = TransferReason::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->borrower = Borrower::factory()->create(['tenant_id' => $this->tenant->id]);
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    private function asAdmin(): static
    {
        return $this->actingAs($this->poUser())->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
    }

    private function freeAsset(): Asset
    {
        return $this->poAsset(overrides: ['location_id' => $this->r1->id]);
    }

    private function claimedAsset(): Asset
    {
        $asset = $this->freeAsset();
        $this->makeActivePo([$asset]);

        return $asset;
    }

    private function locationOf(Asset $asset): string
    {
        return (string) DB::table('assets')->where('id', $asset->id)->value('location_id');
    }

    /**
     * @return array<string, string>
     */
    private function moveBody(string $to): array
    {
        return ['to_location_id' => $to, 'master_transfer_reason_id' => $this->reason->id, 'expected_location_id' => $this->r1->id];
    }

    public function test_s14_a_single_move_is_refused_for_a_claimed_asset_and_allowed_for_a_free_one(): void
    {
        $claimed = $this->claimedAsset();
        $free = $this->freeAsset();

        $this->asAdmin()->postJson(route('assets.transfers.store', $claimed->id), $this->moveBody($this->r2->id))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('asset')
            ->assertJsonPath('errors.asset.0', AssetTransferException::messageFor(AssetTransferException::REASON_IN_ACTIVE_PURCHASE_ORDER));
        $this->assertSame($this->r1->id, $this->locationOf($claimed));

        $this->asAdmin()->postJson(route('assets.transfers.store', $free->id), $this->moveBody($this->r2->id))->assertRedirect();
        $this->assertSame($this->r2->id, $this->locationOf($free));
        $this->assertPurchaseOrderInvariant();
    }

    public function test_s14_a_bulk_move_rejects_only_the_claimed_asset_and_moves_the_others(): void
    {
        $claimed = $this->claimedAsset();
        $free = $this->freeAsset();
        $item = fn (Asset $asset): array => ['asset_id' => $asset->id, 'to_location_id' => $this->r2->id, 'master_transfer_reason_id' => $this->reason->id, 'expected_location_id' => $this->r1->id];

        $this->asAdmin()->post(route('movements.bulk.store'), ['items' => [$item($claimed), $item($free)]])->assertSessionHasNoErrors();
        $summary = session('inertia.flash_data.bulk_transfer_result');

        $this->assertSame([$free->id], array_column($summary['moved'], 'asset_id'));
        $this->assertSame([[$claimed->id, AssetTransferException::REASON_IN_ACTIVE_PURCHASE_ORDER]], array_map(fn (array $r): array => [$r['asset_id'], $r['reason']], $summary['rejected']));
        $this->assertSame([$this->r1->id, $this->r2->id], [$this->locationOf($claimed), $this->locationOf($free)]);
        $this->assertPurchaseOrderInvariant();
    }

    public function test_s14_a_correction_of_an_earlier_move_is_refused_once_the_asset_is_claimed(): void
    {
        $asset = $this->freeAsset();
        $row = app(AssetMover::class)->move($asset, $this->r2->id, $this->reason->id, $this->r1->id, $this->poUser());
        $this->makeActivePo([$asset]);

        $this->asAdmin()->postJson(route('assets.transfers.cancellation.store', [$asset->id, $row->id]), ['master_transfer_reason_id' => $this->reason->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('transfer')
            ->assertJsonPath('errors.transfer.0', AssetTransferException::messageFor(AssetTransferException::REASON_IN_ACTIVE_PURCHASE_ORDER));
        $this->assertSame($this->r2->id, $this->locationOf($asset));
        $this->assertPurchaseOrderInvariant();
    }

    public function test_s14_lending_is_refused_for_a_claimed_asset_but_returning_an_existing_loan_is_always_allowed(): void
    {
        $claimed = $this->claimedAsset();
        $free = $this->freeAsset();
        $body = ['borrower_id' => $this->borrower->id, 'loan_date' => '2026-10-15', 'planned_return_date' => '2026-10-18'];

        $this->asAdmin()->postJson(route('assets.loans.store', $claimed->id), $body)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('asset')
            ->assertJsonPath('errors.asset.0', AssetLoanException::messageFor(AssetLoanException::REASON_IN_ACTIVE_PURCHASE_ORDER));
        $this->assertFalse((bool) DB::table('assets')->where('id', $claimed->id)->value('is_on_loan'));

        $this->asAdmin()->postJson(route('assets.loans.store', $free->id), $body)->assertRedirect();

        // Dipinjam LEBIH DULU (Draft menerima aset dipinjam, D-2), lalu PO aktif mengklaimnya: kembali tetap boleh (G-86).
        $loaned = $this->freeAsset();
        // Sejak 6.6a Terbit menolak aset yang dipinjam, jadi keadaan ini hanya dicapai lewat probe tanpa pengait.
        $loan = app(AssetLoanRecorder::class)->record($loaned, $this->borrower->id, '2026-10-15', '2026-10-18', null, $this->poUser());
        $this->makeActivePoBypassingIssueGuards([$loaned]);

        $this->asAdmin()->post(route('assets.loans.return.store', [$loaned->id, $loan->id]), ['actual_return_date' => '2026-10-15', 'returned_by_name' => 'Pak Budi'])
            ->assertSessionHasNoErrors();
        $this->assertNotNull(AssetLoan::query()->findOrFail($loan->id)->actual_return_date);
        $this->assertFalse((bool) DB::table('assets')->where('id', $loaned->id)->value('is_on_loan'));
        $this->assertNotNull(DB::table('assets')->where('id', $loaned->id)->value('active_purchase_order_id'), 'Mengembalikan tidak melepas klaim PO.');
        $this->assertPurchaseOrderInvariant();
    }

    public function test_s14_a_grant_request_is_refused_for_a_claimed_asset_and_the_final_ba_is_refused_after_the_claim(): void
    {
        $claimed = $this->claimedAsset();
        $free = $this->freeAsset();

        $this->asAdmin()->postJson(route('assets.grants.store', $claimed->id), ['to_tenant_id' => $this->other->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('asset')
            ->assertJsonPath('errors.asset.0', InterTenantGrantException::messageFor(InterTenantGrantException::REASON_IN_ACTIVE_PURCHASE_ORDER));
        $this->assertSame(0, InterTenantTransfer::query()->withoutGlobalScopes()->count());

        // Ajukan hibah LEBIH DULU (Draft menerima hibah Diajukan, D-2), lalu klaim PO, lalu BA final ditolak.
        // Sejak 6.6a Terbit menolak aset ber-hibah Diajukan, jadi keadaan ini hanya dicapai lewat probe tanpa pengait.
        $grant = app(InterTenantGrantor::class)->request($free, $this->other, $this->poUser());
        $this->makeActivePoBypassingIssueGuards([$free]);

        try {
            app(InterTenantGrantor::class)->closeAtOriginWithUpload($grant, 'BA/001/2026', UploadedFile::fake()->create('ba.pdf', 50, 'application/pdf'), $this->poUser());
            $this->fail('BA final seharusnya ditolak untuk aset dalam PO aktif.');
        } catch (InterTenantGrantException $e) {
            $this->assertSame(InterTenantGrantException::REASON_IN_ACTIVE_PURCHASE_ORDER, $e->reason);
        }

        $this->assertSame('BAIK', DB::table('assets')->join('master_statuses', 'master_statuses.id', '=', 'assets.master_status_id')->where('assets.id', $free->id)->value('master_statuses.code'));
        $this->assertPurchaseOrderInvariant();
    }

    public function test_s14_a_manual_status_change_is_refused_for_a_claimed_asset_while_the_grant_process_is_not_checked(): void
    {
        $claimed = $this->claimedAsset();
        $free = $this->freeAsset();
        $target = $this->statusOf('RUSAK_RINGAN');

        $this->asAdmin()->postJson(route('assets.status.store', $claimed->id), ['status_id' => $target->id, 'note' => 'uji'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status_id')
            ->assertJsonPath('errors.status_id.0', AssetStatusException::messageFor(AssetStatusException::REASON_IN_ACTIVE_PURCHASE_ORDER));
        $this->assertSame('BAIK', MasterStatus::query()->findOrFail(Asset::query()->findOrFail($claimed->id)->master_status_id)->code);

        try {
            app(AssetStatusChanger::class)->changeManually($claimed, $target, $this->poUser(), 'uji');
            $this->fail('Jalur manual seharusnya ditolak.');
        } catch (AssetStatusException $e) {
            $this->assertSame(AssetStatusException::REASON_IN_ACTIVE_PURCHASE_ORDER, $e->reason);
        }

        // Kontrol positif: aset bebas berubah; proses hibah (bukan jalur manual) tidak memeriksa PO.
        $this->asAdmin()->postJson(route('assets.status.store', $free->id), ['status_id' => $target->id, 'note' => 'uji'])->assertRedirect();
        app(AssetStatusChanger::class)->markGrantedInterTenant($claimed, (string) fake()->uuid(), $this->poUser(), 'proses hibah');
        $this->assertSame(MasterStatus::CODE_GRANTED, MasterStatus::query()->findOrFail(Asset::query()->findOrFail($claimed->id)->master_status_id)->code);
    }

    public function test_s14_recording_an_internal_maintenance_is_refused_for_a_claimed_asset_and_nothing_is_written(): void
    {
        $claimed = $this->claimedAsset();
        $free = $this->freeAsset();
        $workType = WorkType::factory()->create(['tenant_id' => $this->tenant->id]);
        $data = ['maintenance_date' => '2026-10-10', 'master_work_type_id' => $workType->id];

        try {
            app(MaintenanceRecorder::class)->record($claimed, $data, null, null, $this->poUser());
            $this->fail('Pencatatan seharusnya ditolak.');
        } catch (MaintenanceRecordException $e) {
            $this->assertSame(MaintenanceRecordException::REASON_IN_ACTIVE_PURCHASE_ORDER, $e->reason);
        }

        $this->asAdmin()->postJson(route('assets.maintenances.store', $claimed->id), $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('asset')
            ->assertJsonPath('errors.asset.0', MaintenanceRecordException::messageFor(MaintenanceRecordException::REASON_IN_ACTIVE_PURCHASE_ORDER));
        $this->assertSame(0, AssetMaintenance::query()->count());

        app(MaintenanceRecorder::class)->record($free, $data, null, null, $this->poUser());
        $this->assertSame(1, AssetMaintenance::query()->count());
        $this->assertPurchaseOrderInvariant();
    }

    public function test_s14_the_schedule_child_items_and_the_asset_record_itself_stay_editable_on_a_claimed_asset(): void
    {
        $claimed = $this->claimedAsset();
        $user = $this->poUser();

        $schedule = app(MaintenanceScheduleEditor::class)->save($claimed, ['interval_type' => 'month', 'interval_value' => 3, 'interval_basis' => 'due', 'next_due_at' => '2026-11-30'], $user);
        $this->assertTrue($schedule->fresh()->is_active);

        $unit = MasterUnit::factory()->create();
        $child = app(ChildItemEditor::class)->create($claimed, ['type' => 'B', 'name' => 'Ban Serep', 'quantity' => 1, 'master_unit_id' => $unit->id], $user);
        $this->assertSame($claimed->id, $child->asset_id);

        $this->assertNotNull(DB::table('assets')->where('id', $claimed->id)->value('active_purchase_order_id'), 'Klaim utuh.');
        $this->assertPurchaseOrderInvariant();
    }

    public function test_s14_editing_the_asset_record_stays_allowed_on_a_claimed_asset(): void
    {
        $claimed = $this->claimedAsset();
        $sent = Asset::query()->findOrFail($claimed->id)->updated_at->toIso8601String();

        app(AssetEditor::class)->update(Asset::query()->findOrFail($claimed->id), ['updated_at' => $sent, 'brand' => 'Merek Sesudah Klaim'], [], $this->poUser());

        $this->assertSame('Merek Sesudah Klaim', Asset::query()->findOrFail($claimed->id)->brand);
        $this->assertNotNull(DB::table('assets')->where('id', $claimed->id)->value('active_purchase_order_id'), 'Edit tidak melepas klaim.');
        $this->assertPurchaseOrderInvariant();
    }

    public function test_s14_a_form_opened_before_the_claim_is_stale_because_the_claim_bumps_updated_at(): void
    {
        $asset = $this->freeAsset();
        $sent = Asset::query()->findOrFail($asset->id)->updated_at->toIso8601String();

        // Klaim menulis baris aset (penanda), jadi `updated_at` naik dan form Edit yang sudah terbuka menjadi basi.
        $this->travel(1)->minute();
        $this->makeActivePo([$asset]);

        try {
            app(AssetEditor::class)->update(Asset::query()->findOrFail($asset->id), ['updated_at' => $sent, 'brand' => 'Dari Form Lama'], [], $this->poUser());
            $this->fail('Form lama seharusnya ditolak sebagai basi.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('updated_at', $e->errors());
        }

        $this->assertNotSame('Dari Form Lama', Asset::query()->findOrFail($asset->id)->brand);
    }

    public function test_s14_cancelling_the_order_lifts_every_prohibition(): void
    {
        $asset = $this->freeAsset();
        $order = $this->makeActivePo([$asset]);
        $this->probe()->move($order, PurchaseOrderStatus::Dibatalkan, $this->poUser(), note: 'batal');

        $this->asAdmin()->postJson(route('assets.transfers.store', $asset->id), $this->moveBody($this->r2->id))->assertRedirect();
        $this->assertSame($this->r2->id, $this->locationOf($asset));
        $this->assertPurchaseOrderInvariant();
        $this->assertInstanceOf(User::class, $this->poUser());
    }
}
