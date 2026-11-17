<?php

namespace Tests\Feature\VendorProposals;

use App\Exceptions\VendorProposalException;
use App\Models\MasterStatus;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\VendorStatusProposal;
use App\Models\WorkSession;
use App\Support\Assets\AssetStatusChanger;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\Tenancy\TenantContext;
use App\Support\VendorProposals\VendorProposalDecider;
use Carbon\CarbonImmutable;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsVendorWork;
use Tests\Concerns\CapturesLogRecords;
use Tests\TestCase;

/**
 * Rute petugas Setujui dan Tolak usulan status vendor (checkpoint 6.9b-2 tahap 1; katalog S15 sampai S24, rencana
 * `docs/handoff/2026-11-17-fase-6-9b2-rencana.md` §2 C4-C5, §3 D2). Pemutus SUNGGUHAN, PO aktif SUNGGUHAN (klaim lewat inti
 * Lifecycle), hasil dibaca dari database. Kolom "foto" dan "tab Detail PO" pada S15 ditambahkan di tahap 2.
 */
class StatusProposalHttpTest extends TestCase
{
    use BuildsVendorWork, CapturesLogRecords, RefreshDatabase;

    private const ROLES = ['admin', 'inventaris', 'sarpras', 'bendahara', 'sekretariat', 'romo', 'auditor'];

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

    private function officer(): User
    {
        return $this->poUser('inventaris');
    }

