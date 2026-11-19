<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Enums\VendorWorkPhotoKind;
use App\Enums\WorkSessionCloseReason;
use App\Exceptions\AssetTransferException;
use App\Exceptions\PurchaseOrderException;
use App\Models\Asset;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderStatusEvent;
use App\Models\VendorWorkPhoto;
use App\Models\WorkSession;
use App\Support\Assets\AssetMover;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\Tenancy\TenantContext;
use App\Support\VendorProposals\VendorProposalDecider;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Concerns\BuildsVendorWork;
use Tests\TestCase;

/**
 * Checkpoint 6.11a TAHAP 1, CL1 sampai CL13, CL29, CL30 (SQLite) -- pintu Selesai: {@see PurchaseOrderLifecycle::complete()}
 * (petugas, tombol cadangan) dan {@see PurchaseOrderLifecycle::completeAfterSubmission()} (sistem, sesudah Kirim vendor). Selesai
 * menuntut crosscheck lolos (BR-46) dan tidak ada Sesi Kerja terbuka (DA-6.11-1); Selesai tidak melepas klaim aset (G-192).
 * Data kerja vendor dibuat lewat PABRIK (`finishVendorWorkForTest`, `workRowForTest`), kecuali CL10-CL12 dan CL30 yang memakai
 * penulis sungguhan (Kirim vendor). Hasil dibaca dari database (bukan dari model yang dikembalikan).
 */
class PurchaseOrderCompletionTest extends TestCase
{
    use BuildsVendorWork, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        $this->fakeVendorPhotoDisk();
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    private function lifecycle(): PurchaseOrderLifecycle
    {
        return app(PurchaseOrderLifecycle::class);
    }

    private function inProgress(int $assets = 2): PurchaseOrder
    {
        return $this->makeActivePo(array_map(fn (): object => $this->poAsset(), range(1, $assets)), PurchaseOrderStatus::DalamPengerjaan);
    }

    /**
     * @return Collection<int, PurchaseOrderItem>
     */
    private function rows(PurchaseOrder $order): Collection
    {
        return PurchaseOrderItem::query()->where('purchase_order_id', $order->id)->orderBy('id')->get();
    }

    private function closedSession(PurchaseOrder $order): WorkSession
    {
        return WorkSession::factory()->closed(WorkSessionCloseReason::Petugas)->create(['purchase_order_id' => $order->id]);
    }

    /**
     * @return array{status: string, revision: int, events: int}
     */
    private function state(PurchaseOrder $order): array
    {
        $row = DB::table('purchase_orders')->where('id', $order->id)->first();

        return [
            'status' => $row->status,
            'revision' => (int) $row->revision,
            'events' => PurchaseOrderStatusEvent::query()->where('purchase_order_id', $order->id)->count(),
        ];
    }

    private function rejection(callable $call): PurchaseOrderException
    {
        try {
            $call();
        } catch (PurchaseOrderException $e) {
            return $e;
        }

        $this->fail('PurchaseOrderException diharapkan, tetapi tidak dilempar.');
    }

    /**
     * Penolakan bisnis: alasan benar DAN status, revisi, serta jumlah event tidak berubah.
     */
    private function assertCompletionRefused(PurchaseOrder $order, string $reason, ?callable $call = null): void
    {
        $before = $this->state($order);
        $e = $this->rejection($call ?? fn () => $this->lifecycle()->complete(PurchaseOrder::query()->findOrFail($order->id), $before['revision'], $this->poUser('inventaris')));

        $this->assertSame($reason, $e->reason);
        $this->assertSame($before, $this->state($order), 'Penolakan tidak menulis apa pun.');
    }

