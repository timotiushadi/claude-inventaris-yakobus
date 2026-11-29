<?php

namespace Tests\Feature\PurchaseOrders;

use App\Contracts\PurchaseOrders\PendingProposalRejector;
use App\Contracts\PurchaseOrders\WorkSessionTerminator;
use App\Enums\PurchaseOrderStatus;
use App\Exceptions\PurchaseOrderException;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\DeadlockException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\TestCase;

/**
 * Checkpoint 6.11a TAHAP 1, H1 sampai H5 (SQLite) -- rute Selesai, Draft Konfirmasi, Tutup PO, dan unduh scan Konfirmasi:
 * gerbang wewenang per peran, isolasi tenant (404), bentuk jawaban Inertia (303 + toast, galat isian di sesi) dan JSON (200
 * ringkasan, 422 pada kunci galat yang dibaca dialog, 409 konflik), serta penyajian berkas (lampiran, `nosniff`, tanpa cache,
 * CSP `sandbox`, 404 beragam). Semuanya lewat penulis resmi; hasil dibaca dari database.
 */
class PurchaseOrderClosingHttpTest extends TestCase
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
        return UploadedFile::fake()->create('konfirmasi-ttd.pdf', $kb, 'application/pdf');
    }

    private function row(PurchaseOrder $order): object
    {
        return DB::table('purchase_orders')->where('id', $order->id)->first();
    }

    /**
     * PO Dalam Pengerjaan yang kerja vendornya sudah selesai (crosscheck lolos), siap dinyatakan Selesai.
     */
    private function readyToComplete(): PurchaseOrder
    {
        $order = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::DalamPengerjaan);
        $this->finishVendorWorkForTest($order);

        return $order;
    }

    private function postCompletion(User $user, PurchaseOrder $order, ?array $body = null, array $headers = ['Accept' => 'application/json']): TestResponse
    {
        return $this->as($user)->post(route('purchase-orders.completion.store', $order), $body ?? ['expected_revision' => $this->row($order)->revision], $headers);
    }

    private function postConfirmation(User $user, PurchaseOrder $order, ?array $body = null, array $headers = ['Accept' => 'application/json']): TestResponse
    {
        return $this->as($user)->post(route('purchase-orders.confirmation.store', $order), $body ?? ['expected_revision' => $this->row($order)->revision, 'me_name' => 'Budi Santoso'], $headers);
    }

    private function postScan(User $user, PurchaseOrder $order, ?array $body = null, array $headers = ['Accept' => 'application/json']): TestResponse
    {
        return $this->as($user)->post(route('purchase-orders.confirmation.scan.store', $order), $body ?? ['expected_revision' => $this->row($order)->revision, 'confirmation_scan' => $this->pdf()], $headers);
    }

    /**
     * @return list<string>
     */
    private function storedFiles(): array
    {
        return Storage::disk(PurchaseOrderFiles::disk())->allFiles('purchase-orders/'.$this->tenant->id);
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function confirmationRoles(): array
    {
        return ['admin' => ['admin', 200], 'inventaris' => ['inventaris', 200], 'sarpras' => ['sarpras', 403], 'bendahara' => ['bendahara', 403], 'sekretariat' => ['sekretariat', 403], 'romo' => ['romo', 403], 'auditor' => ['auditor', 403]];
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function documentRoles(): array
    {
        return ['admin' => ['admin', 200], 'inventaris' => ['inventaris', 200], 'sarpras' => ['sarpras', 200], 'bendahara' => ['bendahara', 200], 'sekretariat' => ['sekretariat', 200], 'romo' => ['romo', 200], 'auditor' => ['auditor', 403]];
    }

    #[DataProvider('confirmationRoles')]
    public function test_h1_the_completion_route_is_open_to_exactly_admin_and_inventaris(string $role, int $status): void
    {
        $order = $this->readyToComplete();

        $this->postCompletion($this->poUser($role), $order)->assertStatus($status);

        $this->assertSame($status === 200 ? 'selesai' : 'dalam_pengerjaan', $this->row($order)->status);
    }

    public function test_h1_an_order_of_another_tenant_is_not_found(): void
    {
        $foreign = PurchaseOrder::factory()->create(['tenant_id' => $this->other->id]);

        $this->postCompletion($this->poUser('admin'), $foreign, ['expected_revision' => 1])->assertNotFound();
        $this->postConfirmation($this->poUser('admin'), $foreign, ['expected_revision' => 1, 'me_name' => 'Budi'])->assertNotFound();
        $this->postScan($this->poUser('admin'), $foreign, ['expected_revision' => 1, 'confirmation_scan' => $this->pdf()])->assertNotFound();
        $this->as($this->poUser('admin'))->get(route('purchase-orders.confirmation.file', $foreign))->assertNotFound();
    }

    public function test_h2_a_failing_crosscheck_is_a_form_error_for_inertia_and_422_for_json_and_a_stale_revision_is_a_conflict(): void
    {
        $order = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::DalamPengerjaan);
        $user = $this->poUser('inventaris');
        $revision = $this->row($order)->revision;

        $inertia = $this->postCompletion($user, $order, headers: ['X-Inertia' => 'true']);
        $inertia->assertStatus(302)->assertSessionHasErrors('completion');
        $json = $this->postCompletion($user, $order)->assertUnprocessable();
        $this->assertSame(['completion'], array_keys($json->json('errors')));
        $this->assertSame([$revision, 'dalam_pengerjaan'], [$this->row($order)->revision, $this->row($order)->status]);

        // Kontrol positif: sesudah kerja vendor selesai, revisi basi = konflik (302 + toast / 409), bukan galat isian.
        $this->finishVendorWorkForTest($order);
        $stale = $this->postCompletion($user, $order, ['expected_revision' => $revision - 1], ['X-Inertia' => 'true']);
        $stale->assertStatus(302)->assertSessionHas('inertia.flash_data.toast.message', __('ui.purchase_order.flash.stale_revision'));
        $conflict = $this->postCompletion($user, $order, ['expected_revision' => $revision - 1])->assertStatus(409);
        $this->assertSame('stale_revision', $conflict->json('reason'));
        $this->assertSame('dalam_pengerjaan', $this->row($order)->status);

        $ok = $this->postCompletion($user, $order)->assertOk();
        $this->assertSame(['id', 'po_number', 'po_type', 'status', 'revision'], array_keys($ok->json()));
        $this->assertSame(['selesai', $revision + 1], [$ok->json('status'), $ok->json('revision')]);
    }

    public function test_h2_completion_answers_inertia_303_with_a_toast(): void
    {
        $order = $this->readyToComplete();

        $response = $this->postCompletion($this->poUser('admin'), $order, headers: ['X-Inertia' => 'true']);

        $response->assertStatus(303)->assertRedirect(route('purchase-orders.show', $order));
        $response->assertSessionHas('inertia.flash_data.toast.message', __('ui.purchase_order.flash.completed'));
        $this->assertSame('success', session('inertia.flash_data.toast.type'));
    }

    #[DataProvider('confirmationRoles')]
    public function test_h3_the_confirmation_route_is_open_to_exactly_admin_and_inventaris(string $role, int $status): void
    {
        $order = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Selesai);

        $this->postConfirmation($this->poUser($role), $order)->assertStatus($status);

        $this->assertSame($status === 200, $this->row($order)->confirmation_issued_at !== null);
    }

    public function test_h3_the_name_is_validated_success_keeps_the_revision_and_a_second_issue_is_a_conflict(): void
    {
        $order = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Selesai);
        $user = $this->poUser('inventaris');
        $revision = $this->row($order)->revision;

        foreach (['' => 'me_name', str_repeat('a', 101) => 'me_name'] as $name => $key) {
            $this->postConfirmation($user, $order, ['expected_revision' => $revision, 'me_name' => $name])->assertUnprocessable()->assertJsonValidationErrors($key);
        }

        $this->assertNull($this->row($order)->confirmation_issued_at);

        $ok = $this->postConfirmation($user, $order)->assertOk();
        $this->assertSame(['selesai', $revision], [$ok->json('status'), $ok->json('revision')], 'Revisi tidak naik.');
        $this->assertSame('Budi Santoso', $this->row($order)->confirmation_me_name);

        $this->postConfirmation($user, $order, headers: ['X-Inertia' => 'true'])
            ->assertStatus(302)->assertSessionHas('inertia.flash_data.toast.message', __('ui.purchase_order.flash.confirmation_already_issued'));
        $this->assertSame('confirmation_already_issued', $this->postConfirmation($user, $order)->assertStatus(409)->json('reason'));
    }

    public function test_h3_the_two_sources_of_the_me_name_texts_are_identical(): void
    {
        $form = 'validation.custom.purchase_order_form.';
        $reason = 'validation.custom.purchase_order.';

        $this->assertSame(__($reason.'me_name_required'), __($form.'me_name_required'));
        $this->assertSame(__($reason.'me_name_too_long'), __($form.'me_name_too_long', ['max' => PurchaseOrderException::ME_NAME_MAX]));
        $this->assertNotSame($reason.'me_name_required', __($reason.'me_name_required'), 'Kunci teks harus ada.');
    }

    public function test_h3_issuing_answers_inertia_303_with_a_toast(): void
    {
        $order = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Selesai);

        $response = $this->postConfirmation($this->poUser('admin'), $order, headers: ['X-Inertia' => 'true']);

        $response->assertStatus(303)->assertRedirect(route('purchase-orders.show', $order));
        $response->assertSessionHas('inertia.flash_data.toast.message', __('ui.purchase_order.flash.confirmation_issued'));
    }

    #[DataProvider('confirmationRoles')]
    public function test_h4_the_closing_route_is_open_to_exactly_admin_and_inventaris(string $role, int $status): void
    {
        $order = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Selesai);
        app(PurchaseOrderLifecycle::class)->issueConfirmation($order, $order->revision, $this->poUser('inventaris'), 'Budi');

        $this->postScan($this->poUser($role), $order)->assertStatus($status);

        $this->assertSame($status === 200 ? 'ditutup' : 'selesai', $this->row($order)->status);
    }

    public function test_h4_invalid_files_and_an_unissued_draft_use_the_documented_error_keys_and_leave_no_file(): void
    {
        $order = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Selesai);
        $user = $this->poUser('inventaris');
        $revision = $this->row($order)->revision;

        $cases = [
            'berkas tidak ada' => [['expected_revision' => $revision], 'confirmation_scan'],
            'tipe salah' => [['expected_revision' => $revision, 'confirmation_scan' => UploadedFile::fake()->create('ttd.txt', 10, 'text/plain')], 'confirmation_scan'],
            'terlalu besar' => [['expected_revision' => $revision, 'confirmation_scan' => $this->pdf(10241)], 'confirmation_scan'],
            'revisi tidak ada' => [['confirmation_scan' => $this->pdf()], 'expected_revision'],
            'belum terbit' => [['expected_revision' => $revision, 'confirmation_scan' => $this->pdf()], 'closing'],
        ];

        foreach ($cases as $label => [$body, $key]) {
            $response = $this->postScan($user, $order, $body)->assertUnprocessable();
            $this->assertSame([$key], array_keys($response->json('errors')), $label);
        }

        $this->postScan($user, $order, headers: ['X-Inertia' => 'true'])->assertStatus(302)->assertSessionHasErrors('closing');
        $this->assertSame('selesai', $this->row($order)->status);
        $this->assertSame([], $this->storedFiles(), 'Tidak ada berkas tersisa dari penolakan.');
    }

    public function test_h4_closing_answers_json_with_the_summary_and_inertia_303_with_a_toast(): void
    {
        $user = $this->poUser('inventaris');
        $jsonOrder = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Selesai);
        app(PurchaseOrderLifecycle::class)->issueConfirmation($jsonOrder, $jsonOrder->revision, $user, 'Budi');
        $ok = $this->postScan($user, $jsonOrder)->assertOk();
        $this->assertSame([$jsonOrder->id, 'ditutup'], [$ok->json('id'), $ok->json('status')]);
        $this->assertCount(1, $this->storedFiles());

        $inertiaOrder = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Selesai);
        app(PurchaseOrderLifecycle::class)->issueConfirmation($inertiaOrder, $inertiaOrder->revision, $user, 'Budi');
        $response = $this->postScan($user, $inertiaOrder, headers: ['X-Inertia' => 'true']);
        $response->assertStatus(303)->assertRedirect(route('purchase-orders.show', $inertiaOrder));
        $response->assertSessionHas('inertia.flash_data.toast.message', __('ui.purchase_order.flash.closed'));
        $this->assertCount(2, $this->storedFiles());
    }

    #[DataProvider('documentRoles')]
    public function test_h5_the_confirmation_file_is_served_to_every_document_viewer_as_a_private_attachment(string $role, int $status): void
    {
        $order = $this->makeClosedPo([$this->poAsset()]);

        $response = $this->as($this->poUser($role))->get(route('purchase-orders.confirmation.file', $order));

        $response->assertStatus($status);

        if ($status === 200) {
            $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
            $this->assertStringContainsString('-konfirmasi.pdf', (string) $response->headers->get('Content-Disposition'));
            $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
            $this->assertSame("default-src 'none'; sandbox", $response->headers->get('Content-Security-Policy'));
        }
    }

    /**
     * H6. Korban deadlock saat Tutup: berkas yang SUDAH disimpan dibuang, jawaban toast "coba lagi" (Inertia 303) atau JSON 409
     * `concurrency_retry`, bukan 500; PO tetap Selesai.
     */
    public function test_h6_a_deadlock_victim_on_closing_is_answered_retry_and_the_uploaded_file_is_deleted(): void
    {
        $lifecycle = new class(app(PurchaseOrderFiles::class), app(WorkSessionTerminator::class), app(PendingProposalRejector::class)) extends PurchaseOrderLifecycle
        {
            public function close(PurchaseOrder $order, string $path, int $expectedRevision, User $by, ?array $expectedSchedules = null): PurchaseOrder
            {
                throw new DeadlockException('Deadlock found when trying to get lock; try restarting transaction');
            }
        };
        app()->instance(PurchaseOrderLifecycle::class, $lifecycle);
        $order = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Selesai);
        $user = $this->poUser('inventaris');
        $lifecycle->issueConfirmation($order, $order->revision, $user, 'Budi');

        $inertia = $this->postScan($user, $order, headers: ['X-Inertia' => 'true']);
        $inertia->assertStatus(303)->assertSessionHas('inertia.flash_data.toast.message', __('ui.purchase_order.flash.concurrency_retry'));
        $this->assertSame('error', session('inertia.flash_data.toast.type'));
        $this->assertSame([], $this->storedFiles(), 'Berkas dibuang.');

        $json = $this->postScan($user, $order)->assertConflict();
        $this->assertSame('concurrency_retry', $json->json('reason'));
        $this->assertSame([], $this->storedFiles());
        $this->assertSame('selesai', $this->row($order)->status);
    }

    /**
     * H7. Peran buatan yang memegang HANYA SATU dari dua kapabilitas tiap method Policy baru ditolak 403; pemegang keduanya diterima.
     */
    public function test_h7_a_role_with_only_one_of_the_two_capabilities_is_forbidden_for_each_new_policy_method(): void
    {
        $lifecycle = app(PurchaseOrderLifecycle::class);
        $cases = [
            'complete' => ['maintenance.confirmation.issue', fn (PurchaseOrder $o, User $u) => $this->postCompletion($u, $o), fn () => $this->readyToComplete()],
            'issueConfirmation' => ['maintenance.confirmation.issue', fn (PurchaseOrder $o, User $u) => $this->postConfirmation($u, $o), fn () => $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Selesai)],
            'uploadConfirmation' => ['maintenance.confirmation.upload', fn (PurchaseOrder $o, User $u) => $this->postScan($u, $o), function () use ($lifecycle) {
                $o = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Selesai);
                $lifecycle->issueConfirmation($o, $o->revision, $this->poUser('inventaris'), 'Budi');

                return $o;
            }],
        ];

        foreach ($cases as $method => [$action, $send, $build]) {
            $only = $this->userWithRole($this->tenant, $this->roleWith('hanya_aksi_'.$method, [$action]));
            $viewOnly = $this->userWithRole($this->tenant, $this->roleWith('hanya_lihat_'.$method, ['maintenance.view']));
            $both = $this->userWithRole($this->tenant, $this->roleWith('keduanya_'.$method, [$action, 'maintenance.view']));

            $order = $build();
            $send($order, $only)->assertForbidden();
            $send($order, $viewOnly)->assertForbidden();
            $send($order, $both)->assertOk();
        }
    }

    public function test_h5_a_missing_foreign_or_signed_kind_path_is_not_found(): void
    {
        $admin = $this->poUser('admin');
        $selesai = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Selesai);
        $this->as($admin)->get(route('purchase-orders.confirmation.file', $selesai))->assertNotFound();

        $closed = $this->makeClosedPo([$this->poAsset()]);
        $other = $this->makeClosedPo([$this->poAsset()]);
        $this->as($admin)->get(route('purchase-orders.confirmation.file', $closed))->assertOk();

        // Jalur Konfirmasi milik PO lain (berkas ada) tidak disajikan untuk PO ini.
        DB::table('purchase_orders')->where('id', $closed->id)->update(['confirmation_scan_path' => $this->row($other)->confirmation_scan_path]);
        $this->as($admin)->get(route('purchase-orders.confirmation.file', $closed))->assertNotFound();
        $this->as($admin)->get(route('purchase-orders.confirmation.file', $other))->assertOk();

        // Berkas yang hilang dari disk.
        Storage::disk(PurchaseOrderFiles::disk())->delete($this->row($other)->confirmation_scan_path);
        $this->as($admin)->get(route('purchase-orders.confirmation.file', $other))->assertNotFound();
    }
}
