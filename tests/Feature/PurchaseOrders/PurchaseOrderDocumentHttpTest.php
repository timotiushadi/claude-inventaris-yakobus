<?php

namespace Tests\Feature\PurchaseOrders;

use App\Contracts\PurchaseOrders\PendingProposalRejector;
use App\Contracts\PurchaseOrders\WorkSessionTerminator;
use App\Enums\PurchaseOrderStatus;
use App\Exceptions\PurchaseOrderException;
use App\Models\Asset;
use App\Models\Borrower;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\User;
use App\Support\Assets\AssetLoanRecorder;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\Tenancy\TenantContext;
use App\Support\Transfers\InterTenantGrantor;
use Illuminate\Database\DeadlockException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\TestCase;

/**
 * Checkpoint 6.6a, D18 sampai D26 -- rute Terbit, Batal, dan unduh berkas PO: gerbang wewenang per peran (himpunan
 * PERSIS), isolasi tenant (404), penyajian berkas (header, 404 beragam, URL langsung ditolak), bentuk jawaban Inertia/
 * JSON, kunci galat yang dibaca dialog (`issue`, `signed_scan`, `reason`), dan korban konkurensi dijawab "coba lagi"
 * dengan berkas dibuang. Tiap kasus memakai kontrol positif supaya penolakan tidak lulus palsu karena sebab lain.
 */
