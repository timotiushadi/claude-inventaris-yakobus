<?php

namespace Tests\Feature\PurchaseOrders;

use App\Contracts\PurchaseOrders\WorkSessionTerminator;
use App\Enums\PurchaseOrderStatus;
use App\Exceptions\AssetLoanException;
use App\Exceptions\PurchaseOrderException;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\Borrower;
use App\Models\MasterStatus;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderStatusEvent;
use App\Models\User;
use App\Support\Assets\AssetLoanRecorder;
use App\Support\Assets\AssetLoanReturner;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\Tenancy\TenantContext;
use App\Support\Transfers\InterTenantGrantor;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\TestCase;

/**
 * Checkpoint 6.6a, D4 sampai D16, D27, D31 sampai D34 -- pintu publik `PurchaseOrderLifecycle::issue/issueWithUpload/cancel`
 * (SQLite): Terbit menulis status, revisi, jalur berkas ber-TTD, klaim baris dan penanda aset, serta tepat satu event;
 * validasi bisnis Terbit (status milik proses, dipinjam termasuk keadaan macet, hibah berjalan, Mitra) ditegakkan DI INTI
 * tanpa klaim sebagian dan menyebut nomor aset; Batal memerlukan alasan, melepas klaim, dan memanggil penutup Sesi Kerja
 * satu kali; berkas yang diunggah dibuang pada setiap penolakan. Tiap penolakan memakai kontrol positif (keadaan diperbaiki
 * lalu Terbit berhasil) supaya tidak lulus palsu karena sebab lain.
 */
class PurchaseOrderIssueCancelTest extends TestCase
{
    use BuildsPurchaseOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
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

    private function signed(): UploadedFile
    {
        return UploadedFile::fake()->create('po-ttd.pdf', 20, 'application/pdf');
    }

    /**
     * @return list<string>
     */
    private function storedFiles(?string $tenantId = null): array
    {
        return Storage::disk(PurchaseOrderFiles::disk())->allFiles('purchase-orders/'.($tenantId ?? $this->tenant->id));
    }

    private function marker(Asset $asset): ?string
    {
        return DB::table('assets')->where('id', $asset->id)->value('active_purchase_order_id');
    }

    private function issue(PurchaseOrder $order, ?User $by = null, ?int $revision = null): PurchaseOrder
    {
        return $this->lifecycle()->issueWithUpload($order, $this->signed(), $revision ?? $order->revision, $by ?? $this->poUser());
    }

    private function rejection(callable $call): PurchaseOrderException
    {
        try {
            $call();
        } catch (PurchaseOrderException $e) {
            return $e;
        }

        $this->fail('PurchaseOrderException diharapkan.');
    }

    /**
     * Draft tetap Draft: tanpa klaim, tanpa event baru, tanpa berkas ber-TTD.
     */
    private function assertStillDraft(PurchaseOrder $draft, int $revision = 1): void
    {
        $fresh = PurchaseOrder::query()->findOrFail($draft->id);
        $this->assertSame([PurchaseOrderStatus::Draft, $revision, null], [$fresh->status, $fresh->revision, $fresh->signed_scan_path]);
        $this->assertSame(0, DB::table('purchase_order_items')->where('purchase_order_id', $draft->id)->whereNotNull('active_asset_id')->count());
        $this->assertSame(1, PurchaseOrderStatusEvent::query()->where('purchase_order_id', $draft->id)->count(), 'Hanya event pembuatan.');
        $this->assertSame(0, DB::table('assets')->whereNotNull('active_purchase_order_id')->count(), 'Tidak ada aset yang terklaim.');
    }

    private function loanOf(Asset $asset): AssetLoan
    {
        $borrower = Borrower::factory()->create(['tenant_id' => $this->tenant->id]);

        return app(AssetLoanRecorder::class)->record($asset, $borrower->id, '2026-10-15', '2026-10-18', null, $this->poUser());
    }

    private function setStatus(Asset $asset, string $statusCode): void
    {
        Asset::unlocking(['master_status_id'], fn () => Asset::query()->findOrFail($asset->id)->forceFill(['master_status_id' => $this->statusOf($statusCode)->id])->save());
    }

    private function setOnLoanFlag(Asset $asset, bool $flag): void
    {
        Asset::unlocking(['is_on_loan'], fn () => Asset::query()->findOrFail($asset->id)->forceFill(['is_on_loan' => $flag])->save());
    }

