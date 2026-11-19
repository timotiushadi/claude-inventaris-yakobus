<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Enums\VendorWorkPhotoKind;
use App\Exceptions\PurchaseOrderException;
use App\Exceptions\VendorProposalException;
use App\Models\Asset;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderStatusEvent;
use App\Models\User;
use App\Models\VendorStatusProposal;
use App\Models\WorkSession;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\VendorProposals\VendorProposalDecider;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsVendorWork;
use Tests\TestCase;

/**
 * Checkpoint 6.11a TAHAP 1, CL14 sampai CL28 (SQLite) -- Draft Konfirmasi dan Tutup PO: {@see PurchaseOrderLifecycle::issueConfirmation()}
 * (tercatat, nama M&E wajib, isi-sekali, BUKAN transisi: revisi dan event tetap) dan {@see PurchaseOrderLifecycle::close()} /
 * `closeWithUpload()` (Selesai -> Ditutup dengan scan ber-TTD, melepas klaim, menolak otomatis usulan status vendor yang menunggu
 * dengan catatan SISTEM, tidak menyentuh Sesi Kerja maupun Tindak Lanjut lama). Hasil dibaca dari database; berkas dibaca dari disk fake.
 */
class PurchaseOrderConfirmationTest extends TestCase
{
    use BuildsVendorWork, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        $this->fakeVendorPhotoDisk();
        Storage::fake(PurchaseOrderFiles::disk());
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

    private function scan(): UploadedFile
    {
        return UploadedFile::fake()->create('konfirmasi-ttd.pdf', 20, 'application/pdf');
    }

    private function fresh(PurchaseOrder $order): PurchaseOrder
    {
        return PurchaseOrder::query()->findOrFail($order->id);
    }

    private function row(PurchaseOrder $order): object
    {
        return DB::table('purchase_orders')->where('id', $order->id)->first();
    }

    private function issue(PurchaseOrder $order, string $name = 'Budi Santoso', ?User $by = null): PurchaseOrder
    {
        $order = $this->fresh($order);

        return $this->lifecycle()->issueConfirmation($order, $order->revision, $by ?? $this->poUser('inventaris'), $name);
    }

    private function close(PurchaseOrder $order, ?User $by = null): PurchaseOrder
    {
        $order = $this->fresh($order);

        return $this->lifecycle()->closeWithUpload($order, $this->scan(), $order->revision, $by ?? $this->poUser('inventaris'));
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
     * @return list<string>
     */
    private function storedFiles(): array
    {
        return Storage::disk(PurchaseOrderFiles::disk())->allFiles('purchase-orders');
    }

    /**
     * PO Selesai sungguhan lewat penulis vendor: `$count` aset dimulai, `$propose` aset pertama diusulkan (usulan menunggu), semua
     * diselesaikan, sesi dikirim, lalu `complete()` oleh petugas. Belum ada Draft Konfirmasi.
     *
     * @return array{order: PurchaseOrder, session: WorkSession, assets: list<string>, proposals: list<VendorStatusProposal>}
     */
    private function selesaiWorld(int $count = 2, int $propose = 0): array
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld($count);
        $proposals = [];

        foreach ($assets as $i => $number) {
            $this->startAsset($session, $number);

            if ($i < $propose) {
                $proposals[] = $this->recorder()->propose($session->id, $this->hashOf($session), $number, ['status_id' => $this->statusOf('RUSAK_BERAT')->id, 'note' => 'Catatan vendor'], CarbonImmutable::now('UTC'));
            }

            $this->addPhotoFor($session, $number, VendorWorkPhotoKind::Before);
            $this->addPhotoFor($session, $number, VendorWorkPhotoKind::After);
            $this->finishAsset($session, $number);
        }

        $this->manager()->submit($session, $this->hashOf($session), CarbonImmutable::now('UTC'));
        $order = $this->lifecycle()->complete($this->fresh($order), $this->fresh($order)->revision, $this->poUser('inventaris'));

        return ['order' => $order, 'session' => $session, 'assets' => $assets, 'proposals' => $proposals];
    }

    public function test_cl14_issuing_records_who_and_when_trims_the_name_and_changes_neither_revision_nor_events(): void
    {
        $order = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Selesai);
        $inventaris = $this->poUser('inventaris');
        $before = $this->row($order);
        $events = PurchaseOrderStatusEvent::query()->where('purchase_order_id', $order->id)->count();
        $fresh = $this->fresh($order);
        $statements = [];
        $listening = true;
        DB::listen(function ($query) use (&$statements, &$listening): void {
            if ($listening) {
                $statements[] = $query->sql;
            }
        });