class PurchaseOrderDocumentHttpTest extends TestCase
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

    private function as(User $user, ?string $tenantId = null): static
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $tenantId ?? $this->tenant->id]);
    }

    private function pdf(int $kb = 20): UploadedFile
    {
        return UploadedFile::fake()->create('po-ttd.pdf', $kb, 'application/pdf');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function issueBody(PurchaseOrder $order, array $overrides = []): array
    {
        return ['signed_scan' => $this->pdf(), 'expected_revision' => $order->revision, ...$overrides];
    }

    private function postIssue(User $user, PurchaseOrder $order, ?array $body = null, array $headers = ['Accept' => 'application/json']): TestResponse
    {
        return $this->as($user)->post(route('purchase-orders.issue.store', $order), $body ?? $this->issueBody($order), $headers);
    }

    private function postCancel(User $user, PurchaseOrder $order, ?array $body = null, array $headers = ['Accept' => 'application/json']): TestResponse
    {
        return $this->as($user)->post(route('purchase-orders.cancellation.store', $order), $body ?? ['reason' => 'salah vendor', 'expected_revision' => $order->revision], $headers);
    }

    /**
     * @return list<string>
     */
    private function storedFiles(?string $tenantId = null): array
    {
        return Storage::disk(PurchaseOrderFiles::disk())->allFiles('purchase-orders/'.($tenantId ?? $this->tenant->id));
    }

    private function insidentalDraft(?Asset $asset = null): PurchaseOrder
    {
        return $this->poWriter()->create(
            $this->poPayload([$asset ?? $this->poAsset()], ['po_type' => 'insidental', 'problem_description' => 'AC bocor']),
            UploadedFile::fake()->create('penawaran.pdf', 20, 'application/pdf'),
            $this->poUser(),
        );
    }

    private function issuedInsidental(): PurchaseOrder
    {
        return app(PurchaseOrderLifecycle::class)->issueWithUpload($this->insidentalDraft(), $this->pdf(), 1, $this->poUser());
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function issueRoles(): array
    {
        return ['admin' => ['admin', 200], 'inventaris' => ['inventaris', 200], 'sarpras' => ['sarpras', 403], 'bendahara' => ['bendahara', 403], 'sekretariat' => ['sekretariat', 403], 'romo' => ['romo', 403], 'auditor' => ['auditor', 403]];
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function cancelRoles(): array
    {
        return ['admin' => ['admin', 200], 'inventaris' => ['inventaris', 200], 'sarpras' => ['sarpras', 200], 'bendahara' => ['bendahara', 403], 'sekretariat' => ['sekretariat', 403], 'romo' => ['romo', 403], 'auditor' => ['auditor', 403]];
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function documentRoles(): array
    {
        return ['admin' => ['admin', 200], 'inventaris' => ['inventaris', 200], 'sarpras' => ['sarpras', 200], 'bendahara' => ['bendahara', 200], 'sekretariat' => ['sekretariat', 200], 'romo' => ['romo', 200], 'auditor' => ['auditor', 403]];
    }

    #[DataProvider('issueRoles')]
    public function test_d18_the_issue_route_is_open_to_exactly_admin_and_inventaris(string $role, int $status): void
    {
        $order = $this->makeDraft([$this->poAsset()]);

        $response = $this->postIssue($this->poUser($role), $order);

        $response->assertStatus($status);
        $this->assertSame($status === 200 ? PurchaseOrderStatus::Terbit : PurchaseOrderStatus::Draft, PurchaseOrder::query()->findOrFail($order->id)->status);
        $this->assertCount($status === 200 ? 1 : 0, $this->storedFiles(), 'Penolakan wewenang tidak menyentuh berkas.');
    }

    #[DataProvider('cancelRoles')]
    public function test_d18_the_cancel_route_is_open_to_exactly_admin_inventaris_and_sarpras(string $role, int $status): void
    {
        $order = $this->makeDraft([$this->poAsset()]);

        $this->postCancel($this->poUser($role), $order)->assertStatus($status);

        $this->assertSame($status === 200 ? PurchaseOrderStatus::Dibatalkan : PurchaseOrderStatus::Draft, PurchaseOrder::query()->findOrFail($order->id)->status);
    }

    #[DataProvider('documentRoles')]
    public function test_d18_the_download_routes_are_open_to_everyone_with_maintenance_view_except_auditor(string $role, int $status): void
    {
        $order = $this->issuedInsidental();
        $user = $this->poUser($role);

        $this->as($user)->get(route('purchase-orders.offer.file', $order))->assertStatus($status);
        $this->as($user)->get(route('purchase-orders.signed.file', $order))->assertStatus($status);
    }

    public function test_d18_guests_are_sent_to_login(): void
    {
        $order = $this->issuedInsidental();

        $this->post(route('purchase-orders.issue.store', $order), [])->assertRedirect('/login');
        $this->post(route('purchase-orders.cancellation.store', $order), [])->assertRedirect('/login');
        $this->get(route('purchase-orders.offer.file', $order))->assertRedirect('/login');
        $this->get(route('purchase-orders.signed.file', $order))->assertRedirect('/login');
    }

    public function test_d18_the_print_route_exists_since_6_6b_and_follows_the_policy(): void
    {
        $order = $this->makeDraft([$this->poAsset()]);

        $this->assertTrue(Route::has('purchase-orders.print'), 'Rute cetak lahir di 6.6b.');
        $this->get(route('purchase-orders.print', $order))->assertRedirect('/login');
        $this->as($this->poUser('auditor'))->get(route('purchase-orders.print', $order))->assertForbidden();
        $this->as($this->poUser('romo'))->get(route('purchase-orders.print', $order))->assertOk();
    }

    public function test_d20_an_order_of_another_tenant_is_404_on_every_route_and_nothing_changes(): void
    {
        $dual = $this->poUser('admin');
        $this->userWithRole($this->other, Role::query()->where('code', 'admin')->firstOrFail(), $dual);

        // PO milik JP, sudah Terbit di konteks JP.
        $contexts = app(TenantContext::class);
        $contexts->set($this->other, remember: false);
        $jpUser = $this->poUser('admin', $this->other);
        $jpDraft = $this->poWriter()->create(
            $this->poPayload([$this->poAsset($this->other)], ['po_type' => 'insidental', 'problem_description' => 'AC bocor']),
            UploadedFile::fake()->create('penawaran.pdf', 20, 'application/pdf'),
            $jpUser,
        );
        $jpIssued = app(PurchaseOrderLifecycle::class)->issueWithUpload($jpDraft, $this->pdf(), 1, $jpUser);
        $contexts->set($this->tenant, remember: false);

        $before = [DB::table('purchase_orders')->where('id', $jpIssued->id)->first(), DB::table('purchase_order_status_events')->count(), $this->storedFiles($this->other->id)];
        $this->assertCount(2, $before[2]);

        // Kontrol positif: di sesi JP, pengguna yang sama mengunduh berkasnya.
        $this->as($dual, $this->other->id)->get(route('purchase-orders.offer.file', $jpIssued))->assertOk();

        $this->as($dual)->get(route('purchase-orders.offer.file', $jpIssued))->assertNotFound();
        $this->as($dual)->get(route('purchase-orders.signed.file', $jpIssued))->assertNotFound();
        $this->as($dual)->post(route('purchase-orders.issue.store', $jpIssued), $this->issueBody($jpIssued), ['Accept' => 'application/json'])->assertNotFound();
        $this->as($dual)->post(route('purchase-orders.cancellation.store', $jpIssued), ['reason' => 'x', 'expected_revision' => $jpIssued->revision], ['Accept' => 'application/json'])->assertNotFound();

        $this->assertEquals($before[0], DB::table('purchase_orders')->where('id', $jpIssued->id)->first());
        $this->assertSame($before[1], DB::table('purchase_order_status_events')->count());
        $this->assertSame($before[2], $this->storedFiles($this->other->id));
        $this->assertSame([], $this->storedFiles($this->tenant->id), 'Tidak ada berkas tertulis untuk tenant aktif.');
    }

    public function test_d21_the_offer_download_has_the_exact_headers_and_404s_for_every_unsafe_case(): void
    {
        $order = $this->issuedInsidental();
        $admin = $this->poUser();

        $response = $this->as($admin)->get(route('purchase-orders.offer.file', $order))->assertOk();
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('PO-'.str_replace('/', '-', $order->po_number).'-penawaran.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame("default-src 'none'; sandbox", $response->headers->get('Content-Security-Policy'));
        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('private', $cacheControl);

        // Rutin: tidak punya penawaran.
        $routine = $this->makeDraft([$this->poAsset()]);
        $this->as($admin)->get(route('purchase-orders.offer.file', $routine))->assertNotFound();

        // offer_path menunjuk jalur tenant lain yang berkasnya ADA.
        $foreign = 'purchase-orders/'.$this->other->id.'/'.Str::uuid7().'-offer.pdf';
        Storage::disk(PurchaseOrderFiles::disk())->put($foreign, 'rahasia');
        DB::table('purchase_orders')->where('id', $order->id)->update(['offer_path' => $foreign]);
        $this->as($admin)->get(route('purchase-orders.offer.file', $order))->assertNotFound();

        // Jalur sah tetapi berkasnya hilang.
        $own = 'purchase-orders/'.$this->tenant->id.'/'.Str::uuid7().'-offer.pdf';
        DB::table('purchase_orders')->where('id', $order->id)->update(['offer_path' => $own]);
        $this->as($admin)->get(route('purchase-orders.offer.file', $order))->assertNotFound();

        // Kontrol positif: berkasnya ada -> 200.
        Storage::disk(PurchaseOrderFiles::disk())->put($own, 'ada');
        $this->as($admin)->get(route('purchase-orders.offer.file', $order))->assertOk();
    }

    public function test_d22_the_signed_download_is_404_before_issue_and_200_after_and_never_serves_a_foreign_path(): void
    {
        $admin = $this->poUser();
        $draft = $this->insidentalDraft();

        $this->as($admin)->get(route('purchase-orders.signed.file', $draft))->assertNotFound();

        $issued = app(PurchaseOrderLifecycle::class)->issueWithUpload($draft, $this->pdf(), 1, $admin);
        $response = $this->as($admin)->get(route('purchase-orders.signed.file', $issued))->assertOk();
        $this->assertStringContainsString('-ttd.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));

        // Jalur ber-TTD milik PO lain (berkas ada) tidak boleh disajikan untuk PO ini.
        $other = $this->issuedInsidental();
        DB::table('purchase_orders')->where('id', $issued->id)->update(['signed_scan_path' => $other->signed_scan_path]);
        $this->as($admin)->get(route('purchase-orders.signed.file', $issued))->assertNotFound();
        $this->as($admin)->get(route('purchase-orders.signed.file', $other))->assertOk();
    }

    public function test_d23_a_direct_storage_url_is_refused_by_the_signed_url_guard(): void
    {
        $this->assertTrue(Route::has('storage.local'), 'Rute penyaji disk local harus terdaftar; tanpanya 404 dikira aman.');
        $order = $this->issuedInsidental();

        foreach ([$order->offer_path, $order->signed_scan_path] as $path) {
            $this->get('/storage/'.$path)->assertForbidden();
        }

        $this->as($this->poUser())->get('/storage/'.$order->signed_scan_path)->assertForbidden();
    }

    public function test_d24_issue_answers_inertia_303_with_a_toast_and_json_200_with_the_exact_summary(): void
    {
        $inertiaOrder = $this->makeDraft([$this->poAsset()]);
        $inertia = $this->postIssue($this->poUser(), $inertiaOrder, headers: ['X-Inertia' => 'true']);
        $inertia->assertStatus(303)->assertRedirect(route('purchase-orders.show', $inertiaOrder));
        $inertia->assertSessionHas('inertia.flash_data.toast.message', __('ui.purchase_order.flash.issued'));
        $this->assertSame('success', session('inertia.flash_data.toast.type'));

        $jsonOrder = $this->makeDraft([$this->poAsset()]);
        $json = $this->postIssue($this->poUser(), $jsonOrder)->assertOk();
        $this->assertSame(['id', 'po_number', 'po_type', 'status', 'revision'], array_keys($json->json()));
        $this->assertSame([$jsonOrder->id, 'terbit', 2], [$json->json('id'), $json->json('status'), $json->json('revision')]);
    }

    public function test_d24_invalid_input_is_422_on_the_exact_error_keys_and_changes_nothing(): void
    {
        $order = $this->makeDraft([$this->poAsset()]);
        $user = $this->poUser();
        $cases = [
            'berkas tidak ada' => [['expected_revision' => 1], 'signed_scan'],
            'mime salah' => [['signed_scan' => UploadedFile::fake()->create('ttd.txt', 10, 'text/plain'), 'expected_revision' => 1], 'signed_scan'],
            'terlalu besar' => [['signed_scan' => $this->pdf(10241), 'expected_revision' => 1], 'signed_scan'],
            'revisi tidak ada' => [['signed_scan' => $this->pdf()], 'expected_revision'],
        ];

        foreach ($cases as $label => [$body, $key]) {
            $response = $this->postIssue($user, $order, $body)->assertUnprocessable();
            $this->assertSame([$key], array_keys($response->json('errors')), $label);
        }

        $this->assertSame([PurchaseOrderStatus::Draft, 1], [PurchaseOrder::query()->findOrFail($order->id)->status, PurchaseOrder::query()->findOrFail($order->id)->revision]);
        $this->assertSame([], $this->storedFiles());
    }

    public function test_d24_business_rejections_use_the_issue_key_conflicts_stay_409_and_the_cancel_reason_uses_reason(): void
    {
        $user = $this->poUser();

        // asset_locked, asset_on_loan, asset_grant_open, mitra_unavailable -> errors.issue (satu kunci), memuat nomor aset
        $locked = $this->poAsset();
        $lockedDraft = $this->makeDraft([$locked]);
        Asset::unlocking(['master_status_id'], fn () => Asset::query()->findOrFail($locked->id)->forceFill(['master_status_id' => $this->statusOf('HILANG')->id])->save());

        $loaned = $this->poAsset();
        $loanedDraft = $this->makeDraft([$loaned]);
        app(AssetLoanRecorder::class)->record($loaned, Borrower::factory()->create(['tenant_id' => $this->tenant->id])->id, '2026-10-15', '2026-10-18', null, $user);

        $granted = $this->poAsset();
        $grantedDraft = $this->makeDraft([$granted]);
        app(InterTenantGrantor::class)->request($granted, $this->other, $user);

        $partner = Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'is_active' => true]);
        $mitraAsset = $this->poAsset();
        $mitraDraft = $this->makeDraft([$mitraAsset], ['mitra_id' => $partner->id]);
        $partner->forceFill(['is_active' => false])->save();

        foreach ([[$lockedDraft, $locked], [$loanedDraft, $loaned], [$grantedDraft, $granted], [$mitraDraft, null]] as [$draft, $asset]) {
            $response = $this->postIssue($user, $draft)->assertUnprocessable();
            $this->assertSame(['issue'], array_keys($response->json('errors')), $draft->id);

            if ($asset !== null) {
                $this->assertStringContainsString($asset->asset_number, $response->json('errors.issue.0'));
            }
        }

        $this->assertSame([], $this->storedFiles(), 'Penolakan membuang berkas yang diunggah.');

        // Konflik tetap 409 dengan kunci reason (bukan errors.issue).
        $stale = $this->makeDraft([$this->poAsset()]);
        $this->postIssue($user, $stale, $this->issueBody($stale, ['expected_revision' => 9]))->assertConflict()->assertJsonPath('reason', PurchaseOrderException::REASON_STALE_REVISION);

        $claimed = $this->poAsset();
        $first = $this->makeDraft([$claimed]);
        $second = $this->makeDraft([$claimed]);
        $this->postIssue($user, $first)->assertOk();
        $this->postIssue($user, $second)->assertConflict()->assertJsonPath('reason', PurchaseOrderException::REASON_ASSET_IN_ACTIVE_PO);

        $issued = PurchaseOrder::query()->findOrFail($first->id);
        $this->postIssue($user, $issued, $this->issueBody($issued))->assertConflict()->assertJsonPath('reason', PurchaseOrderException::REASON_TRANSITION_NOT_ALLOWED);

        // Alasan batal -> errors.reason (form dan penulis).
        $cancelable = $this->makeDraft([$this->poAsset()]);
        $this->postCancel($user, $cancelable, ['reason' => '   ', 'expected_revision' => 1])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postCancel($user, $cancelable, ['reason' => str_repeat('é', 1001), 'expected_revision' => 1])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postCancel($user, $cancelable, ['reason' => str_repeat('é', 1000), 'expected_revision' => 1])->assertOk();
    }

    public function test_d25_cancel_answers_inertia_303_with_a_toast_and_json_200_with_the_summary(): void
    {
        $inertiaOrder = $this->makeDraft([$this->poAsset()]);
        $inertia = $this->postCancel($this->poUser(), $inertiaOrder, headers: ['X-Inertia' => 'true']);
        $inertia->assertStatus(303)->assertRedirect(route('purchase-orders.show', $inertiaOrder));
        $inertia->assertSessionHas('inertia.flash_data.toast.message', __('ui.purchase_order.flash.cancelled'));
        $this->assertSame('success', session('inertia.flash_data.toast.type'));

        $jsonOrder = $this->makeDraft([$this->poAsset()]);
        $json = $this->postCancel($this->poUser(), $jsonOrder)->assertOk();
        $this->assertSame(['id', 'po_number', 'po_type', 'status', 'revision'], array_keys($json->json()));
        $this->assertSame(['dibatalkan', 2], [$json->json('status'), $json->json('revision')]);

        $this->postCancel($this->poUser(), $jsonOrder, ['reason' => 'lagi', 'expected_revision' => 1])->assertConflict()->assertJsonPath('reason', PurchaseOrderException::REASON_STALE_REVISION);
        $this->postCancel($this->poUser(), $jsonOrder, ['reason' => 'lagi', 'expected_revision' => 2])->assertConflict()->assertJsonPath('reason', PurchaseOrderException::REASON_TRANSITION_NOT_ALLOWED);
    }

    public function test_d26_a_deadlock_victim_is_answered_retry_and_the_uploaded_file_is_deleted(): void
    {
        $files = new class extends PurchaseOrderFiles
        {
            public int $stored = 0;

            public function storeSigned(UploadedFile $file, string $tenantId, string $orderId): string
            {
                $this->stored++;

                return parent::storeSigned($file, $tenantId, $orderId);
            }
        };
        app()->instance(PurchaseOrderFiles::class, $files);

        // `issue()` gagal SESUDAH berkas disimpan (storeSigned sudah jalan di issueWithUpload).
        $lifecycle = new class($files, app(WorkSessionTerminator::class), app(PendingProposalRejector::class)) extends PurchaseOrderLifecycle
        {
            public function issue(PurchaseOrder $order, string $signedPath, int $expectedRevision, User $by): PurchaseOrder
            {
                throw new DeadlockException('Deadlock found when trying to get lock; try restarting transaction');
            }
        };
        app()->instance(PurchaseOrderLifecycle::class, $lifecycle);

        $order = $this->makeDraft([$this->poAsset()]);
        $user = $this->poUser();

        $inertia = $this->postIssue($user, $order, headers: ['X-Inertia' => 'true']);
        $inertia->assertStatus(303);
        $inertia->assertSessionHas('inertia.flash_data.toast.message', __('ui.purchase_order.flash.concurrency_retry'));
        $this->assertSame('error', session('inertia.flash_data.toast.type'));
        $this->assertSame(1, $files->stored, 'Berkas sempat disimpan sebelum galat (bukan galat sebelum store).');
        $this->assertSame([], $this->storedFiles(), 'Berkas dibuang.');

        $json = $this->postIssue($user, $order)->assertConflict();
        $this->assertSame('concurrency_retry', $json->json('reason'));
        $this->assertSame(2, $files->stored);
        $this->assertSame([], $this->storedFiles());
        $this->assertSame([PurchaseOrderStatus::Draft, 1], [PurchaseOrder::query()->findOrFail($order->id)->status, PurchaseOrder::query()->findOrFail($order->id)->revision]);
    }
}