    public function test_d4_issuing_a_draft_claims_both_assets_writes_one_event_and_keeps_the_offer_and_prices(): void
    {
        $a = $this->poAsset();
        $b = $this->poAsset();
        $actor = $this->poUser('inventaris');
        $draft = $this->poWriter()->create(
            $this->poPayload([$a, $b], ['po_type' => 'insidental', 'problem_description' => 'AC bocor']),
            UploadedFile::fake()->create('penawaran.pdf', 20, 'application/pdf'),
            $this->poUser(),
        );
        $offerPath = $draft->offer_path;
        $this->assertNotNull($offerPath);
        $this->assertCount(1, $this->storedFiles());
        $pricesBefore = $draft->items()->get()->map(fn ($item): array => [$item->asset_id, $item->unit_price, $item->quantity, $item->total_price])->all();
        $this->assertCount(2, $pricesBefore);

        $order = $this->issue($draft, $actor);

        $fresh = PurchaseOrder::query()->findOrFail($draft->id);
        $this->assertSame([PurchaseOrderStatus::Terbit, 2, $actor->id], [$fresh->status, $fresh->revision, $fresh->updated_by]);
        $this->assertSame($order->signed_scan_path, $fresh->signed_scan_path);
        $this->assertTrue(PurchaseOrderFiles::belongsToOrder($fresh->signed_scan_path, $this->tenant->id, $fresh->id));
        $this->assertTrue(Storage::disk(PurchaseOrderFiles::disk())->exists($fresh->signed_scan_path));
        $this->assertSame($offerPath, $fresh->offer_path, 'Berkas penawaran tidak berubah.');
        $this->assertCount(2, $this->storedFiles(), 'Penawaran dan scan ber-TTD.');

        $claimed = DB::table('purchase_order_items')->where('purchase_order_id', $fresh->id)->get(['asset_id', 'active_asset_id']);
        $this->assertSame([$a->id, $b->id], $claimed->pluck('active_asset_id')->sort(SORT_STRING)->values()->all());
        $this->assertSame($pricesBefore, $fresh->items()->get()->map(fn ($item): array => [$item->asset_id, $item->unit_price, $item->quantity, $item->total_price])->all(), 'Harga dan jumlah tidak berubah.');
        $this->assertSame([$fresh->id, $fresh->id], [$this->marker($a), $this->marker($b)]);

        $events = PurchaseOrderStatusEvent::query()->where('purchase_order_id', $fresh->id)->where('to_status', 'terbit')->get();
        $this->assertCount(1, $events);
        $event = $events->first();
        $this->assertSame([PurchaseOrderStatus::Draft, $actor->id, null, $this->tenant->id], [$event->from_status, $event->actor_user_id, $event->note, $event->tenant_id]);
        $this->assertPurchaseOrderInvariant();
    }

    public function test_d5_a_stale_revision_changes_nothing_deletes_the_upload_and_a_double_click_fails_the_same_way(): void
    {
        $draft = $this->makeDraft([$this->poAsset(), $this->poAsset()]);

        $this->assertSame(PurchaseOrderException::REASON_STALE_REVISION, $this->rejection(fn () => $this->issue($draft, revision: 7))->reason);
        $this->assertStillDraft($draft);
        $this->assertSame([], $this->storedFiles(), 'Berkas yang diunggah harus dibuang.');

        // Klik ganda: yang pertama menang, yang kedua (revisi lama) kalah dan berkasnya dibuang.
        $issued = $this->issue($draft);
        $this->assertSame(PurchaseOrderStatus::Terbit, $issued->status);
        $this->assertCount(1, $this->storedFiles());

        $this->assertSame(PurchaseOrderException::REASON_STALE_REVISION, $this->rejection(fn () => $this->issue($draft, revision: 1))->reason);
        $this->assertCount(1, $this->storedFiles(), 'Hanya berkas pemenang yang tersisa.');
        $this->assertSame(1, PurchaseOrderStatusEvent::query()->where('to_status', 'terbit')->count());
        $this->assertPurchaseOrderInvariant();
    }