    public function test_cl1_a_finished_order_is_completed_with_one_event_and_the_claims_stay(): void
    {
        $a = $this->poAsset();
        $b = $this->poAsset();
        $order = $this->makeActivePo([$a, $b], PurchaseOrderStatus::DalamPengerjaan);
        $this->finishVendorWorkForTest($order);
        $inventaris = $this->poUser('inventaris');
        $before = $this->state($order);

        $this->lifecycle()->complete(PurchaseOrder::query()->findOrFail($order->id), $before['revision'], $inventaris);

        $row = DB::table('purchase_orders')->where('id', $order->id)->first();
        $this->assertSame('selesai', $row->status);
        $this->assertSame($before['revision'] + 1, (int) $row->revision);
        $this->assertSame($inventaris->id, $row->updated_by);
        $this->assertSame($before['events'] + 1, PurchaseOrderStatusEvent::query()->where('purchase_order_id', $order->id)->count(), 'Tepat satu event baru.');
        $event = PurchaseOrderStatusEvent::query()->where('purchase_order_id', $order->id)->where('to_status', 'selesai')->sole();
        $this->assertSame([PurchaseOrderStatus::DalamPengerjaan, PurchaseOrderStatus::Selesai, $inventaris->id, null, null], [$event->from_status, $event->to_status, $event->actor_user_id, $event->work_session_id, $event->note]);
        $this->assertSame(2, DB::table('purchase_order_items')->where('purchase_order_id', $order->id)->whereColumn('active_asset_id', 'asset_id')->count(), 'Klaim baris tidak disentuh.');
        $this->assertSame([$order->id, $order->id], [DB::table('assets')->where('id', $a->id)->value('active_purchase_order_id'), DB::table('assets')->where('id', $b->id)->value('active_purchase_order_id')]);
        $this->assertPurchaseOrderInvariant();
    }

    public function test_cl2_an_asset_that_was_never_started_blocks_completion(): void
    {
        $order = $this->inProgress();
        $session = $this->closedSession($order);
        $this->workRowForTest($session, $this->rows($order)->first());

        $this->assertCompletionRefused($order, PurchaseOrderException::REASON_CROSSCHECK_NOT_PASSED);
    }

    public function test_cl3_an_asset_that_is_in_progress_blocks_completion(): void
    {
        $order = $this->inProgress();
        $session = $this->closedSession($order);
        [$first, $second] = $this->rows($order)->all();
        $this->workRowForTest($session, $first);
        $this->workRowForTest($session, $second, finished: false);

        $this->assertCompletionRefused($order, PurchaseOrderException::REASON_CROSSCHECK_NOT_PASSED);
    }

    public function test_cl4_a_finished_row_without_an_after_photo_blocks_completion(): void
    {
        $order = $this->inProgress();
        $session = $this->closedSession($order);
        [$first, $second] = $this->rows($order)->all();
        $this->workRowForTest($session, $first);
        $this->workRowForTest($session, $second, after: 0);

        $this->assertCompletionRefused($order, PurchaseOrderException::REASON_CROSSCHECK_NOT_PASSED);

        // Kontrol positif: foto sesudah ditambahkan -> Selesai berhasil (penolakan tadi memang karena foto).
        $work = DB::table('vendor_work_items')->where('purchase_order_item_id', $second->id)->first();
        VendorWorkPhoto::factory()->create(['vendor_work_item_id' => $work->id, 'kind' => VendorWorkPhotoKind::After]);
        $this->lifecycle()->complete(PurchaseOrder::query()->findOrFail($order->id), $this->state($order)['revision'], $this->poUser('inventaris'));
        $this->assertSame('selesai', $this->state($order)['status']);
    }

    public function test_cl5_an_unrepairable_asset_still_counts_as_finished(): void
    {
        $order = $this->inProgress();
        $session = $this->closedSession($order);
        [$first, $second] = $this->rows($order)->all();
        $this->workRowForTest($session, $first, unrepairable: true);
        $this->workRowForTest($session, $second);
        $this->assertSame(1, DB::table('vendor_work_items')->where('purchase_order_id', $order->id)->where('is_unrepairable', true)->count(), 'Prasyarat: satu baris tidak dapat diperbaiki.');

        $this->lifecycle()->complete(PurchaseOrder::query()->findOrFail($order->id), $this->state($order)['revision'], $this->poUser('inventaris'));

        $this->assertSame('selesai', $this->state($order)['status']);
    }

    public function test_cl6_an_open_work_session_blocks_completion_even_when_the_crosscheck_passes(): void
    {
        $order = $this->inProgress();
        $this->finishVendorWorkForTest($order);
        $open = WorkSession::factory()->create(['purchase_order_id' => $order->id]);

        $this->assertCompletionRefused($order, PurchaseOrderException::REASON_OPEN_SESSION);

        // Kontrol positif: sesi ditutup petugas -> Selesai berhasil.
        $this->manager()->close($open, $this->poUser('inventaris'), CarbonImmutable::now('UTC'));
        $this->lifecycle()->complete(PurchaseOrder::query()->findOrFail($order->id), $this->state($order)['revision'], $this->poUser('inventaris'));
        $this->assertSame('selesai', $this->state($order)['status']);
    }

