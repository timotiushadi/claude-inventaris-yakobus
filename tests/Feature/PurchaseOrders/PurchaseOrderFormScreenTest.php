<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderType;
use App\Exceptions\PurchaseOrderException;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\DeadlockException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\Concerns\LoadsDeferredInertiaProps;
use Tests\TestCase;

/**
 * Checkpoint 6.5b, commit 4 -- form Buat dan Ubah Draft PO (SCR-G04/G05): wewenang, daftar Mitra layak, baris
 * dari `?ids[]=` dengan petunjuk, kotak cari (`asset_candidates`, prop optional), pengalihan simpan (DA-1), dan Ubah
 * lewat POST multipart dengan `_method=PUT`.
 */
class PurchaseOrderFormScreenTest extends TestCase
{
    use BuildsPurchaseOrders, LoadsDeferredInertiaProps, RefreshDatabase;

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
    private function tenantSession(): array
    {
        return [TenantContext::SESSION_KEY => $this->tenant->id];
    }

    /**
     * @return array<string, mixed> props halaman form (muat awal)
     */
    private function formProps(string $url, ?User $user = null): array
    {
        $response = $this->actingAs($user ?? $this->poUser())->withSession($this->tenantSession())->get($url)->assertOk();

        return $response->viewData('page')['props'];
    }