    public function test_d6_issuing_an_issued_order_with_the_right_revision_is_transition_not_allowed_and_answered_as_a_conflict(): void
    {
        $order = $this->issue($this->makeDraft([$this->poAsset()]));
        $this->assertSame(2, $order->revision);

        $exception = $this->rejection(fn () => $this->issue($order, revision: 2));
        $this->assertSame(PurchaseOrderException::REASON_TRANSITION_NOT_ALLOWED, $exception->reason);
        $this->assertContains(PurchaseOrderException::REASON_TRANSITION_NOT_ALLOWED, PurchaseOrderException::CONFLICT_REASONS);

        $response = $exception->render(Request::create('/purchase-orders/x/issue', 'POST', server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame(PurchaseOrderException::REASON_TRANSITION_NOT_ALLOWED, json_decode((string) $response->getContent(), true)['reason']);
        $this->assertCount(1, $this->storedFiles(), 'Berkas unggahan yang ditolak dibuang.');
        $this->assertSame(1, PurchaseOrderStatusEvent::query()->where('to_status', 'terbit')->count());
    }

    public function test_d7_a_process_owned_status_refuses_the_whole_order_without_a_partial_claim_and_names_the_asset(): void
    {
        $a = $this->poAsset();
        $b = $this->poAsset();
        $draft = $this->makeDraft([$a, $b]);

        // Aset ke-2 (urutan kunci) dihibahkan lewat penulis resmi: hibah diajukan lalu BA final -> status Dihibahkan.
        $second = collect([$a, $b])->sortBy(fn (Asset $asset): string => strtolower($asset->id))->values()->last();
        $first = collect([$a, $b])->first(fn (Asset $asset): bool => $asset->id !== $second->id);
        $grant = app(InterTenantGrantor::class)->request($second, $this->other, $this->poUser());
        app(InterTenantGrantor::class)->closeAtOriginWithUpload($grant, 'BA/001/2026', UploadedFile::fake()->create('ba.pdf', 50, 'application/pdf'), $this->poUser());
        $this->assertSame('DIHIBAHKAN', MasterStatus::query()->findOrFail(Asset::query()->findOrFail($second->id)->master_status_id)->code);
        $storedBefore = count($this->storedFiles());

        $exception = $this->rejection(fn () => $this->issue($draft));

        $this->assertSame(PurchaseOrderException::REASON_ASSET_LOCKED, $exception->reason);
        $this->assertSame('issue', $exception->field(), 'Penolakan bisnis Terbit dijawab pada kunci galat issue.');
        $this->assertSame('issue', array_key_first($exception->toValidationException()->errors()));
        $this->assertSame($second->asset_number, $exception->assetNumber);
        $this->assertStringContainsString($second->asset_number, $exception->userMessage());
        $this->assertStringContainsString($second->asset_number, $exception->toValidationException()->errors()['issue'][0]);
        $this->assertNull($this->marker($first), 'Aset pertama tidak boleh terklaim sebagian.');
        $this->assertStillDraft($draft);
        $this->assertCount($storedBefore, $this->storedFiles(), 'Berkas ber-TTD dibuang.');
        $this->assertNotSame($exception->userMessage(), PurchaseOrderException::messageFor(PurchaseOrderException::REASON_ASSET_LOCKED), 'Pesan Terbit menyebut nomor aset; teks petunjuk Draft tidak.');
    }

    public function test_d8_a_loaned_asset_refuses_issue_including_the_stuck_state_and_returning_it_lets_issue_succeed(): void
    {
        $a = $this->poAsset();
        $b = $this->poAsset();
        $draft = $this->makeDraft([$a, $b]);
        $loan = $this->loanOf($b);

        $exception = $this->rejection(fn () => $this->issue($draft));
        $this->assertSame(PurchaseOrderException::REASON_ASSET_ON_LOAN, $exception->reason);
        $this->assertSame($b->asset_number, $exception->assetNumber);
        $this->assertSame('issue', $exception->field());
        $this->assertStillDraft($draft);
        $this->assertSame([], $this->storedFiles());

        // Baris peminjaman terbuka saja (penanda `is_on_loan` terlepas) juga menghalangi: dua sumber, satu aturan.
        $this->setOnLoanFlag($b, false);
        $this->assertSame(1, DB::table('asset_loans')->where('asset_id', $b->id)->whereNull('actual_return_date')->count());
        $this->assertSame(PurchaseOrderException::REASON_ASSET_ON_LOAN, $this->rejection(fn () => $this->issue($draft))->reason);
        $this->assertStillDraft($draft);

        // Keadaan macet: penanda `is_on_loan` terisi tetapi tidak ada baris peminjaman terbuka -> tetap menghalangi.
        app(AssetLoanReturner::class)->returnLoan($loan, '2026-10-15', 'Pak Budi', null, $this->poUser());
        $this->assertFalse((bool) DB::table('assets')->where('id', $b->id)->value('is_on_loan'));
        $this->setOnLoanFlag($b, true);
        $this->assertSame(0, DB::table('asset_loans')->where('asset_id', $b->id)->whereNull('actual_return_date')->count());

        $this->assertSame(PurchaseOrderException::REASON_ASSET_ON_LOAN, $this->rejection(fn () => $this->issue($draft))->reason);
        $this->assertStillDraft($draft);

        // Kontrol positif: penanda dilepas -> Terbit berhasil.
        $this->setOnLoanFlag($b, false);
        $this->assertSame(PurchaseOrderStatus::Terbit, $this->issue($draft)->status);
        $this->assertPurchaseOrderInvariant();
    }

    public function test_d9_an_open_grant_refuses_issue_and_cancelling_the_grant_lets_issue_succeed(): void
    {
        $a = $this->poAsset();
        $b = $this->poAsset();
        $draft = $this->makeDraft([$a, $b]);

        // Hibah lewat PENULIS RESMI (bukan state factory).
        $grant = app(InterTenantGrantor::class)->request($b, $this->other, $this->poUser());

        $exception = $this->rejection(fn () => $this->issue($draft));
        $this->assertSame(PurchaseOrderException::REASON_ASSET_GRANT_OPEN, $exception->reason);
        $this->assertSame('issue', $exception->field());
        $this->assertSame($b->asset_number, $exception->assetNumber);
        $this->assertNull($this->marker($a));
        $this->assertStillDraft($draft);
        $this->assertSame([], $this->storedFiles());

        app(InterTenantGrantor::class)->cancel($grant, 'salah tujuan', $this->poUser());

        $this->assertSame(PurchaseOrderStatus::Terbit, $this->issue($draft)->status);
        $this->assertPurchaseOrderInvariant();
    }

    public function test_d10_a_partner_that_is_no_longer_eligible_refuses_issue_for_every_way_of_becoming_ineligible(): void
    {
        $inactive = Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'is_active' => true]);
        $wrongRole = Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'is_active' => true]);
        $removed = Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'is_active' => true]);
        $stillFine = Partner::factory()->create(['role' => Partner::ROLE_BOTH, 'is_active' => true]);
        $drafts = [];

        foreach (['inactive' => $inactive, 'wrongRole' => $wrongRole, 'removed' => $removed, 'stillFine' => $stillFine] as $key => $partner) {
            $drafts[$key] = $this->makeDraft([$this->poAsset()], ['mitra_id' => $partner->id]);
        }

        $inactive->forceFill(['is_active' => false])->save();
        $wrongRole->forceFill(['role' => Partner::ROLE_SUPPLIER])->save();
        // Dibuang lunak lewat SQL: penghapusan lewat model ditolak karena Mitra masih dipakai Draft (BR-09).
        DB::table('partners')->where('id', $removed->id)->update(['deleted_at' => now()]);

        foreach (['inactive', 'wrongRole', 'removed'] as $key) {
            $exception = $this->rejection(fn () => $this->issue($drafts[$key]));
            $this->assertSame(PurchaseOrderException::REASON_MITRA_UNAVAILABLE, $exception->reason, $key);
            $this->assertSame('issue', $exception->field(), $key);
            $this->assertStillDraft($drafts[$key]);
        }

        $this->assertSame([], $this->storedFiles());
        $this->assertSame(PurchaseOrderStatus::Terbit, $this->issue($drafts['stillFine'])->status, 'Kontrol positif: Mitra yang masih layak.');
    }

    public function test_d11_an_asset_in_another_active_order_refuses_issue_as_a_conflict_without_a_partial_claim(): void
    {
        $a = $this->poAsset();
        $b = $this->poAsset();
        $first = $this->makeDraft([$b]);
        $second = $this->makeDraft([$a, $b]);
        $this->issue($first);

        $exception = $this->rejection(fn () => $this->issue($second));

        $this->assertSame(PurchaseOrderException::REASON_ASSET_IN_ACTIVE_PO, $exception->reason);
        $this->assertContains($exception->reason, PurchaseOrderException::CONFLICT_REASONS);
        $this->assertSame($b->asset_number, $exception->assetNumber);
        $this->assertSame('items', $exception->field(), 'Konflik tidak berpindah ke kunci issue.');

        // Teks yang DIRENDER (JSON 409) memuat nomor aset, bukan hanya propertinya (DA-6).
        $response = $exception->render(Request::create('/purchase-orders/x/issue', 'POST', server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(409, $response->getStatusCode());
        $this->assertStringContainsString($b->asset_number, json_decode((string) $response->getContent(), true)['message']);
        $this->assertNull($this->marker($a));
        $this->assertSame($first->id, $this->marker($b));
        $this->assertSame(PurchaseOrderStatus::Draft, PurchaseOrder::query()->findOrFail($second->id)->status);
        $this->assertCount(1, $this->storedFiles(), 'Hanya berkas PO pertama.');
        $this->assertPurchaseOrderInvariant();
    }

    public function test_d12_cancelling_a_draft_records_the_trimmed_reason_and_touches_no_claim_or_file(): void
    {
        $a = $this->poAsset();
        $draft = $this->poWriter()->create(
            $this->poPayload([$a], ['po_type' => 'insidental', 'problem_description' => 'AC bocor']),
            UploadedFile::fake()->create('penawaran.pdf', 20, 'application/pdf'),
            $this->poUser(),
        );
        $actor = $this->poUser('sarpras');

        $order = $this->lifecycle()->cancel($draft, "  salah vendor \n", 1, $actor);

        $fresh = PurchaseOrder::query()->findOrFail($draft->id);
        $this->assertSame([PurchaseOrderStatus::Dibatalkan, 2, $actor->id], [$fresh->status, $fresh->revision, $fresh->updated_by]);
        $this->assertSame($fresh->id, $order->id);
        $this->assertNull($this->marker($a));
        $this->assertSame(0, DB::table('purchase_order_items')->where('purchase_order_id', $fresh->id)->whereNotNull('active_asset_id')->count());
        $event = PurchaseOrderStatusEvent::query()->where('purchase_order_id', $fresh->id)->where('to_status', 'dibatalkan')->sole();
        $this->assertSame(['salah vendor', 'draft', $actor->id], [$event->note, $event->from_status->value, $event->actor_user_id]);
        $this->assertTrue(Storage::disk(PurchaseOrderFiles::disk())->exists($draft->offer_path), 'Berkas penawaran tetap ada.');
        $this->assertCount(1, $this->storedFiles());
        $this->assertPurchaseOrderInvariant();
    }

    public function test_d13_cancelling_an_issued_order_releases_the_claims_and_the_asset_can_be_lent_again(): void
    {
        $a = $this->poAsset();
        $b = $this->poAsset();
        $issued = $this->issue($this->makeDraft([$a, $b]));
        $this->assertSame([$issued->id, $issued->id], [$this->marker($a), $this->marker($b)]);

        // Selama Terbit, aset ditolak untuk dipinjam (kontrol).
        $this->assertSame('in_active_purchase_order', $this->loanRejection($a));

        $this->lifecycle()->cancel($issued, 'diganti PO baru', $issued->revision, $this->poUser());

        $this->assertSame([null, null], [$this->marker($a), $this->marker($b)]);
        $this->assertSame(0, DB::table('purchase_order_items')->where('purchase_order_id', $issued->id)->whereNotNull('active_asset_id')->count());
        $this->assertSame(2, DB::table('purchase_order_items')->where('purchase_order_id', $issued->id)->count(), 'Baris tetap ada sebagai catatan.');
        $this->assertSame(PurchaseOrderStatus::Dibatalkan, PurchaseOrder::query()->findOrFail($issued->id)->status);
        $this->assertNotNull(PurchaseOrder::query()->findOrFail($issued->id)->signed_scan_path, 'Berkas ber-TTD tetap tercatat.');

        // Perilaku, bukan hanya kolom: peminjaman berhasil sesudah pembatalan.
        $loan = $this->loanOf($a);
        $this->assertNotNull($loan->id);
        $this->assertTrue((bool) DB::table('assets')->where('id', $a->id)->value('is_on_loan'));
        $this->assertPurchaseOrderInvariant();
    }

    private function loanRejection(Asset $asset): string
    {
        $borrower = Borrower::factory()->create(['tenant_id' => $this->tenant->id]);

        try {
            app(AssetLoanRecorder::class)->record($asset, $borrower->id, '2026-10-15', '2026-10-18', null, $this->poUser());
        } catch (AssetLoanException $e) {
            return (string) $e->reason;
        }

        $this->fail('Peminjaman aset berklaim seharusnya ditolak.');
    }

    public function test_d14_the_cancel_reason_is_required_and_capped_at_1000_characters_counted_in_characters_not_bytes(): void
    {
        $draft = $this->makeDraft([$this->poAsset()]);
        $user = $this->poUser();

        foreach (['', '   ', "\n\t "] as $blank) {
            $exception = $this->rejection(fn () => $this->lifecycle()->cancel($draft, $blank, 1, $user));
            $this->assertSame(PurchaseOrderException::REASON_CANCEL_REASON_REQUIRED, $exception->reason);
            $this->assertSame(['reason'], array_keys($exception->toValidationException()->errors()));
        }

        foreach ([str_repeat('é', 1001), str_repeat('a', 1001), str_repeat('é', 1000).' x'] as $long) {
            $exception = $this->rejection(fn () => $this->lifecycle()->cancel($draft, $long, 1, $user));
            $this->assertSame(PurchaseOrderException::REASON_CANCEL_REASON_TOO_LONG, $exception->reason);
            $this->assertSame(['reason'], array_keys($exception->toValidationException()->errors()));
        }

        $this->assertStillDraft($draft);

        // 1000 karakter multibyte (2000 byte) lolos: bukti penghitungan karakter, bukan byte.
        $boundary = str_repeat('é', 1000);
        $this->assertSame(2000, strlen($boundary));
        $this->lifecycle()->cancel($draft, ' '.$boundary.' ', 1, $user);
        $this->assertSame($boundary, PurchaseOrderStatusEvent::query()->where('to_status', 'dibatalkan')->sole()->note);
    }

    public function test_d15_cancelling_a_final_order_is_transition_not_allowed_and_a_double_cancel_with_an_old_revision_is_stale(): void
    {
        $user = $this->poUser();
        $cancelled = $this->lifecycle()->cancel($this->makeDraft([$this->poAsset()]), 'salah', 1, $user);
        $this->assertSame(2, $cancelled->revision);

        $this->assertSame(PurchaseOrderException::REASON_TRANSITION_NOT_ALLOWED, $this->rejection(fn () => $this->lifecycle()->cancel($cancelled, 'lagi', 2, $user))->reason);
        $this->assertSame(PurchaseOrderException::REASON_STALE_REVISION, $this->rejection(fn () => $this->lifecycle()->cancel($cancelled, 'lagi', 1, $user))->reason, 'Batal ganda dengan revisi lama.');

        // Selesai (data kerja vendor lewat pabrik) dan Ditutup (pintu sungguhan) dipasang oleh pembangun test (6.11a).
        foreach ([PurchaseOrderStatus::Selesai, PurchaseOrderStatus::Ditutup] as $final) {
            $done = $this->makeActivePo([$this->poAsset()], $final);
            $before = [$done->fresh()->status, $done->fresh()->revision];

            $this->assertSame(PurchaseOrderException::REASON_TRANSITION_NOT_ALLOWED, $this->rejection(fn () => $this->lifecycle()->cancel($done, 'koreksi', $done->revision, $user))->reason, $final->value);
            $this->assertSame($before, [$done->fresh()->status, $done->fresh()->revision]);
        }

        $this->assertSame(1, PurchaseOrderStatusEvent::query()->where('to_status', 'dibatalkan')->count());
        $this->assertPurchaseOrderInvariant();
    }

    public function test_d16_the_work_session_terminator_runs_once_inside_a_cancel_never_on_issue_and_its_failure_rolls_everything_back(): void
    {
        $spy = new class implements WorkSessionTerminator
        {
            /** @var list<array{order: string, level: int, status: string, revision: int}> */
            public array $calls = [];

            public bool $fail = false;

            public function terminateForCancellation(PurchaseOrder $order, User $by): void
            {
                $this->calls[] = ['order' => $order->id, 'level' => DB::transactionLevel(), 'status' => $order->status->value, 'revision' => $order->revision];

                if ($this->fail) {
                    throw new RuntimeException('penutup gagal');
                }
            }
        };
        app()->instance(WorkSessionTerminator::class, $spy);
        $baseLevel = DB::transactionLevel();

        $a = $this->poAsset();
        $draft = $this->makeDraft([$a]);
        $issued = $this->issue($draft);
        $this->assertSame([], $spy->calls, 'Terbit tidak memanggil penutup Sesi Kerja.');

        // Gagal: seluruh batal dibatalkan, PO tetap Terbit dengan klaim utuh.
        $spy->fail = true;

        try {
            $this->lifecycle()->cancel($issued, 'coba', $issued->revision, $this->poUser());
            $this->fail('Galat penutup seharusnya menggagalkan pembatalan.');
        } catch (RuntimeException $e) {
            $this->assertSame('penutup gagal', $e->getMessage());
        }

        $this->assertCount(1, $spy->calls);
        $this->assertGreaterThan($baseLevel, $spy->calls[0]['level'], 'Dipanggil di dalam transaksi pembatalan.');
        $this->assertSame(['terbit', 2], [$spy->calls[0]['status'], $spy->calls[0]['revision']], 'Memakai baris PO terkunci yang segar, sebelum status ditulis.');
        $fresh = PurchaseOrder::query()->findOrFail($issued->id);
        $this->assertSame([PurchaseOrderStatus::Terbit, 2], [$fresh->status, $fresh->revision]);
        $this->assertSame($issued->id, $this->marker($a));
        $this->assertSame(0, PurchaseOrderStatusEvent::query()->where('to_status', 'dibatalkan')->count());
        $this->assertPurchaseOrderInvariant();

        // Berhasil: tepat satu panggilan lagi.
        $spy->fail = false;
        $this->lifecycle()->cancel($issued, 'sungguhan', $issued->revision, $this->poUser());
        $this->assertCount(2, $spy->calls);
        $this->assertSame(PurchaseOrderStatus::Dibatalkan, PurchaseOrder::query()->findOrFail($issued->id)->status);

        // Batal Draft juga lewat penutup (penutup sendiri yang memutuskan tak ada sesi).
        $second = $this->makeDraft([$this->poAsset()]);
        $this->lifecycle()->cancel($second, 'draft', 1, $this->poUser());
        $this->assertCount(3, $spy->calls);
    }

    public function test_d27_issue_with_upload_leaves_no_file_behind_on_any_rejection_and_exactly_one_on_success(): void
    {
        $user = $this->poUser();

        // stale_revision
        $stale = $this->makeDraft([$this->poAsset()]);
        $this->assertSame(PurchaseOrderException::REASON_STALE_REVISION, $this->rejection(fn () => $this->issue($stale, revision: 9))->reason);
        $this->assertCount(0, $this->storedFiles());

        // asset_locked
        $locked = $this->poAsset();
        $lockedDraft = $this->makeDraft([$locked]);
        $this->setStatus($locked, 'DIHAPUS');
        $this->assertSame(PurchaseOrderException::REASON_ASSET_LOCKED, $this->rejection(fn () => $this->issue($lockedDraft))->reason);
        $this->assertCount(0, $this->storedFiles());

        // asset_on_loan
        $loaned = $this->poAsset();
        $loanedDraft = $this->makeDraft([$loaned]);
        $this->loanOf($loaned);
        $this->assertSame(PurchaseOrderException::REASON_ASSET_ON_LOAN, $this->rejection(fn () => $this->issue($loanedDraft))->reason);
        $this->assertCount(0, $this->storedFiles());

        // mitra_unavailable
        $partner = Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'is_active' => true]);
        $mitraDraft = $this->makeDraft([$this->poAsset()], ['mitra_id' => $partner->id]);
        $partner->forceFill(['is_active' => false])->save();
        $this->assertSame(PurchaseOrderException::REASON_MITRA_UNAVAILABLE, $this->rejection(fn () => $this->issue($mitraDraft))->reason);
        $this->assertCount(0, $this->storedFiles());

        // transition_not_allowed (PO yang sudah dibatalkan, revisi benar)
        $cancelled = $this->lifecycle()->cancel($this->makeDraft([$this->poAsset()]), 'x', 1, $user);
        $this->assertSame(PurchaseOrderException::REASON_TRANSITION_NOT_ALLOWED, $this->rejection(fn () => $this->issue($cancelled, revision: 2))->reason);
        $this->assertCount(0, $this->storedFiles());

        // Sukses: tepat satu berkas, dan jalurnya yang tercatat.
        $good = $this->makeDraft([$this->poAsset()]);
        $order = $this->issue($good);
        $this->assertSame([$order->signed_scan_path], $this->storedFiles());
    }

    public function test_d27_issue_by_path_rejects_a_path_that_is_not_this_orders_or_whose_file_is_missing(): void
    {
        $draft = $this->makeDraft([$this->poAsset()]);
        $other = $this->makeDraft([$this->poAsset()]);
        $foreignPath = app(PurchaseOrderFiles::class)->storeSigned($this->signed(), $this->tenant->id, $other->id);
        $missing = "purchase-orders/{$this->tenant->id}/{$draft->id}-".Str::uuid7().'-signed.pdf';

        foreach ([$foreignPath, $missing, 'purchase-orders/x/y-signed.pdf', '../etc/passwd'] as $path) {
            $this->assertSame(PurchaseOrderException::REASON_SIGNED_SCAN_INVALID, $this->rejection(fn () => $this->lifecycle()->issue($draft, $path, 1, $this->poUser()))->reason, $path);
        }

        $this->assertStillDraft($draft);
        $this->assertTrue(Storage::disk(PurchaseOrderFiles::disk())->exists($foreignPath), 'Berkas PO lain tidak disentuh penolakan.');

        // Kontrol positif: jalur sendiri yang ada diterima.
        $ownPath = app(PurchaseOrderFiles::class)->storeSigned($this->signed(), $this->tenant->id, $draft->id);
        $this->assertSame($ownPath, $this->lifecycle()->issue($draft, $ownPath, 1, $this->poUser())->signed_scan_path);
    }

    public function test_d31_the_hint_and_the_door_give_the_same_reason_for_all_six_asset_conditions(): void
    {
        $free = $this->poAsset();
        $loaned = $this->poAsset();
        $stuck = $this->poAsset();
        $granted = $this->poAsset();
        $owned = $this->poAsset();
        $claimed = $this->poAsset();
        $assets = ['free' => $free, 'loaned' => $loaned, 'stuck' => $stuck, 'granted' => $granted, 'owned' => $owned, 'claimed' => $claimed];
        $drafts = array_map(fn (Asset $asset): PurchaseOrder => $this->makeDraft([$asset]), $assets);
        $holder = $this->makeDraft([$claimed]);
        $this->issue($holder);

        $this->loanOf($loaned);
        $this->setOnLoanFlag($stuck, true);
        app(InterTenantGrantor::class)->request($granted, $this->other, $this->poUser());
        $this->setStatus($owned, 'HILANG');

        $expected = [
            'free' => null,
            'loaned' => PurchaseOrderException::REASON_ASSET_ON_LOAN,
            'stuck' => PurchaseOrderException::REASON_ASSET_ON_LOAN,
            'granted' => PurchaseOrderException::REASON_ASSET_GRANT_OPEN,
            'owned' => PurchaseOrderException::REASON_ASSET_LOCKED,
            'claimed' => PurchaseOrderException::REASON_ASSET_IN_ACTIVE_PO,
        ];

        $hints = $this->lifecycle()->issueBlockers(array_map(fn (Asset $asset): Asset => Asset::query()->findOrFail($asset->id), array_values($assets)));

        foreach ($assets as $key => $asset) {
            try {
                $this->issue($drafts[$key]);
                $door = null;
            } catch (PurchaseOrderException $e) {
                $door = $e->reason;
            }

            $this->assertSame($expected[$key], $hints[$asset->id] ?? null, "petunjuk {$key}");
            $this->assertSame($expected[$key], $door, "pintu {$key}");
        }

        $this->assertSame(array_values(array_filter($expected)), array_values($hints));
    }

    public function test_d32_the_hint_loader_uses_a_constant_number_of_queries_for_one_and_for_six_assets(): void
    {
        $statuses = ['BAIK', 'RUSAK_RINGAN', 'BAIK', 'RUSAK_RINGAN', 'BAIK', 'RUSAK_RINGAN'];
        $assets = array_map(fn (string $code): Asset => $this->poAsset(statusCode: $code), $statuses);
        $this->loanOf($assets[1]);
        $loaded = array_map(fn (Asset $asset): Asset => Asset::query()->findOrFail($asset->id), $assets);

        $count = function (array $subset): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->lifecycle()->issueBlockers($subset);
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };

        $one = $count([$loaded[0]]);
        $six = $count($loaded);

        $this->assertSame($one, $six, 'Jumlah kueri petunjuk tidak boleh bergantung pada jumlah aset.');
        $this->assertSame(3, $six, 'Status, peminjaman terbuka, dan hibah terbuka: tiga kueri whereIn.');
        $this->assertSame([], $this->lifecycle()->issueBlockers([]));
    }

    public function test_d34_an_order_of_another_tenant_is_refused_without_a_single_write(): void
    {
        // PO milik JP dibuat di konteks JP, lalu dipakai dari konteks SY lewat instans tanpa scope.
        $contexts = app(TenantContext::class);
        $contexts->set($this->other, remember: false);
        $foreignUser = $this->poUser('admin', $this->other);
        $asset = $this->poAsset($this->other);
        $draft = $this->poWriter()->create($this->poPayload([$asset]), null, $foreignUser);
        $contexts->set($this->tenant, remember: false);

        $foreign = PurchaseOrder::query()->withoutGlobalScopes()->findOrFail($draft->id);
        $user = $this->poUser();
        $path = app(PurchaseOrderFiles::class)->storeSigned($this->signed(), $this->other->id, $foreign->id);

        // Penghitung unggahan: issueWithUpload pada PO tenant lain harus ditolak SEBELUM berkas ditulis.
        $spy = new class extends PurchaseOrderFiles
        {
            public int $stored = 0;

            public function storeSigned(UploadedFile $file, string $tenantId, string $orderId): string
            {
                $this->stored++;

                return parent::storeSigned($file, $tenantId, $orderId);
            }
        };
        app()->instance(PurchaseOrderFiles::class, $spy);

        $calls = [
            'issueWithUpload' => fn () => $this->lifecycle()->issueWithUpload($foreign, $this->signed(), 1, $user),
            'issue' => fn () => $this->lifecycle()->issue($foreign, $path, 1, $user),
            'cancel' => fn () => $this->lifecycle()->cancel($foreign, 'bukan milik kita', 1, $user),
        ];

        foreach ($calls as $name => $call) {
            try {
                $call();
                $this->fail("{$name} pada PO tenant lain seharusnya ditolak.");
            } catch (ModelNotFoundException) {
                $this->assertTrue(true);
            }
        }

        $row = DB::table('purchase_orders')->where('id', $draft->id)->first();
        $this->assertSame(['draft', 1, null], [$row->status, $row->revision, $row->signed_scan_path]);
        $this->assertSame(0, DB::table('assets')->whereNotNull('active_purchase_order_id')->count());
        $this->assertSame(1, DB::table('purchase_order_status_events')->where('purchase_order_id', $draft->id)->count());
        $this->assertSame([], $this->storedFiles($this->tenant->id));
        $this->assertSame([$path], $this->storedFiles($this->other->id), 'Hanya berkas yang disiapkan test.');
        $this->assertSame(0, $spy->stored, 'issueWithUpload tidak boleh menulis berkas untuk PO yang tidak terlihat.');
    }
}