    public function test_cl7_a_session_past_its_limit_but_not_yet_closed_does_not_block_completion(): void
    {
        $order = $this->inProgress();
        $this->finishVendorWorkForTest($order);
        $expired = WorkSession::factory()->expired(61)->create(['purchase_order_id' => $order->id]);
        $this->assertNull(DB::table('work_sessions')->where('id', $expired->id)->value('closed_at'), 'Prasyarat: closed_at kosong.');
        $this->assertSame($order->id, DB::table('work_sessions')->where('id', $expired->id)->value('open_purchase_order_id'), 'Prasyarat: slot masih terisi.');

        $this->lifecycle()->complete(PurchaseOrder::query()->findOrFail($order->id), $this->state($order)['revision'], $this->poUser('inventaris'));

        $this->assertSame('selesai', $this->state($order)['status']);
    }

    public function test_cl8_only_dalam_pengerjaan_can_be_completed(): void
    {
        $terbit = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Terbit);
        $selesai = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Selesai);
        $ditutup = $this->makeClosedPo([$this->poAsset()]);

        foreach (['terbit' => $terbit, 'selesai' => $selesai, 'ditutup' => $ditutup] as $label => $order) {
            $this->assertCompletionRefused($order, PurchaseOrderException::REASON_TRANSITION_NOT_ALLOWED);
            $this->assertSame($label, $this->state($order)['status']);
        }
    }

    public function test_cl9_a_stale_revision_is_refused_without_writing(): void
    {
        $order = $this->inProgress();
        $this->finishVendorWorkForTest($order);
        $revision = $this->state($order)['revision'];

        $this->assertCompletionRefused($order, PurchaseOrderException::REASON_STALE_REVISION, fn () => $this->lifecycle()->complete(PurchaseOrder::query()->findOrFail($order->id), $revision - 1, $this->poUser('inventaris')));
    }

    /**
     * Dunia vendor sungguhan: PO dengan `$count` aset, semua diselesaikan lewat penulis resmi di satu sesi lalu dikirim.
     *
     * @return array{order: PurchaseOrder, session: WorkSession, assets: list<string>}
     */
    private function submittedWorld(int $count, int $finish): array
    {
        $world = $this->vendorWorld($count);

        foreach (array_slice($world['assets'], 0, $finish) as $number) {
            $this->completeAsset($world['session'], $number);
        }

        $this->manager()->submit($world['session'], $this->hashOf($world['session']), CarbonImmutable::now('UTC'));

        return $world;
    }

    public function test_cl10_the_system_completes_the_order_after_a_passing_submission_with_the_session_as_actor(): void
    {
        ['order' => $order, 'session' => $session] = $this->submittedWorld(2, 2);
        $before = $this->state($order);
        $this->assertSame('dalam_pengerjaan', $before['status']);
        $this->assertSame('dikirim', DB::table('work_sessions')->where('id', $session->id)->value('closed_reason'), 'Prasyarat: sesi tertutup dikirim.');

        $done = $this->lifecycle()->completeAfterSubmission(PurchaseOrder::query()->findOrFail($order->id), $session->id);

        $this->assertTrue($done);
        $row = DB::table('purchase_orders')->where('id', $order->id)->first();
        $this->assertSame('selesai', $row->status);
        $this->assertSame($before['revision'] + 1, (int) $row->revision);
        $this->assertNull($row->updated_by);
        $this->assertSame($before['events'] + 1, PurchaseOrderStatusEvent::query()->where('purchase_order_id', $order->id)->count());
        $event = PurchaseOrderStatusEvent::query()->where('purchase_order_id', $order->id)->where('to_status', 'selesai')->sole();
        $this->assertNull($event->actor_user_id);
        $this->assertSame($session->id, $event->work_session_id);
        $this->assertPurchaseOrderInvariant();
    }

    public function test_cl11_a_submission_with_an_unstarted_asset_returns_false_without_an_exception_or_an_event(): void
    {
        ['order' => $order, 'session' => $session] = $this->submittedWorld(2, 1);
        $before = $this->state($order);

        $done = $this->lifecycle()->completeAfterSubmission(PurchaseOrder::query()->findOrFail($order->id), $session->id);

        $this->assertFalse($done);
        $this->assertSame($before, $this->state($order));
        $this->assertSame('dalam_pengerjaan', $before['status']);
    }

    public function test_cl12_a_session_that_is_not_a_submitted_session_of_this_order_is_a_logic_error(): void
    {
        // Sesi ditutup petugas (bukan dikirim).
        $world = $this->vendorWorld(1);
        $this->completeAsset($world['session'], $world['assets'][0]);
        $this->manager()->close($world['session'], $this->poUser('inventaris'), CarbonImmutable::now('UTC'));
        $before = $this->state($world['order']);

        try {
            $this->lifecycle()->completeAfterSubmission(PurchaseOrder::query()->findOrFail($world['order']->id), $world['session']->id);
            $this->fail('LogicException diharapkan untuk sesi yang ditutup petugas.');
        } catch (LogicException) {
            $this->assertSame($before, $this->state($world['order']));
        }

        // Sesi dikirim milik PO LAIN.
        $other = $this->submittedWorld(1, 1);
        $before = $this->state($world['order']);

        try {
            $this->lifecycle()->completeAfterSubmission(PurchaseOrder::query()->findOrFail($world['order']->id), $other['session']->id);
            $this->fail('LogicException diharapkan untuk sesi milik PO lain.');
        } catch (LogicException) {
            $this->assertSame($before, $this->state($world['order']));
        }

        // Kontrol positif: sesi dikirim milik PO ini diterima.
        $own = $this->submittedWorld(1, 1);
        $this->assertTrue($this->lifecycle()->completeAfterSubmission(PurchaseOrder::query()->findOrFail($own['order']->id), $own['session']->id));
    }

    public function test_cl13_a_tenant_context_other_than_the_order_tenant_is_a_logic_error_without_writing(): void
    {
        ['order' => $order, 'session' => $session] = $this->submittedWorld(1, 1);
        $before = $this->state($order);
        $fresh = PurchaseOrder::query()->findOrFail($order->id);
        app(TenantContext::class)->set($this->other, remember: false);

        try {
            $this->lifecycle()->completeAfterSubmission($fresh, $session->id);
            $this->fail('LogicException diharapkan di konteks tenant lain.');
        } catch (LogicException) {
            // diharapkan
        }

        app(TenantContext::class)->set($this->tenant, remember: false);
        $this->assertSame($before, $this->state($order));
    }

    public function test_cl29_a_completed_order_still_locks_its_assets_until_it_is_closed(): void
    {
        $asset = $this->poAsset();
        $order = $this->makeActivePo([$asset], PurchaseOrderStatus::Selesai);
        $this->assertSame('selesai', $this->state($order)['status']);

        $reason = app(AssetMover::class)->blockingReason(Asset::query()->findOrFail($asset->id));

        $this->assertSame(AssetTransferException::REASON_IN_ACTIVE_PURCHASE_ORDER, $reason, 'PO Selesai tetap aktif (G-192).');
    }

    public function test_cl30_a_pending_proposal_on_a_completed_order_stays_decidable_and_yields_one_follow_up(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(1);
        $this->startAsset($session, $assets[0]);
        $proposal = $this->recorder()->propose($session->id, $this->hashOf($session), $assets[0], ['status_id' => $this->statusOf('RUSAK_BERAT')->id, 'note' => 'Catatan vendor'], CarbonImmutable::now('UTC'));
        $this->addPhotoFor($session, $assets[0], VendorWorkPhotoKind::Before);
        $this->addPhotoFor($session, $assets[0], VendorWorkPhotoKind::After);
        $this->finishAsset($session, $assets[0]);
        $this->manager()->submit($session, $this->hashOf($session), CarbonImmutable::now('UTC'));

        $this->lifecycle()->complete(PurchaseOrder::query()->findOrFail($order->id), $this->state($order)['revision'], $this->poUser('inventaris'));
        $this->assertSame('selesai', $this->state($order)['status']);
        $this->assertSame('menunggu', DB::table('vendor_status_proposals')->where('id', $proposal->id)->value('decision'), 'Selesai tidak menolak usulan menunggu.');

        app(VendorProposalDecider::class)->approve($proposal->fresh(), $this->poUser('inventaris'), 'Disetujui');

        $this->assertSame('disetujui', DB::table('vendor_status_proposals')->where('id', $proposal->id)->value('decision'));
        $this->assertSame($this->statusOf('RUSAK_BERAT')->id, DB::table('assets')->where('asset_number', $assets[0])->value('master_status_id'));
        $this->assertSame(1, DB::table('follow_up_items')->where('vendor_status_proposal_id', $proposal->id)->count());
    }
}