    private function as(User $user, ?string $tenantId = null): static
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $tenantId ?? $this->tenant->id]);
    }

    /**
     * PO aktif dengan `$count` aset yang dimulai dan masing-masing diusulkan ke `$targetCode`.
     *
     * @return array{order: PurchaseOrder, session: WorkSession, assets: list<string>, proposals: list<VendorStatusProposal>}
     */
    private function pendingWorld(int $count = 1, ?string $targetCode = null): array
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld($count);
        $proposals = [];
        // Status tujuan sendiri per dunia: kasus yang menonaktifkan status tidak boleh merembet ke dunia lain.
        $targetId = $targetCode === null ? MasterStatus::factory()->create()->id : $this->statusOf($targetCode)->id;

        foreach ($assets as $asset) {
            $this->startAsset($session, $asset);
            $proposals[] = $this->recorder()->propose($session->id, $this->hashOf($session), $asset, ['status_id' => $targetId, 'note' => 'Catatan vendor'], CarbonImmutable::now('UTC'));
        }

        return ['order' => $order, 'session' => $session, 'assets' => $assets, 'proposals' => $proposals];
    }

    private function url(string $action, PurchaseOrder $order, VendorStatusProposal $proposal): string
    {
        return route("purchase-orders.status-proposals.{$action}", [$order, $proposal]);
    }

    private function showUrl(PurchaseOrder $order): string
    {
        return route('purchase-orders.show', $order);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(): array
    {
        return [
            'proposals' => DB::table('vendor_status_proposals')->get()->map(fn (object $row): array => (array) $row)->all(),
            'histories' => DB::table('asset_status_histories')->get()->map(fn (object $row): array => (array) $row)->all(),
            'follow_ups' => DB::table('follow_up_items')->get()->map(fn (object $row): array => (array) $row)->all(),
            'assets' => DB::table('assets')->get()->map(fn (object $row): array => (array) $row)->all(),
        ];
    }

    private function assertInfoToast(TestResponse $response, string $reason): void
    {
        $response->assertSessionHas('inertia.flash_data.toast.type', 'info')
            ->assertSessionHas('inertia.flash_data.toast.message', __("ui.status_proposal.flash.{$reason}"));
    }

    /**
     * S15. Hanya Inventaris yang boleh memutuskan; peran lain 403 tanpa mengubah database; kontrol positif wajib.
     */
    public function test_s15_only_the_inventory_role_may_decide_and_every_other_role_gets_403_without_a_write(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets, 'proposals' => [$toApprove, $toReject]] = $this->pendingWorld(2);
        $photo = $this->addPhotoFor($session, $assets[0]);
        $photoUrl = route('purchase-orders.vendor-photos.show', [$order, $photo->id]);
        $before = $this->snapshot();

        foreach (self::ROLES as $role) {
            if ($role === 'inventaris') {
                continue;
            }

            $user = $this->poUser($role);
            $this->as($user)->get($photoUrl)->assertForbidden();
            $detail = $this->as($user)->get($this->showUrl($order));

            if ($detail->getStatusCode() === 200) {
                $detail->assertInertia(fn ($page) => $page->where('can.view_status_proposals', false)->where('status_proposals', null)->etc());
                $this->assertNotContains('status_proposals', $detail->inertiaProps('tabs'), $role);
            }

            foreach (['approve', 'reject'] as $action) {
                $this->as($user)->post($this->url($action, $order, $toApprove), ['note' => 'Catatan'])->assertForbidden();
                $this->as($user)->postJson($this->url($action, $order, $toReject), ['note' => 'Catatan'])->assertForbidden();
            }
        }

        $this->assertSame($before, $this->snapshot(), 'Penolakan 403 tidak boleh mengubah apa pun.');

        // Kontrol positif: Inventaris berhasil pada kedua rute, foto 200, dan tab ada.
        $inventaris = $this->poUser('inventaris');
        $this->as($inventaris)->get($photoUrl)->assertOk();
        $this->assertContains('status_proposals', $this->as($inventaris)->get($this->showUrl($order))->inertiaProps('tabs'));
        $this->as($inventaris)->post($this->url('approve', $order, $toApprove), ['note' => 'Disetujui'])->assertStatus(303);
        $this->as($inventaris)->post($this->url('reject', $order, $toReject), ['note' => 'Ditolak'])->assertStatus(303);
        $this->assertSame(['disetujui', 'ditolak'], DB::table('vendor_status_proposals')->orderBy('created_at')->orderBy('id')->pluck('decision')->sort()->values()->all());
    }

    public function test_s16_approving_redirects_with_a_success_toast_and_changes_the_status_while_the_asset_stays_in_the_order(): void
    {
        ['order' => $order, 'assets' => [$number], 'proposals' => [$proposal]] = $this->pendingWorld();
        $before = DB::table('assets')->where('asset_number', $number)->first();
        $this->assertSame($order->id, $before->active_purchase_order_id, 'Prasyarat: aset dalam PO aktif sungguhan.');

        $response = $this->as($this->officer())->from($this->showUrl($order))->post($this->url('approve', $order, $proposal), ['note' => '  Kondisi dicek  ']);

        $response->assertRedirect($this->showUrl($order))->assertStatus(303)
            ->assertSessionHas('inertia.flash_data.toast.type', 'success')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.status_proposal.flash.approved'));
        $after = DB::table('assets')->where('asset_number', $number)->first();
        $this->assertSame($proposal->proposed_status_id, $after->master_status_id);
        $this->assertSame($before->active_purchase_order_id, $after->active_purchase_order_id, 'Penanda PO tidak disentuh.');
        $histories = DB::table('asset_status_histories')->where('asset_id', $before->id)->where('source_type', 'vendor_proposal')->get();
        $this->assertCount(1, $histories);
        $this->assertSame($proposal->id, $histories[0]->source_id);
        $row = DB::table('vendor_status_proposals')->where('id', $proposal->id)->first();
        $this->assertSame('disetujui', $row->decision);
        $this->assertSame('Kondisi dicek', $row->decision_note);
        $this->assertNull($row->pending_asset_id);
        $this->assertNull($row->auto_rejection);
        $this->assertSame(1, DB::table('follow_up_items')->where('vendor_status_proposal_id', $proposal->id)->where('status', 'terbuka')->count());
    }

    public function test_s17_rejecting_keeps_the_status_and_opens_one_follow_up(): void
    {
        ['order' => $order, 'assets' => [$number], 'proposals' => [$proposal]] = $this->pendingWorld();
        $before = DB::table('assets')->where('asset_number', $number)->value('master_status_id');

        $response = $this->as($this->officer())->post($this->url('reject', $order, $proposal), ['note' => 'Tidak perlu']);

        $response->assertStatus(303)
            ->assertSessionHas('inertia.flash_data.toast.type', 'success')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.status_proposal.flash.rejected'));
        $this->assertSame($before, DB::table('assets')->where('asset_number', $number)->value('master_status_id'));
        $this->assertSame(0, DB::table('asset_status_histories')->where('source_type', 'vendor_proposal')->count());
        $row = DB::table('vendor_status_proposals')->where('id', $proposal->id)->first();
        $this->assertSame('ditolak', $row->decision);
        $this->assertNull($row->auto_rejection, 'Penolakan petugas bukan penolakan otomatis.');
        $this->assertSame(1, DB::table('follow_up_items')->count());
    }

    /**
     * S18. Setiap konflik: Inertia = 302 kembali + toast info bertulis `ui.status_proposal.flash.{reason}`; JSON = 409 `{message, reason}`;
     * tidak ada 500 dan database tidak berubah.
     */
    public function test_s18_every_conflict_is_an_info_toast_or_a_409_and_writes_nothing(): void
    {
        $cases = [
            'already_decided (ganda)' => ['already_decided', function (array $w): void {
                $this->as($this->officer())->post($this->url('reject', $w['order'], $w['proposals'][0]), ['note' => 'Pertama'])->assertStatus(303);
            }],
            'already_decided (sesudah Batal sungguhan)' => ['already_decided', function (array $w): void {
                $fresh = PurchaseOrder::query()->findOrFail($w['order']->id);
                app(PurchaseOrderLifecycle::class)->cancel($fresh, 'Dibatalkan uji', $fresh->revision, $this->poUser('admin'));
            }],
            'same_status' => ['same_status', function (array $w): void {
                DB::table('assets')->where('id', $w['proposals'][0]->asset_id)->update(['master_status_id' => $w['proposals'][0]->proposed_status_id]);
            }],
            'status_unavailable' => ['status_unavailable', function (array $w): void {
                DB::table('master_statuses')->where('id', $w['proposals'][0]->proposed_status_id)->update(['is_active' => false]);
            }],
            'asset_locked' => ['asset_locked', function (array $w): void {
                DB::table('assets')->where('id', $w['proposals'][0]->asset_id)->update(['master_status_id' => $this->statusOf('HILANG')->id]);
            }],
            'po_not_active' => ['po_not_active', function (array $w): void {
                DB::table('assets')->where('id', $w['proposals'][0]->asset_id)->update(['active_purchase_order_id' => null]);
            }],
        ];

        foreach ($cases as $label => [$reason, $arrange]) {
            foreach (['inertia', 'json'] as $mode) {
                $w = $this->pendingWorld();
                $this->restoreTenant();
                $arrange($w);
                $before = $this->snapshot();
                $url = $this->url('approve', $w['order'], $w['proposals'][0]);

                if ($mode === 'inertia') {
                    $response = $this->as($this->officer())->from($this->showUrl($w['order']))->post($url, ['note' => 'Setujui']);
                    $response->assertStatus(302)->assertRedirect($this->showUrl($w['order']));
                    $this->assertInfoToast($response, $reason);
                } else {
                    $response = $this->as($this->officer())->postJson($url, ['note' => 'Setujui']);
                    $response->assertStatus(409)->assertExactJson(['message' => __("ui.status_proposal.flash.{$reason}"), 'reason' => $reason]);
                }

                $this->assertSame($before, $this->snapshot(), "{$label} / {$mode}: database tidak boleh berubah.");
            }
        }
    }

    /**
     * Konteks tenant test dipulihkan bila middleware sempat melepasnya.
     */
    private function restoreTenant(): void
    {
        app(TenantContext::class)->set($this->tenant, remember: false);
    }

    /**
     * S19. Catatan tidak sah ditolak SEBELUM transaksi: tidak ada BEGIN dan tidak ada kueri ke `assets`.
     */
    public function test_s19_an_invalid_note_is_refused_before_any_transaction_or_asset_query(): void
    {
        ['order' => $order, 'proposals' => [$proposal]] = $this->pendingWorld();
        $before = $this->snapshot();
        $cases = [
            'kosong' => ['', 'note_required'],
            'spasi' => ['   ', 'note_required'],
            'larik' => [[], 'note_required'],
            'tanpa kunci' => [null, 'note_required'],
            '1001 karakter' => [str_repeat('a', 1001), 'note_too_long'],
        ];

        $events = [];
        Event::listen(TransactionBeginning::class, function () use (&$events): void {
            $events[] = 'BEGIN';
        });
        DB::listen(function ($query) use (&$events): void {
            $events[] = $query->sql;
        });

        foreach ($cases as $label => [$note, $reason]) {
            $body = $note === null ? [] : ['note' => $note];
            $text = __("ui.status_proposal.errors.{$reason}", ['max' => 1000]);
            $events = [];

            $this->as($this->officer())->from($this->showUrl($order))->post($this->url('approve', $order, $proposal), $body)
                ->assertStatus(302)->assertSessionHasErrors(['note' => $text]);
            $this->assertNotContains('BEGIN', $events, "{$label}: tidak boleh membuka transaksi.");
            $this->assertSame([], array_values(array_filter($events, fn (string $sql): bool => str_contains($sql, '"assets"'))), "{$label}: tidak boleh menyentuh assets.");

            $this->as($this->officer())->postJson($this->url('reject', $order, $proposal), $body)
                ->assertStatus(422)->assertJsonValidationErrors(['note']);
            $this->assertSame($before, $this->snapshot(), $label);
        }

        // Pesan khusus bahasa: batas disebut angka sebenarnya.
        $this->assertStringContainsString('1000', __('ui.status_proposal.errors.note_too_long', ['max' => 1000]));
    }

    /**
     * S20. Korban deadlock: Inertia = 303 kembali + toast error; JSON = 409 `concurrency_retry`; satu WARNING per permintaan dengan
     * konteks HANYA id.
     */
    public function test_s20_a_deadlock_victim_gets_a_retry_answer_with_a_warning_that_holds_only_ids(): void
    {
        ['order' => $order, 'proposals' => [$proposal]] = $this->pendingWorld();
        $logs = $this->captureLogRecords();
        // Pemutus tiruan: korban deadlock sebelum menulis apa pun (RefreshDatabase membungkus test dalam transaksi, jadi rollback
        // sebagian tidak teramati; rollback sungguhan dibuktikan test MySQL M140).
        $this->app->instance(VendorProposalDecider::class, new class(app(AssetStatusChanger::class)) extends VendorProposalDecider
        {
            public function approve(VendorStatusProposal $proposal, User $by, string $note): VendorStatusProposal
            {
                throw new DeadlockException('Deadlock found when trying to get lock');
            }

            public function reject(VendorStatusProposal $proposal, User $by, string $note): VendorStatusProposal
            {
                throw new DeadlockException('Deadlock found when trying to get lock');
            }
        });
        $before = $this->snapshot();
        $officer = $this->officer();

        $retry = $this->as($officer)->from($this->showUrl($order))->post($this->url('approve', $order, $proposal), ['note' => 'RAHASIA-CATATAN-PETUGAS']);
        $retry->assertStatus(303)->assertRedirect($this->showUrl($order))
            ->assertSessionHas('inertia.flash_data.toast.type', 'error')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.status_proposal.flash.concurrency_retry'));
        $this->as($officer)->postJson($this->url('reject', $order, $proposal), ['note' => 'RAHASIA-CATATAN-PETUGAS'])
            ->assertStatus(409)->assertExactJson(['message' => __('ui.status_proposal.flash.concurrency_retry'), 'reason' => 'concurrency_retry']);

        $this->assertSame($before, $this->snapshot(), 'Rollback total.');
        $warnings = array_values(array_filter($logs->getRecords(), fn ($r): bool => $r->level->name === 'Warning'));
        $this->assertCount(2, $warnings);

        foreach ($warnings as $warning) {
            $this->assertEqualsCanonicalizing(['action', 'purchase_order_id', 'status_proposal_id', 'user_id', 'exception', 'message'], array_keys($warning->context));
            $this->assertSame($order->id, $warning->context['purchase_order_id']);
            $this->assertSame($proposal->id, $warning->context['status_proposal_id']);
            $this->assertSame($officer->id, $warning->context['user_id']);
            $this->assertStringNotContainsString('RAHASIA-CATATAN-PETUGAS', json_encode($warning->context, JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '');
        }
    }

    /**
     * S21. Isolasi: usulan PO lain (tenant sama), PO/usulan tenant lain, id fiktif = 404; usulan target tetap menunggu.
     */
    public function test_s21_foreign_orders_and_proposals_are_404_and_the_target_stays_pending(): void
    {
        ['order' => $orderA, 'proposals' => [$proposalA]] = $this->pendingWorld();
        ['order' => $orderB, 'proposals' => [$proposalB]] = $this->pendingWorld();
        $this->assertSame(2, DB::table('vendor_status_proposals')->where('decision', 'menunggu')->count(), 'Prasyarat: dua usulan menunggu ada.');
        $inventaris = $this->officer();
        $outsider = $this->poUser('inventaris', $this->other);
        $fictional = '00000000-0000-7000-8000-000000000000';
        $before = $this->snapshot();

        foreach (['approve', 'reject'] as $action) {
            // Usulan PO B lewat PO A (tenant sama): scopeBindings.
            $this->as($inventaris)->post($this->url($action, $orderA, $proposalB), ['note' => 'x'])->assertNotFound();
            $this->as($inventaris)->postJson($this->url($action, $orderB, $proposalA), ['note' => 'x'])->assertNotFound();
            // Id fiktif dan bukan uuid.
            $this->as($inventaris)->post(route("purchase-orders.status-proposals.{$action}", [$orderA, $fictional]), ['note' => 'x'])->assertNotFound();
            $this->as($inventaris)->post(route("purchase-orders.status-proposals.{$action}", [$fictional, $proposalA]), ['note' => 'x'])->assertNotFound();
            $this->as($inventaris)->post("/purchase-orders/{$orderA->id}/status-proposals/bukan-uuid/{$action}", ['note' => 'x'])->assertNotFound();
            // Pengguna tenant lain terhadap PO dan usulan SY.
            $this->as($outsider, $this->other->id)->post($this->url($action, $orderA, $proposalA), ['note' => 'x'])->assertNotFound();
            $this->as($outsider, $this->other->id)->postJson($this->url($action, $orderB, $proposalB), ['note' => 'x'])->assertNotFound();
        }

        $this->assertSame($before, $this->snapshot());
        $this->assertSame(2, DB::table('vendor_status_proposals')->where('decision', 'menunggu')->count(), 'Kedua usulan tetap menunggu.');

        // Kontrol positif: pasangan yang benar diterima.
        $this->as($inventaris)->post($this->url('approve', $orderA, $proposalA), ['note' => 'Sah'])->assertStatus(303);
    }

    public function test_s22_handled_rejections_are_one_info_line_with_only_the_reason_and_a_null_reason_is_an_error(): void
    {
        ['order' => $order, 'proposals' => [$proposal]] = $this->pendingWorld();
        $logs = $this->captureLogRecords();
        $officer = $this->officer();

        $this->as($officer)->postJson($this->url('reject', $order, $proposal), ['note' => 'RAHASIA-CATATAN-PETUGAS'])->assertOk();
        $this->as($officer)->postJson($this->url('reject', $order, $proposal), ['note' => 'RAHASIA-CATATAN-PETUGAS'])->assertStatus(409);
        $this->as($officer)->postJson($this->url('approve', $order, $proposal), ['note' => ''])->assertStatus(422);

        $infos = array_values(array_filter($logs->getRecords(), fn ($r): bool => $r->level->name === 'Info' && array_key_exists('reason', $r->context)));
        $this->assertSame(['already_decided', 'note_required'], array_map(fn ($r): string => $r->context['reason'], $infos));

        foreach ($infos as $info) {
            $this->assertSame(['reason'], array_keys($info->context));
            $this->assertStringNotContainsString('RAHASIA-CATATAN-PETUGAS', $info->message.json_encode($info->context));
        }

        $this->assertSame([], array_filter($logs->getRecords(), fn ($r): bool => $r->level->name === 'Error'));
        $this->assertTrue((new VendorProposalException('x', VendorProposalException::REASON_ALREADY_DECIDED))->report());
        $this->assertFalse((new VendorProposalException('penjaga model'))->report(), 'Tanpa alasan: tetap dilaporkan sebagai galat.');
        $this->assertNull((new VendorProposalException('penjaga model'))->render(request()), 'Tanpa alasan: tidak dirender khusus.');
    }

    /**
     * S23 (B18 petugas). Setujui: urutan pernyataan sesudah BEGIN = aset lalu usulan; savepoint changer terlihat sebagai
     * TransactionBeginning kedua; tidak ada kueri ke `purchase_orders` atau `work_sessions` di dalam transaksi.
     */
    public function test_s23_approve_starts_on_the_asset_then_the_proposal_and_never_touches_the_order_or_the_session(): void
    {
        ['order' => $order, 'proposals' => [$proposal]] = $this->pendingWorld();
        $events = [];
        Event::listen(TransactionBeginning::class, function () use (&$events): void {
            $events[] = 'BEGIN';
        });
        DB::listen(function ($query) use (&$events): void {
            $events[] = $query->sql;
        });
        $officer = $this->officer();
        $this->as($officer)->get($this->showUrl($order));
        $events = [];

        $this->as($officer)->post($this->url('approve', $order, $proposal), ['note' => 'Disetujui'])->assertStatus(303);

        $begins = array_keys($events, 'BEGIN', true);
        $this->assertCount(2, $begins, 'Satu transaksi luar dan satu savepoint changer.');
        $this->assertStringContainsString('from "assets"', $events[$begins[0] + 1] ?? '', 'Pernyataan pertama sesudah BEGIN.');
        $this->assertStringContainsString('from "vendor_status_proposals"', $events[$begins[0] + 2] ?? '', 'Pernyataan kedua.');

        $inside = array_slice($events, $begins[0]);
        $touched = array_values(array_filter($inside, fn (string $sql): bool => str_contains($sql, 'from "purchase_orders"') || str_contains($sql, 'from "work_sessions"') || str_contains($sql, 'update "purchase_orders"') || str_contains($sql, 'update "work_sessions"')));
        $this->assertSame([], $touched, 'Pemutus tidak pernah mengunci PO atau sesi.');
    }

    public function test_s24_the_asset_detail_timeline_shows_the_vendor_proposal_source(): void
    {
        ['order' => $order, 'assets' => [$number], 'proposals' => [$proposal]] = $this->pendingWorld();
        $officer = $this->officer();

        $this->as($officer)->post($this->url('approve', $order, $proposal), ['note' => 'Disetujui'])->assertStatus(303);

        $this->as($officer)->get(route('assets.show', $proposal->asset_id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('status_history.0.source', 'vendor_proposal')->where('status_history.0.note', 'Disetujui'));
        $this->assertNotNull($number);
    }
}
