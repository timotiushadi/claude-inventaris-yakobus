<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Enums\PurchaseOrderType;
use App\Exceptions\PurchaseOrderException;
use App\Models\Asset;
use App\Models\Borrower;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderStatusEvent;
use App\Models\User;
use App\Support\Assets\AssetLoanRecorder;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\Tenancy\TenantContext;
use App\Support\Transfers\InterTenantGrantor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\TestCase;

/**
 * Checkpoint 6.6b, E7 sampai E19 -- muatan Detail PO untuk dokumen (SCR-G06/G08/G15): kunci `purchase_order` dan `can`
 * (himpunan PERSIS), matriks peran x status, petunjuk penghalang Terbit (`issue_blocked_reason`, satu sumber teks dan
 * urutan dengan penolak server, hanya bagi yang dapat menerbitkan dan tanpa kueri sia-sia), `issued_at`/`cancellation`
 * dari event, `issue_limits` dari konfigurasi, serta kontrak jawaban yang diandalkan dialog (konflik Inertia = 302 +
 * toast, 413, pesan ukuran). Aset penghalang dibangun lewat penulis resmi.
 */
class PurchaseOrderDocumentScreenTest extends TestCase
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

    /**
     * @return array<string, mixed> props Detail PO
     */
    private function showProps(PurchaseOrder $order, ?User $user = null): array
    {
        $props = [];
        $this->as($user ?? $this->poUser())->get(route('purchase-orders.show', $order))->assertOk()
            ->assertInertia(function (Assert $page) use (&$props): void {
                $props = $page->toArray()['props'];
            });

        return $props;
    }

    private function signed(int $kb = 20): UploadedFile
    {
        return UploadedFile::fake()->create('po-ttd.pdf', $kb, 'application/pdf');
    }

    private function lifecycle(): PurchaseOrderLifecycle
    {
        return app(PurchaseOrderLifecycle::class);
    }

    private function insidentalDraft(?array $assets = null): PurchaseOrder
    {
        return $this->poWriter()->create(
            $this->poPayload($assets ?? [$this->poAsset()], ['po_type' => PurchaseOrderType::Insidental->value, 'problem_description' => 'AC bocor']),
            UploadedFile::fake()->create('penawaran.pdf', 20, 'application/pdf'),
            $this->poUser(),
        );
    }

    private function loanOf(Asset $asset): void
    {
        app(AssetLoanRecorder::class)->record($asset, Borrower::factory()->create(['tenant_id' => $this->tenant->id])->id, '2026-10-15', '2026-10-18', null, $this->poUser());
    }

    private function setStatus(Asset $asset, string $statusCode): void
    {
        Asset::unlocking(['master_status_id'], fn () => Asset::query()->findOrFail($asset->id)->forceFill(['master_status_id' => $this->statusOf($statusCode)->id])->save());
    }

    private function setOnLoanFlag(Asset $asset): void
    {
        Asset::unlocking(['is_on_loan'], fn () => Asset::query()->findOrFail($asset->id)->forceFill(['is_on_loan' => true])->save());
    }

    /**
     * @return array<string, PurchaseOrder> satu PO per status tersimpan
     */
    private function orderPerStatus(): array
    {
        $user = $this->poUser();
        $orders = [
            'draft' => $this->makeDraft([$this->poAsset()]),
            'terbit' => $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Terbit),
            'dalam_pengerjaan' => $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::DalamPengerjaan),
            'selesai' => $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Selesai),
        ];
        $orders['ditutup'] = $this->makeClosedPo([$this->poAsset()]);
        $orders['dibatalkan'] = $this->probe()->move($this->makeDraft([$this->poAsset()]), PurchaseOrderStatus::Dibatalkan, $user, note: 'batal');

        return $orders;
    }

    /**
     * E7
     */
    public function test_e7_the_detail_carries_exactly_the_document_keys_and_no_file_path(): void
    {
        $order = $this->insidentalDraft();
        $this->assertNotNull($order->offer_path);

        $props = $this->showProps($order);
        $orderKeys = array_keys($props['purchase_order']);
        sort($orderKeys);
        $canKeys = array_keys($props['can']);
        sort($canKeys);

        // 6.11b: + `has_confirmation_scan` (boolean; jalur scan Konfirmasi tidak pernah dikirim) -> 17 kunci; 6.11d: + `payment_status` bagi pemegang viewPayments (Admin) -> 18.
        $this->assertCount(18, $orderKeys);
        $this->assertSame(['created_at', 'has_confirmation_scan', 'has_offer', 'has_signed_scan', 'id', 'issued_at', 'mitra', 'note', 'payment_status', 'planned_end_date', 'planned_start_date', 'po_number', 'po_type', 'problem_description', 'revision', 'status', 'subject', 'total_value'], $orderKeys);
        $this->assertSame(['cancel', 'complete', 'issue', 'issue_confirmation', 'manage_work_sessions', 'print', 'print_confirmation', 'update_draft', 'upload_confirmation', 'view_asset', 'view_crosscheck', 'view_documents', 'view_status_proposals'], $canKeys);

        foreach (['issue_blocked_reason', 'issue_limits', 'cancellation'] as $key) {
            $this->assertArrayHasKey($key, $props, $key);
        }

        $json = json_encode($props, JSON_THROW_ON_ERROR);

        foreach (['offer_path', 'signed_scan_path', $order->offer_path] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }

        // Setelah Terbit jalur berkas ber-TTD juga tidak terkirim.
        $issued = $this->lifecycle()->issueWithUpload($order, $this->signed(), 1, $this->poUser());
        $this->assertStringNotContainsString((string) $issued->signed_scan_path, json_encode($this->showProps($issued), JSON_THROW_ON_ERROR));
    }

    /**
     * E8
     */
    public function test_e8_the_can_flags_follow_role_and_status(): void
    {
        $orders = $this->orderPerStatus();
        $cancellable = ['draft', 'terbit', 'dalam_pengerjaan'];

        foreach (['admin', 'inventaris', 'sarpras', 'bendahara'] as $role) {
            $user = $this->poUser($role);

            foreach ($orders as $status => $order) {
                $can = $this->showProps($order, $user)['can'];

                $this->assertSame(in_array($role, ['admin', 'inventaris'], true) && $status === 'draft', $can['issue'], "issue {$role}/{$status}");
                $this->assertSame(in_array($role, ['admin', 'inventaris', 'sarpras'], true) && in_array($status, $cancellable, true), $can['cancel'], "cancel {$role}/{$status}");
                $this->assertTrue($can['print'], "print {$role}/{$status}");
                $this->assertTrue($can['view_documents'], "view_documents {$role}/{$status}");
            }
        }
    }

    /**
     * E9
     */
    public function test_e9_the_hint_and_the_limits_are_computed_only_for_who_can_issue_and_cost_no_queries_otherwise(): void
    {
        $loaned = $this->poAsset();
        $draft = $this->makeDraft([$loaned]);
        $this->loanOf($loaned);
        $issued = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Terbit);

        $queries = function (PurchaseOrder $order, User $user): array {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $props = $this->showProps($order, $user);
            DB::disableQueryLog();

            return [$props, array_column(DB::getQueryLog(), 'query')];
        };

        // Kontrol positif: pemegang `issue` pada Draft mendapat petunjuk dan batas, dan kueri peminjaman memang terjadi.
        [$admin, $adminSql] = $queries($draft, $this->poUser('admin'));
        $this->assertNotNull($admin['issue_blocked_reason']);
        $this->assertNotNull($admin['issue_limits']);
        $this->assertNotEmpty(array_filter($adminSql, fn (string $sql): bool => str_contains($sql, 'asset_loans')));

        foreach ([[$draft, 'sarpras'], [$draft, 'bendahara'], [$issued, 'admin']] as [$order, $role]) {
            [$props, $sql] = $queries($order, $this->poUser($role));

            $this->assertNull($props['issue_blocked_reason'], "petunjuk {$role}/{$order->status->value}");
            $this->assertNull($props['issue_limits'], "batas {$role}/{$order->status->value}");
            $this->assertSame([], array_values(array_filter($sql, fn (string $query): bool => str_contains($query, 'asset_loans') || str_contains($query, 'inter_tenant_transfers'))), "kueri sia-sia {$role}/{$order->status->value}");
        }
    }

    /**
     * E10
     */
    public function test_e10_the_hint_gives_the_exact_server_text_for_every_blocking_condition(): void
    {
        $admin = $this->poUser();

        $owned = $this->poAsset();
        $ownedDraft = $this->makeDraft([$owned]);
        $this->setStatus($owned, 'HILANG');

        $loaned = $this->poAsset();
        $loanedDraft = $this->makeDraft([$loaned]);
        $this->loanOf($loaned);

        $stuck = $this->poAsset();
        $stuckDraft = $this->makeDraft([$stuck]);
        $this->setOnLoanFlag($stuck);

        $granted = $this->poAsset();
        $grantedDraft = $this->makeDraft([$granted]);
        app(InterTenantGrantor::class)->request($granted, $this->other, $admin);

        $claimed = $this->poAsset();
        $claimedDraft = $this->makeDraft([$claimed]);
        $this->probe()->move($this->makeDraft([$claimed]), PurchaseOrderStatus::Terbit, $admin);

        $partner = Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'is_active' => true]);
        $mitraDraft = $this->makeDraft([$this->poAsset()], ['mitra_id' => $partner->id]);
        $partner->forceFill(['is_active' => false])->save();

        $free = $this->makeDraft([$this->poAsset()]);

        $expected = [
            [$ownedDraft, PurchaseOrderException::REASON_ASSET_LOCKED, $owned],
            [$loanedDraft, PurchaseOrderException::REASON_ASSET_ON_LOAN, $loaned],
            [$stuckDraft, PurchaseOrderException::REASON_ASSET_ON_LOAN, $stuck],
            [$grantedDraft, PurchaseOrderException::REASON_ASSET_GRANT_OPEN, $granted],
            [$claimedDraft, PurchaseOrderException::REASON_ASSET_IN_ACTIVE_PO, $claimed],
            [$mitraDraft, PurchaseOrderException::REASON_MITRA_UNAVAILABLE, null],
        ];

        foreach ($expected as [$draft, $reason, $asset]) {
            $this->assertSame(PurchaseOrderException::messageWithAsset($reason, $asset?->asset_number), $this->showProps($draft)['issue_blocked_reason'], $reason);
        }

        $this->assertStringNotContainsString(__('validation.custom.purchase_order.asset_ref', ['asset' => '']), (string) $this->showProps($mitraDraft)['issue_blocked_reason'], 'Mitra tanpa rujukan aset.');
        $this->assertNull($this->showProps($free)['issue_blocked_reason'], 'Kontrol positif: PO bebas tanpa petunjuk.');
    }

    /**
     * E11
     */
    public function test_e11_the_hint_names_the_same_asset_as_the_server_rejection(): void
    {
        $admin = $this->poUser();

        // (a) Id dipaksa: L dipinjam (id terkecil), M hibah (id terbesar, dibuat lebih dulu).
        $granted = $this->poAsset(overrides: ['id' => 'ffffffff-ffff-7fff-8fff-ffffffffffff']);
        $loaned = $this->poAsset(overrides: ['id' => '00000000-0000-7000-8000-000000000001']);
        $draft = $this->makeDraft([$granted, $loaned]);
        // Penulis Draft menyisip baris menurut id aset, jadi urutan `items` sama dengan urutan kunci. Id baris L
        // dibuat PALING BESAR supaya urutan masukan berbeda dari urutan kunci dan hanya pengurutan petunjuk yang menolong.
        DB::table('purchase_order_items')->where('asset_id', $loaned->id)->update(['id' => 'ffffffff-ffff-7fff-8fff-fffffffffff0']);
        $this->loanOf($loaned);
        app(InterTenantGrantor::class)->request($granted, $this->other, $admin);

        $hint = $this->showProps($draft)['issue_blocked_reason'];
        $this->assertSame(PurchaseOrderException::messageWithAsset(PurchaseOrderException::REASON_ASSET_ON_LOAN, $loaned->asset_number), $hint);

        $this->as($admin)->post(route('purchase-orders.issue.store', $draft), ['signed_scan' => $this->signed(), 'expected_revision' => $draft->revision], ['X-Inertia' => 'true'])
            ->assertSessionHasErrors(['issue' => $hint]);

        // (b) P (id terkecil) dipinjam, Q (id terbesar) sudah dalam PO aktif lain: klaim PO lebih dulu dari aturan bisnis.
        $q = $this->poAsset(overrides: ['id' => 'ffffffff-ffff-7fff-8fff-fffffffffffe']);
        $p = $this->poAsset(overrides: ['id' => '00000000-0000-7000-8000-000000000002']);
        $second = $this->makeDraft([$p, $q]);
        $this->probe()->move($this->makeDraft([$q]), PurchaseOrderStatus::Terbit, $admin);
        $this->loanOf($p);

        $hint = $this->showProps($second)['issue_blocked_reason'];
        $this->assertSame(PurchaseOrderException::messageWithAsset(PurchaseOrderException::REASON_ASSET_IN_ACTIVE_PO, $q->asset_number), $hint);
        $this->assertStringNotContainsString($p->asset_number, $hint);

        $this->as($admin)->post(route('purchase-orders.issue.store', $second), ['signed_scan' => $this->signed(), 'expected_revision' => $second->revision], ['X-Inertia' => 'true'])
            ->assertStatus(302);
        $toast = session('inertia.flash_data.toast.message');
        $this->assertStringContainsString($q->asset_number, $toast);
        $this->assertStringNotContainsString($p->asset_number, $toast);
        // Dua sumber teks (flash konflik vs petunjuk): hari ini identik; bila menyimpang, test ini memberi tahu.
        $this->assertSame($hint, $toast);
    }

    /**
     * E12
     */
    public function test_e12_the_hint_query_count_does_not_grow_with_the_number_of_assets(): void
    {
        $oneAsset = $this->poAsset();
        $one = $this->makeDraft([$oneAsset]);
        $this->loanOf($oneAsset);

        $assets = array_map(fn () => $this->poAsset(), range(1, 10));
        $many = $this->makeDraft($assets);

        foreach (array_slice($assets, 0, 4) as $asset) {
            $this->loanOf($asset);
        }

        $this->setOnLoanFlag($assets[4]);
        $this->setStatus($assets[5], 'HILANG');

        $count = function (PurchaseOrder $order): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $props = $this->showProps($order);
            DB::disableQueryLog();
            $this->assertNotNull($props['issue_blocked_reason']);

            return count(DB::getQueryLog());
        };

        $this->assertSame($count($one), $count($many));
    }

    /**
     * E13
     */
    public function test_e13_issued_at_and_the_cancellation_come_from_the_events_without_the_actor(): void
    {
        $user = $this->poUser('inventaris');
        DB::table('users')->where('id', $user->id)->update(['name' => 'Pembatal Unik Abc']);
        $order = $this->insidentalDraft();

        $before = $this->showProps($order, $user);
        $this->assertFalse($before['purchase_order']['has_signed_scan']);
        $this->assertNull($before['purchase_order']['issued_at']);
        $this->assertNull($before['cancellation']);

        $this->travel(2)->hours();
        $this->as($user)->post(route('purchase-orders.issue.store', $order), ['signed_scan' => $this->signed(), 'expected_revision' => 1], ['X-Inertia' => 'true'])->assertStatus(303);

        $event = PurchaseOrderStatusEvent::query()->where('purchase_order_id', $order->id)->where('to_status', PurchaseOrderStatus::Terbit->value)->firstOrFail();
        $afterIssue = $this->showProps($order, $user);

        $this->assertTrue($afterIssue['purchase_order']['has_signed_scan']);
        $this->assertSame($event->created_at->toIso8601String(), $afterIssue['purchase_order']['issued_at']);
        $this->assertNotSame($afterIssue['purchase_order']['created_at'], $afterIssue['purchase_order']['issued_at'], 'issued_at bukan created_at PO.');
        $this->assertNull($afterIssue['cancellation']);

        $this->travel(1)->hours();
        $this->as($user)->post(route('purchase-orders.cancellation.store', $order), ['reason' => '  salah vendor  ', 'expected_revision' => 2], ['X-Inertia' => 'true'])->assertStatus(303);

        $props = $this->showProps($order, $user);
        $keys = array_keys($props['cancellation']);
        sort($keys);
        $cancelEvent = PurchaseOrderStatusEvent::query()->where('purchase_order_id', $order->id)->where('to_status', PurchaseOrderStatus::Dibatalkan->value)->firstOrFail();

        $this->assertSame(['cancelled_at', 'reason'], $keys);
        $this->assertSame('salah vendor', $props['cancellation']['reason']);
        $this->assertSame($cancelEvent->created_at->toIso8601String(), $props['cancellation']['cancelled_at']);
        $this->assertSame($event->created_at->toIso8601String(), $props['purchase_order']['issued_at'], 'issued_at tetap sesudah batal.');

        $json = json_encode([$props['cancellation'], $props['purchase_order']], JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('Pembatal Unik Abc', $json);
        $this->assertStringNotContainsString($user->id, $json);
    }

    /**
     * E14
     */
    public function test_e14_the_issue_limits_follow_the_configuration(): void
    {
        $order = $this->makeDraft([$this->poAsset()]);
        $this->assertSame(['max_kb' => 10240, 'extensions' => ['pdf', 'jpg', 'jpeg', 'png']], $this->showProps($order)['issue_limits']);

        config(['inventory.purchase_order_signed.max_kb' => 2048]);

        $this->assertSame(['max_kb' => 2048, 'extensions' => ['pdf', 'jpg', 'jpeg', 'png']], $this->showProps($order)['issue_limits']);
    }

    /**
     * E16 (kontrak yang diandalkan dialog: permintaan melebihi `post_max_size` dijawab 413 sebelum sesi dan CSRF)
     */
    public function test_e16_a_request_larger_than_post_max_size_is_answered_413(): void
    {
        if (in_array(trim((string) ini_get('post_max_size')), ['', '0', '-1'], true)) {
            $this->markTestSkipped('post_max_size = 0 (tanpa batas): permintaan tidak pernah dijawab 413 oleh PHP.');
        }

        $order = $this->makeDraft([$this->poAsset()]);

        $this->as($this->poUser())->call('POST', route('purchase-orders.issue.store', $order), [], [], [], [
            'CONTENT_LENGTH' => 3 * 1024 * 1024 * 1024,
            'HTTP_X_INERTIA' => 'true',
        ])->assertStatus(413);
        $this->assertSame(PurchaseOrderStatus::Draft, PurchaseOrder::query()->findOrFail($order->id)->status);
    }

    /**
     * E17 (kontrak aturan tutup dialog: konflik Inertia = 302 ke Referer + toast info, bukan 409)
     */
    public function test_e17_a_conflict_on_an_inertia_request_is_a_302_with_an_info_toast_not_a_409(): void
    {
        $user = $this->poUser();
        $order = $this->makeDraft([$this->poAsset()]);
        $detail = route('purchase-orders.show', $order);

        $this->as($user)->withHeader('Referer', $detail)
            ->post(route('purchase-orders.issue.store', $order), ['signed_scan' => $this->signed(), 'expected_revision' => 9], ['X-Inertia' => 'true'])
            ->assertStatus(302)->assertRedirect($detail);
        $this->assertSame('info', session('inertia.flash_data.toast.type'));
        $this->assertSame(__('ui.purchase_order.flash.'.PurchaseOrderException::REASON_STALE_REVISION), session('inertia.flash_data.toast.message'));

        $cancelled = $this->lifecycle()->cancel($order, 'batal', 1, $user);
        $this->as($user)->withHeader('Referer', $detail)
            ->post(route('purchase-orders.cancellation.store', $order), ['reason' => 'lagi', 'expected_revision' => $cancelled->revision], ['X-Inertia' => 'true'])
            ->assertStatus(302)->assertRedirect($detail);
        $this->assertSame('info', session('inertia.flash_data.toast.type'));
        $this->assertSame(__('ui.purchase_order.flash.'.PurchaseOrderException::REASON_TRANSITION_NOT_ALLOWED), session('inertia.flash_data.toast.message'));
    }

    /**
     * E18
     */
    public function test_e18_the_print_route_exists_with_the_expected_path_and_refuses_a_non_uuid_segment(): void
    {
        $order = $this->makeDraft([$this->poAsset()]);

        $this->assertStringEndsWith('/purchase-orders/'.$order->id.'/print', route('purchase-orders.print', $order));
        // Tanpa batasan UUID di rute, segmen sembarang tetap 404 lewat binding; batasannya sendiri dijaga di sini.
        $this->assertArrayHasKey('purchaseOrder', app('router')->getRoutes()->getByName('purchase-orders.print')->wheres);
        $this->as($this->poUser())->get('/purchase-orders/bukan-uuid/print')->assertNotFound();
        $this->as($this->poUser())->get(route('purchase-orders.print', $order))->assertOk();
    }

    /**
     * E19
     */
    public function test_e19_an_upload_the_server_could_not_receive_is_answered_with_the_size_message(): void
    {
        $order = $this->makeDraft([$this->poAsset()]);
        $path = tempnam(sys_get_temp_dir(), 'po');
        file_put_contents($path, '%PDF');
        $broken = new UploadedFile($path, 'po-ttd.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE, true);

        $response = $this->as($this->poUser())->post(route('purchase-orders.issue.store', $order), ['signed_scan' => $broken, 'expected_revision' => 1], ['Accept' => 'application/json']);

        $response->assertUnprocessable();
        $this->assertSame([__('validation.custom.purchase_order_form.signed_scan_size', ['max' => 10])], $response->json('errors.signed_scan'));
        $this->assertSame(PurchaseOrderStatus::Draft, PurchaseOrder::query()->findOrFail($order->id)->status);
        @unlink($path);
    }
}