    /**
     * Permintaan parsial kotak cari: hanya prop `asset_candidates`, dengan `asset_q` di query string.
     */
    private function searchCandidates(string $term, ?User $user = null): TestResponse
    {
        $user ??= $this->poUser();
        $url = route('purchase-orders.create', 'rutin');
        $page = $this->actingAs($user)->withSession($this->tenantSession())->get($url)->assertOk()->viewData('page');

        return $this->partialRequest($url.'?asset_q='.urlencode($term), $page['component'], $page['version'], ['asset_candidates'], $user, $this->tenantSession());
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function formRoleOutcomes(): array
    {
        return [
            'admin' => ['admin', 200],
            'inventaris' => ['inventaris', 200],
            'sarpras' => ['sarpras', 200],
            'bendahara' => ['bendahara', 403],
            'sekretariat' => ['sekretariat', 403],
            'romo' => ['romo', 403],
            'auditor' => ['auditor', 403],
        ];
    }

    /**
     * P2
     */
    #[DataProvider('formRoleOutcomes')]
    public function test_p2_the_create_screens_are_open_to_po_writers_only(string $role, int $status): void
    {
        foreach (['rutin', 'insidental'] as $type) {
            $this->actingAs($this->poUser($role))->withSession($this->tenantSession())
                ->get(route('purchase-orders.create', $type))->assertStatus($status);
        }
    }

    public function test_p2_a_custom_role_needs_both_po_create_and_maintenance_view_and_the_type_must_be_known(): void
    {
        $onlyPo = $this->userWithRole($this->tenant, $this->roleWith('po_saja', ['po.create']));
        $onlyView = $this->userWithRole($this->tenant, $this->roleWith('lihat_saja', ['maintenance.view']));
        $both = $this->userWithRole($this->tenant, $this->roleWith('keduanya', ['po.create', 'maintenance.view']));

        $this->actingAs($onlyPo)->withSession($this->tenantSession())->get(route('purchase-orders.create', 'rutin'))->assertForbidden();
        $this->actingAs($onlyView)->withSession($this->tenantSession())->get(route('purchase-orders.create', 'rutin'))->assertForbidden();
        $this->actingAs($both)->withSession($this->tenantSession())->get(route('purchase-orders.create', 'rutin'))->assertOk();
        $this->actingAs($this->poUser())->withSession($this->tenantSession())->get('/purchase-orders/create/lain')->assertNotFound();
    }

    /**
     * P13
     */
    public function test_p13_the_form_lists_eligible_mitra_and_candidate_rows_with_server_hints(): void
    {
        $this->vendor->update(['name' => 'Zulu Vendor']);
        $both = Partner::factory()->create(['name' => 'Alfa Keduanya', 'role' => Partner::ROLE_BOTH, 'is_active' => true]);
        $bravo = Partner::factory()->create(['name' => 'Bravo Vendor', 'role' => Partner::ROLE_VENDOR, 'is_active' => true]);
        Partner::factory()->create(['name' => 'Charlie Supplier', 'role' => Partner::ROLE_SUPPLIER, 'is_active' => true]);
        Partner::factory()->create(['name' => 'Delta Nonaktif', 'role' => Partner::ROLE_VENDOR, 'is_active' => false]);
        Partner::factory()->create(['name' => 'Echo Dibuang', 'role' => Partner::ROLE_VENDOR, 'is_active' => true])->delete();

        $free = $this->poAsset();
        $lost = $this->poAsset(statusCode: 'HILANG');
        $claimed = $this->poAsset();
        $this->makeActivePo([$claimed]);
        $foreign = $this->poAsset($this->other);

        $url = route('purchase-orders.create', ['type' => 'rutin', 'ids' => [$free->id, $lost->id, $claimed->id, $foreign->id]]);
        $props = $this->formProps($url);

        $this->assertSame([$both->id, $bravo->id, $this->vendor->id], array_column($props['mitra_options'], 'id'));
        $this->assertSame([$free->id, $lost->id, $claimed->id], array_column($props['rows'], 'asset_id'));
        $this->assertSame(
            [null, PurchaseOrderException::messageFor('asset_locked'), PurchaseOrderException::messageFor('asset_in_active_po')],
            array_column($props['rows'], 'blocked_reason'),
        );
        $this->assertSame('', $props['rows'][0]['unit_price']);
        $this->assertSame(1, $props['rows'][0]['quantity']);
        $this->assertSame(1, $props['unavailable_count']);
        $this->assertFalse($props['truncated']);
        $this->assertSame('rutin', $props['po_type']);
        $this->assertNull($props['purchase_order']);
        $this->assertStringNotContainsString($foreign->asset_number, json_encode($props, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString($foreign->id, json_encode($props, JSON_THROW_ON_ERROR));
        $this->assertSame(100, $props['limits']['max_items']);

        $many = $this->formProps(route('purchase-orders.create', ['type' => 'rutin', 'ids' => array_map(fn () => (string) Str::uuid(), range(1, 101))]));
        $this->assertTrue($many['truncated']);
        $this->assertSame([], $many['rows']);
        $this->assertSame(100, $many['unavailable_count']);
    }

    public function test_p13_the_edit_form_keeps_an_ineligible_current_mitra_and_loads_the_draft_rows(): void
    {
        $asset = $this->poAsset();
        $order = $this->makeDraft([$asset], ['note' => 'catatan PO']);
        $this->vendor->update(['is_active' => false]);

        $props = $this->formProps(route('purchase-orders.edit', $order));
        $options = collect($props['mitra_options']);

        $this->assertSame([$this->vendor->id], $options->pluck('id')->all());
        $this->assertFalse($options->first()['is_eligible']);
        $this->assertSame($order->revision, $props['purchase_order']['revision']);
        $this->assertSame($this->vendor->id, $props['purchase_order']['mitra_id']);
        $this->assertSame('catatan PO', $props['purchase_order']['note']);
        $this->assertSame([$asset->id], array_column($props['rows'], 'asset_id'));
        $this->assertSame('1500000.00', $props['rows'][0]['unit_price']);
        $this->assertArrayNotHasKey('offer_path', $props['purchase_order']);
    }

    /**
     * P16
     */
    public function test_p16_asset_candidates_only_exist_on_a_partial_reload_and_are_tenant_scoped(): void
    {
        $own = $this->poAsset(overrides: ['asset_number' => 'LAPTOP-01']);
        $this->poAsset($this->other, overrides: ['asset_number' => 'LAPTOP-02']);

        $initial = $this->formProps(route('purchase-orders.create', 'rutin').'?asset_q=LAPTOP');
        $this->assertArrayNotHasKey('asset_candidates', $initial, 'Muat awal tidak boleh memuat prop optional.');

        $response = $this->searchCandidates('LAPTOP')->assertOk();
        $this->assertSame([$own->id], array_column($response->json('props.asset_candidates'), 'asset_id'));
        $this->assertSame(['asset_id', 'asset_number', 'blocked_reason', 'name', 'room'], collect($response->json('props.asset_candidates.0'))->keys()->sort()->values()->all());
    }

    public function test_p16_the_candidate_search_is_limited_to_twenty_hits_and_ignores_short_terms(): void
    {
        foreach (range(1, 22) as $number) {
            $this->poAsset(overrides: ['asset_number' => sprintf('LAPTOP-%02d', $number)]);
        }

        $this->assertCount(20, $this->searchCandidates('LAPTOP')->json('props.asset_candidates'));
        $this->assertSame([], $this->searchCandidates('L')->json('props.asset_candidates'));
        $this->assertSame([], $this->searchCandidates('%%')->json('props.asset_candidates'));
    }

    public function test_p16_the_candidate_query_count_does_not_grow_with_the_number_of_hits(): void
    {
        $this->poAsset(overrides: ['asset_number' => 'LAPTOP-01']);
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->assertNotEmpty($this->searchCandidates('LAPTOP')->json('props.asset_candidates'));
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $one = $count();

        foreach (range(2, 15) as $number) {
            $this->poAsset(overrides: ['asset_number' => sprintf('LAPTOP-%02d', $number)]);
        }

        $this->assertCount(15, $this->searchCandidates('LAPTOP')->json('props.asset_candidates'));
        $this->assertSame($one, $count());
    }

    public function test_p16_a_candidate_partial_reload_skips_the_queries_of_the_other_props_and_echoes_the_term(): void
    {
        $asset = $this->poAsset(overrides: ['asset_number' => 'LAPTOP-01']);
        $order = $this->makeDraft([$asset]);
        $user = $this->poUser();
        $urls = [
            route('purchase-orders.create', ['type' => 'rutin', 'ids' => [$asset->id]]),
            route('purchase-orders.edit', $order),
        ];

        foreach ($urls as $url) {
            $page = $this->actingAs($user)->withSession($this->tenantSession())->get($url)->assertOk()->viewData('page');
            $this->assertNotEmpty($page['props']['rows']);

            DB::flushQueryLog();
            DB::enableQueryLog();
            $glue = str_contains($url, '?') ? '&' : '?';
            $partial = $this->partialRequest($url.$glue.'asset_q=LAPTOP', $page['component'], $page['version'], ['asset_candidates', 'asset_candidates_q'], $user, $this->tenantSession())->assertOk();
            $sql = implode('
', array_column(DB::getQueryLog(), 'query'));
            DB::disableQueryLog();

            // Baris, daftar Mitra, dan PO tidak dihitung ulang (prop berkuery dibungkus fn).
            $this->assertStringNotContainsString('"partners"', $sql);
            $this->assertStringNotContainsString('purchase_order_items', $sql);
            $this->assertDoesNotMatchRegularExpression('/from "assets" where [^\n]*"id" in \(/', $sql, 'Aset baris form tidak dimuat ulang.');
            $this->assertArrayNotHasKey('rows', $partial->json('props'));
            $this->assertArrayNotHasKey('mitra_options', $partial->json('props'));
            $this->assertSame('LAPTOP', $partial->json('props.asset_candidates_q'));
            $this->assertCount(1, $partial->json('props.asset_candidates'));
        }
    }

    public function test_p16_the_search_needs_scan_and_asset_view_capabilities(): void
    {
        $this->poAsset(overrides: ['asset_number' => 'LAPTOP-01']);
        $noView = $this->userWithRole($this->tenant, $this->roleWith('tanpa_lihat', ['po.create', 'maintenance.view', 'asset.scan-qr']));
        $noScan = $this->userWithRole($this->tenant, $this->roleWith('tanpa_scan', ['po.create', 'maintenance.view', 'asset.view']));

        foreach ([$noView, $noScan] as $user) {
            $this->assertSame([], $this->searchCandidates('LAPTOP', $user)->assertOk()->json('props.asset_candidates'));
            $this->assertFalse($this->formProps(route('purchase-orders.create', 'rutin'), $user)['can']['scan_assets']);
        }

        $this->assertTrue($this->formProps(route('purchase-orders.create', 'rutin'))['can']['scan_assets']);
    }

    /**
     * P17
     */
    public function test_p17_a_successful_inertia_save_redirects_to_the_detail_with_303(): void
    {
        $asset = $this->poAsset();
        $response = $this->actingAs($this->poUser())->withSession($this->tenantSession())
            ->post(route('purchase-orders.store'), $this->poPayload([$asset]), ['X-Inertia' => 'true'])
            ->assertStatus(303);

        $order = PurchaseOrder::query()->firstOrFail();
        $response->assertRedirect(route('purchase-orders.show', $order));

        $payload = $this->poPayload([$asset]);
        unset($payload['po_type']);

        $this->actingAs($this->poUser())->withSession($this->tenantSession())
            ->put(route('purchase-orders.update', $order), [...$payload, 'expected_revision' => 1], ['X-Inertia' => 'true'])
            ->assertStatus(303)
            ->assertRedirect(route('purchase-orders.show', $order));
    }

    public function test_p17_json_clients_keep_201_and_200(): void
    {
        $asset = $this->poAsset();
        $created = $this->actingAs($this->poUser())->withSession($this->tenantSession())
            ->postJson(route('purchase-orders.store'), $this->poPayload([$asset]))->assertCreated();
        $payload = $this->poPayload([$asset]);
        unset($payload['po_type']);

        $this->actingAs($this->poUser())->withSession($this->tenantSession())
            ->putJson(route('purchase-orders.update', $created->json('id')), [...$payload, 'expected_revision' => 1])->assertOk();
    }

    public function test_p17_a_concurrency_victim_falls_back_to_the_list_with_a_retry_toast(): void
    {
        $asset = $this->poAsset();
        PurchaseOrder::creating(fn () => throw new DeadlockException('Deadlock found when trying to get lock'));

        $this->actingAs($this->poUser())->withSession($this->tenantSession())
            ->post(route('purchase-orders.store'), $this->poPayload([$asset]), ['X-Inertia' => 'true'])
            ->assertStatus(303)
            ->assertRedirect(route('purchase-orders.index'))
            ->assertSessionHas('inertia.flash_data.toast.type', 'error')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.purchase_order.flash.concurrency_retry'));

        $this->assertSame(0, PurchaseOrder::query()->count());
    }

    /**
     * P18
     */
    public function test_p18_an_incidental_draft_is_updated_by_a_multipart_post_with_a_put_override(): void
    {
        $asset = $this->poAsset();
        $order = $this->poWriter()->create(
            $this->poPayload([$asset], ['po_type' => PurchaseOrderType::Insidental->value, 'problem_description' => 'AC bocor']),
            UploadedFile::fake()->create('lama.pdf', 100, 'application/pdf'),
            $this->poUser(),
        );
        $oldPath = $order->offer_path;
        Storage::disk(PurchaseOrderFiles::disk())->assertExists($oldPath);

        $payload = $this->poPayload([$asset], ['problem_description' => 'AC bocor parah']);
        unset($payload['po_type']);

        $this->actingAs($this->poUser())->withSession($this->tenantSession())
            ->post(route('purchase-orders.update', $order), [
                ...$payload,
                '_method' => 'PUT',
                'expected_revision' => $order->revision,
                'offer' => UploadedFile::fake()->create('baru.pdf', 100, 'application/pdf'),
            ], ['X-Inertia' => 'true'])
            ->assertStatus(303)
            ->assertRedirect(route('purchase-orders.show', $order));

        $fresh = $order->fresh();
        $this->assertNotSame($oldPath, $fresh->offer_path);
        $this->assertSame('AC bocor parah', $fresh->problem_description);
        $this->assertSame(2, $fresh->revision);
        Storage::disk(PurchaseOrderFiles::disk())->assertExists($fresh->offer_path);
        Storage::disk(PurchaseOrderFiles::disk())->assertMissing($oldPath);
    }

    public function test_the_edit_screen_of_a_non_draft_never_renders_the_form(): void
    {
        $order = $this->makeActivePo([$this->poAsset()]);

        $this->actingAs($this->poUser())->withSession($this->tenantSession())
            ->get(route('purchase-orders.edit', $order))
            ->assertStatus(303);
        $this->actingAs($this->poUser('bendahara'))->withSession($this->tenantSession())
            ->get(route('purchase-orders.edit', $order))
            ->assertForbidden();
    }

    public function test_the_edit_screen_renders_for_a_draft_with_the_frozen_revision_prop(): void
    {
        $order = $this->makeDraft([$this->poAsset()]);

        $this->actingAs($this->poUser())->withSession($this->tenantSession())
            ->get(route('purchase-orders.edit', $order))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('purchase-orders/form')->where('purchase_order.revision', 1)->etc());
    }
}
