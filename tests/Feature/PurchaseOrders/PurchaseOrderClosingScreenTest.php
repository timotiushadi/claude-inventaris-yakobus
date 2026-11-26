<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Enums\WorkSessionCloseReason;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use App\Models\WorkSession;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\TestCase;

/**
 * Checkpoint 6.11b (tingkat B), sisi server layar: tab Crosscheck (SCR-G14), kapabilitas aksi header per status dan peran,
 * `confirmation`, dan halaman cetak Draft Konfirmasi (SCR-G12). Semua lewat penulis dan pintu resmi (helper
 * {@see BuildsPurchaseOrders}); props dibaca dari respons Inertia nyata. Data sengaja berbeda per baris PO supaya kunci payload
 * tidak lulus palsu pada nilai kosong.
 */
class PurchaseOrderClosingScreenTest extends TestCase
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

    /**
     * @return array<string, mixed>
     */
    private function props(string $role, PurchaseOrder $order): array
    {
        $props = [];

        $this->actingAs($this->poUser($role))->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->get(route('purchase-orders.show', $order))->assertOk()
            ->assertInertia(function (Assert $page) use (&$props): void {
                $props = $page->toArray()['props'];
            });

        return $props;
    }

    private function inProgress(int $assets = 2): PurchaseOrder
    {
        return $this->makeActivePo(array_map(fn (): object => $this->poAsset(), range(1, $assets)), PurchaseOrderStatus::DalamPengerjaan);
    }

    /**
     * PO Selesai (crosscheck lolos) yang Draft Konfirmasinya belum terbit.
     */
    private function completed(): PurchaseOrder
    {
        return $this->makeActivePo([$this->poAsset(), $this->poAsset()], PurchaseOrderStatus::Selesai);
    }

    private function issueDraft(PurchaseOrder $selesai, string $meName = 'Budi Santoso', ?User $by = null): PurchaseOrder
    {
        return app(PurchaseOrderLifecycle::class)->issueConfirmation($selesai, $selesai->revision, $by ?? $this->poUser('inventaris'), $meName);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function crosscheckHolders(): array
    {
        return ['admin' => ['admin'], 'inventaris' => ['inventaris'], 'sarpras' => ['sarpras']];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function nonHolders(): array
    {
        return ['bendahara' => ['bendahara'], 'sekretariat' => ['sekretariat'], 'romo' => ['romo']];
    }

    // C1 ---------------------------------------------------------------------------------------------------------------

    public function test_c1_the_crosscheck_payload_has_exactly_the_whitelisted_keys_and_the_real_numbers(): void
    {
        $order = $this->inProgress(3);
        $session = WorkSession::factory()->closed(WorkSessionCloseReason::Petugas)->create(['purchase_order_id' => $order->id]);
        $rows = PurchaseOrderItem::query()->where('purchase_order_id', $order->id)->get()->sortBy('id')->values();
        $this->workRowForTest($session, $rows[0], finished: true, before: 2, after: 3);
        $this->workRowForTest($session, $rows[1], finished: true, before: 1, after: 1, unrepairable: true);
        $this->workRowForTest($session, $rows[2], finished: false, before: 1, after: 0);

        $props = $this->props('inventaris', $order);
        $crosscheck = $props['crosscheck'];

        $this->assertSame(['summary', 'has_open_session', 'assets'], array_keys($crosscheck));
        $this->assertSame(['items_total', 'finished_total', 'in_progress', 'not_started', 'unrepairable_count', 'incomplete', 'passes'], array_keys($crosscheck['summary']));
        $this->assertSame(3, $crosscheck['summary']['items_total']);
        $this->assertSame(2, $crosscheck['summary']['finished_total']);
        $this->assertSame(1, $crosscheck['summary']['in_progress']);
        $this->assertSame(0, $crosscheck['summary']['not_started']);
        $this->assertSame(1, $crosscheck['summary']['unrepairable_count']);
        $this->assertFalse($crosscheck['summary']['passes']);
        $this->assertCount(1, $crosscheck['summary']['incomplete']);
        $this->assertFalse($crosscheck['has_open_session']);

        $this->assertCount(3, $crosscheck['assets']);
        foreach ($crosscheck['assets'] as $asset) {
            $this->assertSame(['asset_number', 'name', 'state', 'started_at', 'finished_at', 'photos_before', 'photos_after', 'work_note', 'is_unrepairable', 'urgent_note'], array_keys($asset));
        }

        $numbers = array_column($crosscheck['assets'], 'asset_number');
        $sorted = $numbers;
        sort($sorted, SORT_STRING);
        $this->assertSame($sorted, $numbers, 'Urut nomor aset.');
        $byState = array_count_values(array_column($crosscheck['assets'], 'state'));
        ksort($byState);
        $this->assertSame(['finished' => 2, 'in_progress' => 1], $byState);

        $urgent = array_values(array_filter($crosscheck['assets'], fn (array $row): bool => $row['is_unrepairable']));
        $this->assertCount(1, $urgent);
        $this->assertNotNull($urgent[0]['urgent_note']);
        $this->assertSame('finished', $urgent[0]['state']);

        $photoPairs = array_map(fn (array $row): string => $row['photos_before'].'/'.$row['photos_after'], $crosscheck['assets']);
        sort($photoPairs);
        $this->assertSame(['1/0', '1/1', '2/3'], $photoPairs);

        $flat = json_encode($props['crosscheck']);
        foreach (['token', 'ip_hash', 'work_session', 'purchase_order_item', 'path', 'photos"'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $flat, "Payload tidak boleh memuat {$forbidden}.");
        }
    }

    public function test_c1b_the_unstarted_row_counts_as_not_started_with_zero_photos(): void
    {
        $order = $this->inProgress(2);

        $crosscheck = $this->props('admin', $order)['crosscheck'];

        $this->assertSame(2, $crosscheck['summary']['not_started']);
        $this->assertSame(['not_started', 'not_started'], array_column($crosscheck['assets'], 'state'));
        $this->assertSame([0, 0], array_column($crosscheck['assets'], 'photos_before'));
        $this->assertSame([null, null], array_column($crosscheck['assets'], 'started_at'));
    }

    // C2 ---------------------------------------------------------------------------------------------------------------

    #[DataProvider('crosscheckHolders')]
    public function test_c2_the_seeded_holders_see_the_tab_and_the_payload(string $role): void
    {
        $props = $this->props($role, $this->inProgress());

        $this->assertContains('crosscheck', $props['tabs']);
        $this->assertTrue($props['can']['view_crosscheck']);
        $this->assertIsArray($props['crosscheck']);
    }

    #[DataProvider('nonHolders')]
    public function test_c2_the_other_roles_get_no_tab_no_payload_and_no_vendor_work_query(string $role): void
    {
        $order = $this->inProgress();
        $this->finishVendorWorkForTest($order);
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $props = $this->props($role, $order);

        $this->assertNotContains('crosscheck', $props['tabs']);
        $this->assertFalse($props['can']['view_crosscheck']);
        $this->assertNull($props['crosscheck']);
        $this->assertNull($props['complete_blocked_reason']);
        foreach ($queries as $sql) {
            $this->assertStringNotContainsString('vendor_work_items', $sql);
            $this->assertStringNotContainsString('vendor_work_photos', $sql);
        }
    }

    public function test_c2_the_tab_is_offered_only_once_the_order_is_being_worked(): void
    {
        $terbit = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Terbit);

        $props = $this->props('inventaris', $terbit);

        $this->assertNotContains('crosscheck', $props['tabs']);
        $this->assertNull($props['crosscheck']);

        foreach ([$this->completed(), $this->makeClosedPo([$this->poAsset()])] as $order) {
            $this->assertContains('crosscheck', $this->props('inventaris', $order)['tabs']);
        }
    }

    public function test_c2_the_number_of_vendor_work_queries_does_not_grow_with_the_rows(): void
    {
        $count = function (int $assets): int {
            $order = $this->inProgress($assets);
            $this->finishVendorWorkForTest($order);
            $queries = [];
            DB::listen(function ($query) use (&$queries): void {
                $queries[] = $query->sql;
            });
            $this->props('inventaris', $order);

            return count(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'vendor_work_items') || str_contains($sql, 'vendor_work_photos')));
        };

        $small = $count(1);
        $large = $count(5);

        $this->assertGreaterThan(0, $small);
        $this->assertSame($small, $large);
    }

    // C3 ---------------------------------------------------------------------------------------------------------------

    public function test_c3_the_complete_blocked_reason_comes_from_the_single_rule_for_every_blocking_cause(): void
    {
        $order = $this->inProgress();

        $props = $this->props('inventaris', $order);
        $this->assertTrue($props['can']['complete']);
        $this->assertSame(__('ui.purchase_order.crosscheck.blocked.crosscheck_not_passed'), $props['complete_blocked_reason']);

        $this->finishVendorWorkForTest($order);
        $this->assertNull($this->props('inventaris', $order)['complete_blocked_reason']);

        WorkSession::factory()->create(['purchase_order_id' => $order->id]);
        $open = $this->props('inventaris', $order);
        $this->assertSame(__('ui.purchase_order.crosscheck.blocked.open_session'), $open['complete_blocked_reason']);
        $this->assertTrue($open['crosscheck']['has_open_session']);
    }

    public function test_c3_a_session_past_its_limit_is_not_open_for_the_screen_either(): void
    {
        $order = $this->inProgress();
        $this->finishVendorWorkForTest($order);
        WorkSession::factory()->expired(61)->create(['purchase_order_id' => $order->id]);

        $props = $this->props('inventaris', $order);

        $this->assertNull($props['complete_blocked_reason']);
        $this->assertFalse($props['crosscheck']['has_open_session']);
        $this->assertFalse(PurchaseOrderLifecycle::hasOpenSession($order->id, CarbonImmutable::now('UTC')));
    }

    public function test_c3_sarpras_sees_the_numbers_but_never_the_complete_action(): void
    {
        $order = $this->inProgress();

        $props = $this->props('sarpras', $order);

        $this->assertFalse($props['can']['complete']);
        $this->assertNull($props['complete_blocked_reason']);
        $this->assertIsArray($props['crosscheck']);
    }

    public function test_c3_complete_is_offered_only_while_the_order_is_in_progress(): void
    {
        $this->assertFalse($this->props('inventaris', $this->completed())['can']['complete']);
        $terbit = $this->props('inventaris', $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Terbit));

        $this->assertFalse($terbit['can']['complete']);
        // Petunjuk alasan juga hanya untuk PO yang memang dapat dinyatakan Selesai (tanpa alasan yang menyesatkan pada Terbit).
        $this->assertNull($terbit['complete_blocked_reason']);
    }

    // C4 ---------------------------------------------------------------------------------------------------------------

    public function test_c4_the_confirmation_actions_follow_status_and_issuance(): void
    {
        $selesai = $this->completed();

        $before = $this->props('inventaris', $selesai);
        $this->assertTrue($before['can']['issue_confirmation']);
        $this->assertFalse($before['can']['upload_confirmation']);
        $this->assertFalse($before['can']['print_confirmation']);
        $this->assertNull($before['confirmation']);
        $this->assertNull($before['confirmation_limits']);
        $this->assertFalse($before['purchase_order']['has_confirmation_scan']);

        $issuer = $this->poUser('inventaris');
        $issued = $this->issueDraft($selesai, 'Budi Santoso', $issuer);
        $after = $this->props('inventaris', $issued);

        $this->assertFalse($after['can']['issue_confirmation']);
        $this->assertTrue($after['can']['upload_confirmation']);
        $this->assertTrue($after['can']['print_confirmation']);
        $this->assertSame(['issued_at', 'me_name', 'has_scan'], array_keys($after['confirmation']));
        $this->assertSame('Budi Santoso', $after['confirmation']['me_name']);
        $this->assertStringNotContainsString($issuer->name, json_encode($after['confirmation']));
        $this->assertFalse($after['confirmation']['has_scan']);
        $this->assertSame(['max_kb', 'extensions'], array_keys($after['confirmation_limits']));
        $this->assertSame((int) config('inventory.purchase_order_signed.max_kb'), $after['confirmation_limits']['max_kb']);
        $this->assertStringNotContainsString('confirmation_scan_path', json_encode($after));
        $this->assertStringNotContainsString('purchase-orders/', json_encode($after['confirmation']));

        $closed = app(PurchaseOrderLifecycle::class)->closeWithUpload($issued, UploadedFile::fake()->create('k.pdf', 10, 'application/pdf'), $issued->revision, $issuer);
        $done = $this->props('inventaris', $closed);

        $this->assertFalse($done['can']['issue_confirmation']);
        $this->assertFalse($done['can']['upload_confirmation']);
        $this->assertTrue($done['can']['print_confirmation']);
        $this->assertTrue($done['purchase_order']['has_confirmation_scan']);
        $this->assertTrue($done['confirmation']['has_scan']);
        $this->assertNull($done['confirmation_limits']);
    }

    public function test_c4_sarpras_and_the_others_get_none_of_the_confirmation_actions(): void
    {
        $issued = $this->issueDraft($this->completed());

        foreach (['sarpras', 'bendahara', 'sekretariat', 'romo'] as $role) {
            $props = $this->props($role, $issued);

            $this->assertFalse($props['can']['issue_confirmation'], $role);
            $this->assertFalse($props['can']['upload_confirmation'], $role);
            // Cetak = lihat (Blueprint SCR-G12): semua peran ber-`maintenance.view` boleh, aksi tulis tidak.
            $this->assertTrue($props['can']['print_confirmation'], $role);
            $this->assertNull($props['confirmation_limits'], $role);
        }
    }

    public function test_c4_admin_gets_the_pending_count_to_warn_before_closing_but_not_before_the_draft_is_issued(): void
    {
        $selesai = $this->completed();

        $this->assertNull($this->props('admin', $selesai)['pending_proposal_count']);

        $issued = $this->issueDraft($selesai);

        $this->assertSame(0, $this->props('admin', $issued)['pending_proposal_count']);
        $this->assertNull($this->props('sarpras', $issued)['pending_proposal_count']);
    }

    // C5 ---------------------------------------------------------------------------------------------------------------

    public function test_c5_the_print_page_is_not_found_until_the_draft_is_issued_then_open_to_every_print_viewer(): void
    {
        $selesai = $this->completed();
        $url = route('purchase-orders.confirmation.print', $selesai);
        $tenant = [TenantContext::SESSION_KEY => $this->tenant->id];

        $this->actingAs($this->poUser('inventaris'))->withSession($tenant)->get($url)->assertNotFound();

        $this->issueDraft($selesai);

        // Blueprint SCR-G12: Admin/Inventaris (aksi) dan Sarpras/Bendahara/Sekretariat/Romo (lihat) = Policy print; Auditor tanpa akses.
        foreach (['admin', 'inventaris', 'sarpras', 'bendahara', 'sekretariat', 'romo'] as $role) {
            $this->actingAs($this->poUser($role))->withSession($tenant)->get($url)->assertOk();
        }

        foreach (['auditor'] as $role) {
            $this->actingAs($this->poUser($role))->withSession($tenant)->get($url)->assertForbidden();
        }
    }

    public function test_c5_the_print_payload_has_exactly_the_whitelisted_keys_and_no_prices_or_ids(): void
    {
        $selesai = $this->completed();
        $this->issueDraft($selesai, 'Budi Santoso');
        $sheet = null;
        $component = null;

        $this->actingAs($this->poUser('inventaris'))->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->get(route('purchase-orders.confirmation.print', $selesai))
            ->assertInertia(function (Assert $page) use (&$sheet, &$component, $selesai): void {
                $component = $page->toArray()['component'];
                $sheet = Arr::only($page->toArray()['props'], ['id', 'sheet']);
                $this->assertSame($selesai->id, $sheet['id']);
            });

        $this->assertSame('purchase-orders/confirmation-print', $component);
        $this->assertSame(['id', 'sheet'], array_keys($sheet));
        $this->assertSame(['issued_on', 'issuer', 'items', 'me_name', 'mitra_name', 'po_number', 'subject'], array_keys($sheet['sheet']));
        $this->assertSame('Budi Santoso', $sheet['sheet']['me_name']);
        $this->assertSame($selesai->po_number, $sheet['sheet']['po_number']);
        $this->assertSame(CarbonImmutable::now('Asia/Jakarta')->toDateString(), $sheet['sheet']['issued_on']);
        $this->assertCount(2, $sheet['sheet']['items']);
        foreach ($sheet['sheet']['items'] as $item) {
            $this->assertSame(['asset_number', 'name', 'room'], array_keys($item));
        }
        $this->assertSame(['name', 'address', 'phone', 'logo_url'], array_keys($sheet['sheet']['issuer']));

        $flat = json_encode($sheet);
        foreach (['unit_price', 'total_price', 'bank_account', 'logo_path', 'confirmation_scan_path', 'tenant_id'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $flat);
        }
    }

    public function test_c5_the_issue_date_is_the_wib_calendar_day_not_the_utc_day(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-18 20:00:00 UTC'));
        $selesai = $this->completed();
        $this->issueDraft($selesai);
        $issuedOn = null;

        $this->actingAs($this->poUser('inventaris'))->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->get(route('purchase-orders.confirmation.print', $selesai))
            ->assertInertia(function (Assert $page) use (&$issuedOn): void {
                $issuedOn = $page->toArray()['props']['sheet']['issued_on'];
            });
        $this->travelBack();

        $this->assertSame('2026-11-19', $issuedOn);
    }

    public function test_c5_a_print_page_of_another_tenant_order_is_not_found(): void
    {
        $foreign = PurchaseOrder::factory()->confirmationIssued()->create(['tenant_id' => $this->other->id]);

        $this->actingAs($this->poUser('admin'))->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->get(route('purchase-orders.confirmation.print', $foreign))->assertNotFound();
    }

    public function test_c6_the_confirmation_download_is_not_found_while_no_scan_exists(): void
    {
        $issued = $this->issueDraft($this->completed());

        $this->actingAs($this->poUser('inventaris'))->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->get(route('purchase-orders.confirmation.file', $issued))->assertNotFound();
    }
}