        $this->lifecycle()->issueConfirmation($fresh, (int) $before->revision, $inventaris, '  Budi  ');
        $listening = false;

        $row = $this->row($order);
        $this->assertNotNull($row->confirmation_issued_at);
        $this->assertEqualsWithDelta(CarbonImmutable::now('UTC')->getTimestamp(), CarbonImmutable::parse($row->confirmation_issued_at, 'UTC')->getTimestamp(), 5);
        $this->assertSame($inventaris->id, $row->confirmation_issued_by);
        $this->assertSame('Budi', $row->confirmation_me_name);
        $this->assertNull($row->confirmation_scan_path);
        $this->assertSame($before->revision, $row->revision, 'Revisi TIDAK naik (bukan transisi).');
        $this->assertSame('selesai', $row->status);
        $this->assertSame($events, PurchaseOrderStatusEvent::query()->where('purchase_order_id', $order->id)->count(), 'Tanpa event.');

        $this->assertCount(2, $statements, 'Hanya dua pernyataan: kunci PO, lalu UPDATE PO.');
        $this->assertStringContainsString('from "purchase_orders"', $statements[0]);
        $this->assertStringStartsWith('update "purchase_orders"', $statements[1]);
    }

    public function test_cl15_only_a_completed_order_can_receive_a_confirmation_draft(): void
    {
        $cancelled = $this->lifecycle()->cancel($this->makeDraft([$this->poAsset()]), 'batal uji', 1, $this->poUser());
        $orders = [
            'draft' => $this->makeDraft([$this->poAsset()]),
            'terbit' => $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Terbit),
            'dalam_pengerjaan' => $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::DalamPengerjaan),
            'ditutup' => $this->makeClosedPo([$this->poAsset()]),
            'dibatalkan' => $cancelled,
        ];

        foreach ($orders as $label => $order) {
            $before = $this->row($order);
            $e = $this->rejection(fn () => $this->lifecycle()->issueConfirmation($this->fresh($order), (int) $before->revision, $this->poUser('inventaris'), 'Budi'));

            $this->assertSame(PurchaseOrderException::REASON_CONFIRMATION_NOT_ALLOWED, $e->reason, $label);
            $this->assertEquals($before, $this->row($order), $label.': baris PO tidak berubah.');
        }
    }

    public function test_cl16_a_second_issue_is_refused_and_keeps_the_first_issuer(): void
    {
        $order = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Selesai);
        $first = $this->poUser('inventaris');
        $this->issue($order, 'Budi', $first);
        $snapshot = $this->row($order);

        $e = $this->rejection(fn () => $this->issue($order, 'Orang Lain', $this->poUser('admin')));

        $this->assertSame(PurchaseOrderException::REASON_CONFIRMATION_ALREADY_ISSUED, $e->reason);
        $this->assertEquals($snapshot, $this->row($order));
        $this->assertSame($first->id, $this->row($order)->confirmation_issued_by);
        $this->assertSame('Budi', $this->row($order)->confirmation_me_name);
    }

    public function test_cl17_the_name_is_required_trimmed_and_limited_to_100_characters_by_character_count(): void
    {
        $order = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Selesai);
        $inventaris = $this->poUser('inventaris');
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        foreach ([['', PurchaseOrderException::REASON_ME_NAME_REQUIRED], ['   ', PurchaseOrderException::REASON_ME_NAME_REQUIRED], [str_repeat('a', 101), PurchaseOrderException::REASON_ME_NAME_TOO_LONG]] as [$name, $reason]) {
            $queries = 0;
            $e = $this->rejection(fn () => $this->lifecycle()->issueConfirmation($order, $order->revision, $inventaris, $name));

            $this->assertSame($reason, $e->reason);
            $this->assertSame(0, $queries, 'Penolakan nama murni: nol kueri.');
        }

        $this->assertNull($this->row($order)->confirmation_issued_at);

        $multibyte = str_repeat('é', 100);
        $this->assertSame(200, strlen($multibyte));
        $this->issue($order, $multibyte);
        $this->assertSame($multibyte, $this->row($order)->confirmation_me_name, 'Seratus karakter multibita lolos.');
    }

    public function test_cl18_the_confirmation_columns_are_guarded_and_fill_once(): void
    {
        $order = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Selesai);

        foreach (PurchaseOrder::CONFIRMATION_COLUMNS as $column) {
            $model = $this->fresh($order);
            $model->{$column} = $column === 'confirmation_issued_at' ? now() : ($column === 'confirmation_issued_by' ? $this->poUser()->id : 'x');

            try {
                $model->save();
                $this->fail("Menulis {$column} di luar unlocking() harus ditolak.");
            } catch (PurchaseOrderException $e) {
                $this->assertNull($e->reason);
                $this->assertStringContainsString($column, $e->getMessage());
            }
        }

        $this->assertNull($this->row($order)->confirmation_me_name);
        $this->issue($order, 'Budi');

        try {
            PurchaseOrder::unlocking(['confirmation_me_name'], function () use ($order): void {
                $model = $this->fresh($order);
                $model->confirmation_me_name = 'Diganti';
                $model->save();
            });
            $this->fail('Mengganti kolom yang sudah terisi, juga di dalam unlocking(), harus ditolak.');
        } catch (PurchaseOrderException $e) {
            $this->assertStringContainsString('confirmation_me_name', $e->getMessage());
        }

        $this->assertSame('Budi', $this->row($order)->confirmation_me_name);
    }

    public function test_cl19_closing_stores_the_signed_scan_releases_the_claims_and_writes_one_event(): void
    {
        $asset = $this->poAsset();
        $order = $this->makeActivePo([$asset], PurchaseOrderStatus::Selesai);
        $this->issue($order);
        $before = $this->row($order);
        $events = PurchaseOrderStatusEvent::query()->where('purchase_order_id', $order->id)->count();
        $closer = $this->poUser('admin');

        $this->close($order, $closer);

        $row = $this->row($order);
        $this->assertSame('ditutup', $row->status);
        $this->assertSame($before->revision + 1, (int) $row->revision);
        $this->assertStringStartsWith("purchase-orders/{$this->tenant->id}/{$order->id}/confirmation/", (string) $row->confirmation_scan_path);
        $this->assertTrue(Storage::disk(PurchaseOrderFiles::disk())->exists($row->confirmation_scan_path));
        $this->assertSame($events + 1, PurchaseOrderStatusEvent::query()->where('purchase_order_id', $order->id)->count());
        $event = PurchaseOrderStatusEvent::query()->where('purchase_order_id', $order->id)->where('to_status', 'ditutup')->sole();
        $this->assertSame([PurchaseOrderStatus::Selesai, PurchaseOrderStatus::Ditutup, $closer->id, null], [$event->from_status, $event->to_status, $event->actor_user_id, $event->note]);
        $this->assertSame(0, DB::table('purchase_order_items')->where('purchase_order_id', $order->id)->whereNotNull('active_asset_id')->count(), 'Klaim baris dilepas.');
        $this->assertNull(DB::table('assets')->where('id', $asset->id)->value('active_purchase_order_id'), 'Penanda aset dilepas.');
        $this->assertSame(1, DB::table('purchase_order_items')->where('purchase_order_id', $order->id)->count(), 'Baris tetap ada sebagai catatan.');
        $this->assertCount(1, $this->storedFiles());
        $this->assertPurchaseOrderInvariant();
    }

    public function test_cl20_closing_rejects_the_pending_proposals_automatically_with_the_system_note(): void
    {
        ['order' => $order, 'proposals' => $proposals] = $this->selesaiWorld(3, 3);
        $decided = $this->poUser('inventaris');
        app(VendorProposalDecider::class)->reject($proposals[2]->fresh(), $decided, 'Ditolak manual');
        $this->assertSame(2, DB::table('vendor_status_proposals')->where('decision', 'menunggu')->count(), 'Prasyarat: dua usulan menunggu.');
        $followUps = DB::table('follow_up_items')->count();
        $order = $this->issue($order);
        $closer = $this->poUser('admin');

        $this->close($order, $closer);

        $note = __('ui.purchase_order.closing.auto_reject_note', ['po' => $order->po_number]);
        $this->assertStringContainsString($order->po_number, $note);

        foreach ([$proposals[0], $proposals[1]] as $proposal) {
            $row = DB::table('vendor_status_proposals')->where('id', $proposal->id)->first();
            $this->assertSame('ditolak', $row->decision);
            $this->assertSame('po_ditutup', $row->auto_rejection);
            $this->assertSame($closer->id, $row->decided_by);
            $this->assertSame($note, $row->decision_note);
            $this->assertNull($row->pending_asset_id);
        }

        $this->assertSame($followUps + 2, DB::table('follow_up_items')->count());
        $this->assertSame(2, DB::table('follow_up_items')->whereIn('vendor_status_proposal_id', [$proposals[0]->id, $proposals[1]->id])->where('status', 'terbuka')->count());
        $manual = DB::table('vendor_status_proposals')->where('id', $proposals[2]->id)->first();
        $this->assertSame([$decided->id, 'Ditolak manual', null], [$manual->decided_by, $manual->decision_note, $manual->auto_rejection], 'Usulan yang sudah final tidak berubah.');
        $this->assertNull(DB::table('purchase_order_status_events')->where('purchase_order_id', $order->id)->where('to_status', 'ditutup')->value('note'), 'Catatan sistem ada di usulan, bukan di event Ditutup.');
    }

    public function test_cl21_closing_without_an_issued_confirmation_is_refused_and_the_upload_is_removed(): void
    {
        $order = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Selesai);
        $before = $this->row($order);

        $e = $this->rejection(fn () => $this->close($order));

        $this->assertSame(PurchaseOrderException::REASON_CONFIRMATION_NOT_ISSUED, $e->reason);
        $this->assertEquals($before, $this->row($order));
        $this->assertSame([], $this->storedFiles(), 'Berkas unggahan dibuang.');

        // Kontrol positif: sesudah diterbitkan, Tutup berhasil.
        $this->issue($order);
        $this->close($order);
        $this->assertSame('ditutup', $this->row($order)->status);
    }

    public function test_cl22_closing_from_another_status_or_with_a_stale_revision_is_refused_and_the_upload_is_removed(): void
    {
        $inProgress = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::DalamPengerjaan);
        $e = $this->rejection(fn () => $this->close($inProgress));
        $this->assertSame(PurchaseOrderException::REASON_TRANSITION_NOT_ALLOWED, $e->reason);
        $this->assertSame([], $this->storedFiles());

        $order = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Selesai);
        $this->issue($order);
        $revision = (int) $this->row($order)->revision;
        $e = $this->rejection(fn () => $this->lifecycle()->closeWithUpload($this->fresh($order), $this->scan(), $revision - 1, $this->poUser('inventaris')));
        $this->assertSame(PurchaseOrderException::REASON_STALE_REVISION, $e->reason);
        $this->assertSame([], $this->storedFiles());
        $this->assertSame('selesai', $this->row($order)->status);
    }

    public function test_cl23_a_scan_path_that_is_not_a_confirmation_path_of_this_order_is_refused_before_any_transaction(): void
    {
        $order = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Selesai);
        $other = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Selesai);
        $this->issue($order);
        $disk = Storage::disk(PurchaseOrderFiles::disk());
        $foreign = "purchase-orders/{$this->tenant->id}/{$other->id}/confirmation/".Str::uuid7().'.pdf';
        $signedKind = "purchase-orders/{$this->tenant->id}/{$order->id}-".Str::uuid7().'-signed.pdf';
        $missing = "purchase-orders/{$this->tenant->id}/{$order->id}/confirmation/".Str::uuid7().'.pdf';
        $disk->put($foreign, 'x');
        $disk->put($signedKind, 'x');
        $begins = 0;
        Event::listen(TransactionBeginning::class, function () use (&$begins): void {
            $begins++;
        });

        foreach (['foreign' => $foreign, 'signed' => $signedKind, 'missing' => $missing] as $label => $path) {
            $e = $this->rejection(fn () => $this->lifecycle()->close($this->fresh($order), $path, (int) $this->row($order)->revision, $this->poUser('inventaris')));

            $this->assertSame(PurchaseOrderException::REASON_CONFIRMATION_SCAN_INVALID, $e->reason, $label);
        }

        $this->assertSame(0, $begins, 'Ditolak sebelum transaksi dibuka.');
        $this->assertSame('selesai', $this->row($order)->status);

        // Kontrol positif: jalur Konfirmasi milik PO ini yang berkasnya ada diterima.
        $valid = "purchase-orders/{$this->tenant->id}/{$order->id}/confirmation/".Str::uuid7().'.pdf';
        $disk->put($valid, 'x');
        $this->lifecycle()->close($this->fresh($order), $valid, (int) $this->row($order)->revision, $this->poUser('inventaris'));
        $this->assertSame([$valid, 'ditutup'], [$this->row($order)->confirmation_scan_path, $this->row($order)->status]);
    }

    public function test_cl24_closing_does_not_touch_a_work_session_that_is_past_its_limit(): void
    {
        $order = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Selesai);
        $expired = WorkSession::factory()->expired(61)->create(['purchase_order_id' => $order->id]);
        $before = DB::table('work_sessions')->where('id', $expired->id)->first();
        $sessionEvents = DB::table('work_session_events')->count();
        $this->issue($order);

        $this->close($order);

        $this->assertSame('ditutup', $this->row($order)->status);
        $this->assertEquals($before, DB::table('work_sessions')->where('id', $expired->id)->first(), 'Sesi tidak disentuh (Ditutup bukan Batal).');
        $this->assertNull(DB::table('work_sessions')->where('id', $expired->id)->value('closed_reason'));
        $this->assertSame($sessionEvents, DB::table('work_session_events')->count());
    }

    public function test_cl25_an_older_open_follow_up_stays_open_after_closing(): void
    {
        ['order' => $order, 'proposals' => $proposals] = $this->selesaiWorld(1, 1);
        app(VendorProposalDecider::class)->approve($proposals[0]->fresh(), $this->poUser('inventaris'), 'Disetujui');
        $followUp = DB::table('follow_up_items')->where('vendor_status_proposal_id', $proposals[0]->id)->sole();
        $this->assertSame('terbuka', $followUp->status);
        $this->issue($order);

        $this->close($order);

        $this->assertEquals($followUp, DB::table('follow_up_items')->where('id', $followUp->id)->first(), 'Ditutup tidak menutup Tindak Lanjut (BR-45).');
        $this->assertSame(1, DB::table('follow_up_items')->count());
    }

    public function test_cl26_the_system_note_names_the_order_and_never_exceeds_the_decision_note_limit(): void
    {
        $order = new PurchaseOrder(['po_number' => 'SY/PO/R/0001/2026-PANJANG12345']);
        $this->assertSame(30, strlen($order->po_number));

        $note = PurchaseOrderLifecycle::closingAutoRejectNote($order);
        $this->assertStringContainsString('SY/PO/R/0001/2026-PANJANG12345', $note);
        $this->assertLessThanOrEqual(VendorProposalDecider::NOTE_MAX, mb_strlen($note));

        $absurd = new PurchaseOrder(['po_number' => str_repeat('N', 2000)]);
        $this->assertLessThanOrEqual(VendorProposalDecider::NOTE_MAX, mb_strlen(PurchaseOrderLifecycle::closingAutoRejectNote($absurd)));
    }

    public function test_cl27_after_closing_an_old_proposal_can_no_longer_be_decided(): void
    {
        ['order' => $order, 'proposals' => $proposals] = $this->selesaiWorld(1, 1);
        $this->issue($order);
        $this->close($order);

        try {
            app(VendorProposalDecider::class)->approve($proposals[0]->fresh(), $this->poUser('inventaris'), 'Terlambat');
            $this->fail('Usulan yang ditolak otomatis tidak boleh disetujui lagi.');
        } catch (VendorProposalException $e) {
            $this->assertSame(VendorProposalException::REASON_ALREADY_DECIDED, $e->reason);
        }

        $this->assertSame('ditolak', DB::table('vendor_status_proposals')->where('id', $proposals[0]->id)->value('decision'));
    }

    public function test_cl28_after_closing_the_same_asset_can_enter_a_new_order(): void
    {
        ['order' => $order, 'assets' => $numbers] = $this->selesaiWorld(1, 0);
        $asset = Asset::query()->where('asset_number', $numbers[0])->firstOrFail();
        $this->issue($order);
        $this->close($order);
        $this->assertNull(DB::table('assets')->where('id', $asset->id)->value('active_purchase_order_id'));

        $draft = $this->makeDraft([$asset]);
        $issued = $this->lifecycle()->issueWithUpload($draft, UploadedFile::fake()->create('po-ttd.pdf', 20, 'application/pdf'), $draft->revision, $this->poUser('inventaris'));

        $this->assertSame('terbit', $this->row($issued)->status);
        $this->assertSame($issued->id, DB::table('assets')->where('id', $asset->id)->value('active_purchase_order_id'));
        $this->assertPurchaseOrderInvariant();
    }
}
