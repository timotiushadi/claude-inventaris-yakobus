<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Enums\PurchaseOrderType;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\User;
use App\Support\Menu\MenuBuilder;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\Concerns\LoadsDeferredInertiaProps;
use Tests\TestCase;

/**
 * Checkpoint 6.5b, commit 3 -- SCR-G03 Daftar PO dan SCR-G06 Detail PO: wewenang (`viewAny`/`view` = `maintenance.view`),
 * isolasi tenant, bentuk baris dan detail (daftar putih), filter, pengalihan halaman, jumlah query, menu, dan kunci teks.
 */
class PurchaseOrderScreenTest extends TestCase
{
    use BuildsPurchaseOrders, LoadsDeferredInertiaProps, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        Storage::fake(PurchaseOrderFiles::disk());
        $this->deferredScreenKeys = ['purchase_orders'];
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private function tenantSession(): array
    {
        return [TenantContext::SESSION_KEY => $this->tenant->id];
    }

    /**
     * @return list<string> id baris Daftar PO yang dimuat (permintaan awal + tertunda)
     */
    private function listedIds(string $query = '', ?User $user = null): array
    {
        $screen = $this->loadScreen(route('purchase-orders.index').$query, $user ?? $this->poUser(), $this->tenantSession(), ['purchase_orders']);

        return collect($screen['props']['purchase_orders']['data'])->pluck('id')->all();
    }

    private function insidentalDraft(): PurchaseOrder
    {
        return $this->poWriter()->create(
            $this->poPayload([$this->poAsset()], ['po_type' => PurchaseOrderType::Insidental->value, 'problem_description' => 'AC bocor']),
            UploadedFile::fake()->create('penawaran.pdf', 100, 'application/pdf'),
            $this->poUser(),
        );
    }

    /**
     * Draft di tenant JP lewat penulis resmi (konteks JP sementara).
     */
    private function otherTenantDraft(): PurchaseOrder
    {
        $context = app(TenantContext::class);
        $context->set($this->other, remember: false);

        try {
            return $this->poWriter()->create($this->poPayload([$this->poAsset($this->other)]), null, $this->poUser('admin', $this->other));
        } finally {
            $context->set($this->tenant, remember: false);
        }
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function listRoleOutcomes(): array
    {
        return [
            'admin' => ['admin', 200],
            'inventaris' => ['inventaris', 200],
            'sarpras' => ['sarpras', 200],
            'bendahara' => ['bendahara', 200],
            'sekretariat' => ['sekretariat', 200],
            'romo' => ['romo', 200],
            'auditor' => ['auditor', 403],
        ];
    }

    /**
     * P1
     */
    #[DataProvider('listRoleOutcomes')]
    public function test_p1_the_list_is_open_to_maintenance_view_holders_only(string $role, int $status): void
    {
        $this->actingAs($this->poUser($role))->withSession($this->tenantSession())
            ->get(route('purchase-orders.index'))->assertStatus($status);
    }

    public function test_p1_a_custom_role_with_only_po_create_is_forbidden(): void
    {
        $custom = $this->userWithRole($this->tenant, $this->roleWith('po_saja', ['po.create']));

        $this->actingAs($custom)->withSession($this->tenantSession())->get(route('purchase-orders.index'))->assertForbidden();
        $this->actingAs($custom)->withSession($this->tenantSession())->get(route('purchase-orders.show', $this->makeDraft([$this->poAsset()])))->assertForbidden();
    }

    /**
     * P3
     */
    public function test_p3_a_purchase_order_of_another_tenant_is_404_even_for_a_user_of_both_tenants(): void
    {
        $user = $this->poUser('admin');
        $this->userWithRole($this->other, Role::query()->where('code', 'admin')->firstOrFail(), $user);
        $foreign = $this->otherTenantDraft();
        $own = $this->makeDraft([$this->poAsset()]);

        $this->assertNotSame($foreign->tenant_id, $own->tenant_id);
        $this->actingAs($user)->withSession($this->tenantSession())->get(route('purchase-orders.show', $own))->assertOk();
        $this->actingAs($user)->withSession($this->tenantSession())->get(route('purchase-orders.show', $foreign->id))->assertNotFound();
        $this->actingAs($user)->withSession($this->tenantSession())->get(route('purchase-orders.show', (string) Str::uuid()))->assertNotFound();
        $this->actingAs($user)->withSession($this->tenantSession())->get('/purchase-orders/bukan-uuid')->assertNotFound();

        // Bagian `edit` (commit 4): PO tenant lain, uuid acak, dan bukan-uuid sama-sama 404; PO sendiri 200.
        $this->actingAs($user)->withSession($this->tenantSession())->get(route('purchase-orders.edit', $own))->assertOk();
        $this->actingAs($user)->withSession($this->tenantSession())->get(route('purchase-orders.edit', $foreign->id))->assertNotFound();
        $this->actingAs($user)->withSession($this->tenantSession())->get(route('purchase-orders.edit', (string) Str::uuid()))->assertNotFound();
        $this->actingAs($user)->withSession($this->tenantSession())->get('/purchase-orders/bukan-uuid/edit')->assertNotFound();
    }

    /**
     * P4
     */
    public function test_p4_the_list_only_contains_purchase_orders_of_the_active_tenant(): void
    {
        $a = $this->makeDraft([$this->poAsset()]);
        $b = $this->makeDraft([$this->poAsset()]);
        $foreign = $this->otherTenantDraft();

        // PO JP lolos semua filter (jenis, status, tahun sama): hanya scope tenant yang dapat menyaringnya.
        $this->assertSame($a->po_type, $foreign->po_type);
        $this->assertSame($a->number_year, $foreign->number_year);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $this->listedIds('?status=draft&type=rutin&year='.$a->number_year));
        $this->assertNotContains($foreign->id, $this->listedIds());
    }

    /**
     * P5
     */
    public function test_p5_the_row_carries_exactly_the_whitelisted_keys(): void
    {
        $order = $this->insidentalDraft();
        $this->assertNotNull($order->offer_path);

        $screen = $this->loadScreen(route('purchase-orders.index'), $this->poUser(), $this->tenantSession(), ['purchase_orders']);
        $row = $screen['props']['purchase_orders']['data'][0];
        $keys = array_keys($row);
        sort($keys);

        // 6.11d: + `payment_status` bagi pemegang viewPayments (Admin); Daftar PO bagi bukan pemegang tanpa kunci ini (PD6).
        $this->assertSame(['asset_count', 'id', 'mitra_name', 'number_year', 'payment_status', 'po_number', 'po_type', 'status', 'subject', 'total_value'], $keys);
        $this->assertSame('insidental', $row['po_type']);
        $this->assertSame('1500000.00', $row['total_value']);
        $this->assertSame(1, $row['asset_count']);
        $this->assertSame($this->vendor->name, $row['mitra_name']);
    }

    /**
     * P7
     */
    public function test_p7_the_filters_narrow_the_list_and_an_invalid_status_is_ignored(): void
    {
        $draftRutin = $this->makeDraft([$this->poAsset()]);
        $draftInsidental = $this->insidentalDraft();

        $this->travelTo(CarbonImmutable::parse('2025-06-15 03:00:00', 'UTC'));
        $old = $this->makeActivePo([$this->poAsset()]);
        $this->travelTo(CarbonImmutable::parse('2026-10-15 03:00:00', 'UTC'));

        $this->assertSame(2025, $old->number_year);
        $this->assertEqualsCanonicalizing([$draftRutin->id, $draftInsidental->id], $this->listedIds('?status=draft'));
        $this->assertSame([$draftInsidental->id], $this->listedIds('?type=insidental'));
        $this->assertSame([$old->id], $this->listedIds('?year=2025'));
        $this->assertSame([$old->id], $this->listedIds('?status=terbit'));
        $this->assertCount(3, $this->listedIds('?status=xxx'), 'Nilai status tak sah diabaikan, bukan 422.');
        $this->assertCount(3, $this->listedIds('?type=xxx&year=abc'));
    }

    /**
     * P8
     */
    public function test_p8_a_page_beyond_the_last_redirects_to_the_last_page(): void
    {
        foreach (range(1, 26) as $ignored) {
            $this->makeDraft([$this->poAsset()]);
        }

        $this->assertSame(26, PurchaseOrder::query()->count());

        $this->actingAs($this->poUser())->withSession($this->tenantSession())
            ->get(route('purchase-orders.index', ['page' => 9]))
            ->assertRedirect(route('purchase-orders.index', ['page' => 2]));
        $this->actingAs($this->poUser())->withSession($this->tenantSession())
            ->get(route('purchase-orders.index', ['page' => 1]))->assertOk();
    }

    /**
     * P9
     */
    public function test_p9_the_list_query_count_does_not_grow_with_the_number_of_rows(): void
    {
        $this->makeDraft([$this->poAsset(), $this->poAsset(), $this->poAsset()]);
        $user = $this->poUser();

        $one = count($this->deferredQueries(route('purchase-orders.index'), ['purchase_orders'], $user, $this->tenantSession(), 'purchase_orders.data', 1));

        foreach (range(1, 11) as $ignored) {
            $this->makeDraft([$this->poAsset(), $this->poAsset(), $this->poAsset()]);
        }

        $many = count($this->deferredQueries(route('purchase-orders.index'), ['purchase_orders'], $user, $this->tenantSession(), 'purchase_orders.data', 12));

        $this->assertSame($one, $many);
    }

    /**
     * P10
     */
    public function test_p10_the_detail_carries_the_whitelist_with_sorted_rows_and_exact_totals(): void
    {
        // Id aset dibuat terbalik terhadap nomor aset: pengurutan harus menurut nomor, bukan id.
        $second = $this->poAsset(overrides: ['asset_number' => 'SY-070-000009-2026']);
        $first = $this->poAsset(overrides: ['asset_number' => 'SY-070-000001-2026']);
        $order = $this->poWriter()->create(
            $this->poPayload([], [
                'po_type' => PurchaseOrderType::Insidental->value,
                'problem_description' => 'AC bocor',
                'items' => [
                    ['asset_id' => $second->id, 'unit_price' => '200000.50', 'quantity' => 3, 'note' => 'catatan baris'],
                    ['asset_id' => $first->id, 'unit_price' => '1500000.00', 'quantity' => 1],
                ],
            ]),
            UploadedFile::fake()->create('penawaran.pdf', 100, 'application/pdf'),
            $this->poUser(),
        );

        $this->actingAs($this->poUser('admin'))->withSession($this->tenantSession())
            ->get(route('purchase-orders.show', $order))->assertOk()
            ->assertInertia(function (Assert $page) use ($order, $first, $second): void {
                $props = $page->toArray()['props'];
                $keys = array_keys($props['purchase_order']);
                sort($keys);

                $this->assertSame(['created_at', 'has_confirmation_scan', 'has_offer', 'has_signed_scan', 'id', 'issued_at', 'mitra', 'note', 'payment_status', 'planned_end_date', 'planned_start_date', 'po_number', 'po_type', 'problem_description', 'revision', 'status', 'subject', 'total_value'], $keys);
                $this->assertTrue($props['purchase_order']['has_offer']);
                $this->assertSame('2100001.50', $props['purchase_order']['total_value']);
                $this->assertSame(['name' => $this->vendor->name], $props['purchase_order']['mitra']);
                $this->assertSame([$first->asset_number, $second->asset_number], array_column(array_column($props['items'], 'asset'), 'asset_number'));
                $this->assertSame('600001.50', $props['items'][1]['total_price']);
                $this->assertTrue($props['can']['update_draft']);
                $this->assertTrue($props['can']['view_asset']);
                $this->assertNull($props['update_draft_blocked_reason']);
                $this->assertStringNotContainsString('offer_path', json_encode($props, JSON_THROW_ON_ERROR));
                $this->assertStringNotContainsString($order->offer_path, json_encode($props, JSON_THROW_ON_ERROR));
            });

        $this->actingAs($this->poUser('bendahara'))->withSession($this->tenantSession())
            ->get(route('purchase-orders.show', $order))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('can.update_draft', false)->where('update_draft_blocked_reason', null)->etc());
    }

    /**
     * P11 (bagian Detail; pengalihan `edit` untuk PO bukan Draft ada di tahap 2 bersama rute formulir)
     */
    public function test_p11_a_non_draft_order_disables_the_draft_edit_with_the_not_draft_reason(): void
    {
        $order = $this->makeActivePo([$this->poAsset()]);

        $this->actingAs($this->poUser('admin'))->withSession($this->tenantSession())
            ->get(route('purchase-orders.show', $order))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('can.update_draft', false)
                ->where('update_draft_blocked_reason', __('ui.purchase_order.flash.not_draft'))
                ->where('purchase_order.status', 'terbit')
                ->etc());

        // Bagian `edit` (commit 4): PO bukan Draft dialihkan 303 ke Detail PO dengan toast info.
        $this->actingAs($this->poUser('admin'))->withSession($this->tenantSession())
            ->get(route('purchase-orders.edit', $order))
            ->assertStatus(303)
            ->assertRedirect(route('purchase-orders.show', $order))
            ->assertSessionHas('inertia.flash_data.toast.type', 'info')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.purchase_order.flash.not_draft'));
    }

    /**
     * P12
     */
    public function test_p12_the_detail_query_count_does_not_grow_with_the_number_of_rows(): void
    {
        $one = $this->makeDraft([$this->poAsset()]);
        $many = $this->makeDraft(array_map(fn () => $this->poAsset(), range(1, 10)));
        $count = function (PurchaseOrder $order): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->poUser('admin'))->withSession($this->tenantSession())->get(route('purchase-orders.show', $order))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->assertSame($count($one), $count($many));
    }

    public function test_the_payments_tab_only_appears_for_holders_of_po_payment_view(): void
    {
        $order = $this->makeDraft([$this->poAsset()]);
        $withPayment = $this->userWithRole($this->tenant, $this->roleWith('dengan_bayar', ['maintenance.view', 'po.payment.view', 'asset.view']));
        $withoutPayment = $this->userWithRole($this->tenant, $this->roleWith('tanpa_bayar', ['maintenance.view']));

        $this->actingAs($withPayment)->withSession($this->tenantSession())->get(route('purchase-orders.show', $order))
            ->assertInertia(fn (Assert $page) => $page->where('tabs', ['assets', 'documents', 'payments'])->where('can.view_asset', true)->etc());
        $this->actingAs($withoutPayment)->withSession($this->tenantSession())->get(route('purchase-orders.show', $order))
            ->assertInertia(fn (Assert $page) => $page->where('tabs', ['assets', 'documents'])->where('can.view_asset', false)->etc());
    }

    /**
     * P24
     */
    public function test_p24_the_maintenance_menu_lists_purchase_orders_for_maintenance_view_holders_only(): void
    {
        app(TenantContext::class)->set($this->tenant, remember: false);

        foreach (['admin', 'bendahara'] as $role) {
            $maintenance = collect(app(MenuBuilder::class)->build($this->poUser($role)))->firstWhere('key', 'maintenance');

            $this->assertNotNull($maintenance, $role);
            $this->assertSame(['recommendations', 'purchase_orders'], array_column($maintenance['children'], 'key'), $role);
        }

        $this->assertNull(collect(app(MenuBuilder::class)->build($this->poUser('auditor')))->firstWhere('key', 'maintenance'));
    }

    /**
     * P26
     */
    public function test_p26_every_text_key_used_by_the_screens_exists(): void
    {
        foreach (PurchaseOrderStatus::cases() as $status) {
            $this->assertTrue(Lang::has("ui.purchase_order.status.{$status->value}"), "status {$status->value}");
        }

        foreach (PurchaseOrderType::cases() as $type) {
            $this->assertTrue(Lang::has("ui.purchase_order.type.{$type->value}"), "jenis {$type->value}");
        }

        $keys = [
            'list.title', 'list.subtitle', 'list.caption', 'list.filters.status', 'list.filters.type', 'list.filters.year', 'list.filters.all',
            'list.filters.reset', 'list.columns.number', 'list.columns.type', 'list.columns.mitra', 'list.columns.status', 'list.columns.assets',
            'list.columns.value', 'list.asset_count', 'list.open_label', 'list.empty.none_title', 'list.empty.none_body_can', 'list.empty.none_body',
            'list.empty.filtered_title', 'list.empty.filtered_body', 'list.range', 'list.page', 'list.previous', 'list.next', 'list.nav',
            'detail.breadcrumb', 'detail.back', 'detail.mitra', 'detail.value', 'detail.status', 'detail.type', 'detail.edit_draft', 'detail.tabs_label',
            'detail.tabs.assets', 'detail.tabs.work_sessions', 'detail.tabs.status_proposals', 'detail.tabs.documents', 'detail.tabs.payments',
            'detail.tab_with_count', 'detail.payment_status', 'list.columns.payment', 'cancel.paid_note',
            'detail.documents.offer_none', 'detail.status_note', 'detail.problem', 'detail.note',
            'detail.assets_caption', 'detail.assets_empty', 'detail.columns.asset', 'detail.columns.room', 'detail.columns.unit_price',
            'detail.columns.quantity', 'detail.columns.total', 'detail.columns.note',
            'asset_panel.title', 'asset_panel.body', 'asset_panel.open', 'flash.not_draft',
            // Form Buat/Ubah Draft dan kotak cari aset (commit 4).
            'list.create_routine', 'list.create_incidental',
            'form.title_create_rutin', 'form.title_create_insidental', 'form.title_edit', 'form.breadcrumb_create', 'form.breadcrumb_edit',
            'form.back_list', 'form.back_detail', 'form.scope_note', 'form.error_title', 'form.mitra', 'form.mitra_placeholder', 'form.mitra_ineligible',
            'form.mitra_empty', 'form.problem', 'form.offer', 'form.offer_hint', 'form.offer_stored_hint', 'form.note', 'form.note_optional',
            'form.assets_heading', 'form.assets_empty', 'form.unavailable', 'form.truncated', 'form.unit_price', 'form.quantity', 'form.row_note',
            'form.remove', 'form.remove_label', 'form.max_reached', 'form.save', 'form.saving', 'form.cancel',
            'candidates.label', 'candidates.placeholder', 'candidates.hint', 'candidates.results_label', 'candidates.none', 'candidates.add',
            'candidates.add_label', 'candidates.in_list',
            // Pindai QR di form PO (commit 4b).
            'scan.open', 'scan.close', 'scan.panel_label', 'scan.hint', 'scan.added', 'scan.duplicate', 'scan.limit', 'scan.network_error',
            'scan.errors.not_found', 'scan.errors.room_code', 'scan.errors.unrecognized',
            // Dokumen PO (6.6b, E15): cetak, lembar, dialog Unggah dan Batalkan, tab Dokumen, info pembatalan.
            'print.title', 'print.breadcrumb', 'print.hint', 'print.pdf_hint', 'print.now', 'print.back',
            // Header lembar dan isian baru (6.6c).
            'print.identity_missing', 'form.subject', 'form.subject_hint', 'form.plan', 'form.plan_start', 'form.plan_end', 'form.plan_hint',
            'detail.subject', 'detail.plan', 'detail.plan_range', 'detail.empty_value',
            'sheet.no', 'sheet.date', 'sheet.issued_by', 'sheet.subject', 'sheet.plan', 'sheet.plan_range', 'sheet.issuer', 'sheet.recipient',
            'sheet.phone', 'sheet.pic', 'sheet.logo_alt',
            'sheet.heading', 'sheet.revision', 'sheet.problem', 'sheet.note', 'sheet.columns.asset_number', 'sheet.columns.name',
            'sheet.columns.room', 'sheet.columns.note', 'sheet.columns.unit_price', 'sheet.columns.quantity', 'sheet.columns.total', 'sheet.total',
            'sheet.signatures_title', 'sheet.sign_sarpras', 'sheet.sign_romo',
            'detail.actions.trigger', 'detail.actions.print',
            'issue.trigger', 'issue.title', 'issue.description', 'issue.revision_current', 'issue.confirm_revision', 'issue.file_label',
            'issue.file_hint', 'issue.preview_label', 'issue.uploading', 'issue.too_large', 'issue.error_title', 'issue.warning', 'issue.submit',
            'issue.submitting', 'issue.close',
            'cancel.trigger', 'cancel.title', 'cancel.warning', 'cancel.warning_draft', 'cancel.summary.number', 'cancel.summary.mitra', 'cancel.summary.status',
            'cancel.summary.assets', 'cancel.summary.sessions', 'cancel.sessions_none', 'cancel.sessions_running', 'cancel.sessions_close_note', 'cancel.proposals_note', 'cancel.reason_label', 'cancel.reason_hint', 'cancel.counter',
            'cancel.error_title', 'cancel.confirm', 'cancel.saving', 'cancel.back',
            'detail.documents.heading', 'detail.documents.offer_label', 'detail.documents.offer_download', 'detail.documents.signed_label',
            'detail.documents.signed_download', 'detail.documents.signed_none_draft', 'detail.documents.signed_none', 'detail.documents.issued_at',
            'detail.cancellation.title', 'detail.cancellation.reason', 'detail.cancellation.cancelled_at',
        ];

        foreach ($keys as $key) {
            $this->assertTrue(Lang::has("ui.purchase_order.{$key}"), "kunci {$key}");
        }

        // Kunci lama yang dihapus 6.6b tidak boleh tersisa (teks "tahap berikutnya" sudah basi).
        foreach (['detail.documents.offer_stored', 'detail.documents.note', 'sheet.type', 'sheet.status', 'sheet.created_at', 'sheet.mitra', 'sheet.mitra_address', 'sheet.mitra_pic'] as $removed) {
            $this->assertFalse(Lang::has("ui.purchase_order.{$removed}"), "kunci basi {$removed}");
        }

        // Pilih-banyak Rekomendasi (commit 5).
        foreach (['select_row', 'select_column', 'in_po_reason', 'max_selected', 'action_bar_label', 'select_hint', 'selected_count', 'create_po'] as $key) {
            $this->assertTrue(Lang::has("ui.maintenance_recommendation.{$key}"), "kunci maintenance_recommendation.{$key}");
        }

        foreach (['phone', 'phone_column'] as $key) {
            $this->assertTrue(Lang::has("ui.master_data.partners.{$key}"), "kunci master_data.partners.{$key}");
        }

        $this->assertTrue(Lang::has('ui.condition_chip.in_active_purchase_order'));
        $this->assertTrue(Lang::has('ui.shell.maintenance_menu.purchase_orders'));
    }
}
