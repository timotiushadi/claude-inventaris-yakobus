<?php

namespace Tests\Feature\FollowUps;

use App\Models\FollowUpItem;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorStatusProposal;
use App\Support\FollowUps\FollowUpCloser;
use App\Support\FollowUps\FollowUpRowPayload;
use App\Support\Menu\MenuBuilder;
use App\Support\Tenancy\TenantContext;
use App\Support\VendorProposals\VendorProposalDecider;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsFollowUps;
use Tests\Concerns\LoadsDeferredInertiaProps;
use Tests\TestCase;

/**
 * Checkpoint 6.10b, FB1 sampai FB8 dan FB10 -- layar Daftar Tindak Lanjut (SCR-G11, `follow-ups.index`). Data dibangun lewat jalur NYATA
 * (pemutus usulan, Batal PO) dan role dari seed sungguhan; data tenant lain lewat pabrik dengan keberadaan yang diasersi lewat
 * `DB::table`. FB11 (Tugas Saya) ada di `TasksControllerTest`, FB9 di `FollowUpCloseHttpTest` (F22), FB12-FB14 di
 * `StatusProposalListScreenTest`.
 */
class FollowUpScreenTest extends TestCase
{
    use BuildsFollowUps, LoadsDeferredInertiaProps, RefreshDatabase;

    private const ROLES = ['admin', 'inventaris', 'sarpras', 'bendahara', 'sekretariat', 'romo', 'auditor'];

    /** Kunci baris (daftar putih {@see FollowUpRowPayload}). */
    private const ROW_KEYS = ['id', 'status', 'origin', 'auto_rejection', 'created_at', 'age_days', 'asset', 'current_status', 'proposal', 'purchase_order', 'closed_by_name', 'closed_at', 'closed_note', 'can'];

    private const PAGINATION_KEYS = ['current_page', 'data', 'from', 'last_page', 'next_url', 'per_page', 'prev_url', 'to', 'total'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        $this->fakeVendorPhotoDisk();
        $this->deferredScreenKeys = ['follow_ups'];
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private function tenantSession(?Tenant $tenant = null): array
    {
        return [TenantContext::SESSION_KEY => ($tenant ?? $this->tenant)->id];
    }

    /**
     * @return array{initial: TestResponse, partial: TestResponse, page: array<string, mixed>, props: array<string, mixed>, deferred: array<string, mixed>}
     */
    private function screen(string $query = '', ?User $user = null, ?Tenant $tenant = null): array
    {
        return $this->loadScreen(route('follow-ups.index').$query, $user ?? $this->poUser('inventaris', $tenant), $this->tenantSession($tenant), ['follow_ups']);
    }

    private function at(string $moment): void
    {
        $this->travelTo(CarbonImmutable::parse($moment, 'UTC'));
    }

    // FB1
    public function test_fb1_only_the_inventory_role_may_open_the_list_and_a_custom_role_with_only_followup_manage_is_forbidden(): void
    {
        foreach (self::ROLES as $role) {
            $response = $this->actingAs($this->poUser($role))->withSession($this->tenantSession())->get(route('follow-ups.index'));

            if ($role === 'inventaris') {
                $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('follow-ups/index'));
            } else {
                $response->assertForbidden();
            }
        }

        $custom = $this->userWithRole($this->tenant, $this->roleWith('followup_saja', ['maintenance.followup.manage']));
        $this->actingAs($custom)->withSession($this->tenantSession())->get(route('follow-ups.index'))->assertForbidden();
    }

    // FB2
    public function test_fb2_the_first_request_defers_the_rows_and_runs_only_two_follow_up_queries(): void
    {
        $this->factoryFollowUps(3);
        $this->assertSame(3, DB::table('follow_up_items')->where('tenant_id', $this->tenant->id)->count(), 'Prasyarat: tiga baris.');
        $officer = $this->poUser('inventaris');

        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->actingAs($officer)->withSession($this->tenantSession())->get(route('follow-ups.index'))->assertOk();
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        /** @var array<string, mixed> $page */
        $page = $response->viewData('page');
        $this->assertArrayNotHasKey('follow_ups', $page['props']);
        $this->assertSame(['default' => ['follow_ups']], $page['deferredProps']);

        $sql = array_column($log, 'query');
        $this->assertCount(2, array_filter($sql, fn (string $query): bool => str_contains($query, 'follow_up_items')), 'exists + count');

        foreach (['vendor_status_proposals', 'master_statuses', 'purchase_orders'] as $table) {
            $this->assertCount(0, array_filter($sql, fn (string $query): bool => str_contains($query, $table)), "Tidak ada kueri ke {$table} di permintaan awal.");
        }
    }

    // FB3
    public function test_fb3_the_payload_shape_order_age_and_close_right(): void
    {
        $this->at('2026-11-14 17:30:00');
        $world = $this->pendingWorld(2);
        $decider = app(VendorProposalDecider::class);
        $officer = $this->poUser('inventaris');
        $decider->approve($world['proposals'][0]->fresh(), $officer, 'R1');
        $this->at('2026-11-14 18:30:00');
        $decider->reject($world['proposals'][1]->fresh(), $officer, 'R4');
        $r1 = $this->followUpOf($world['proposals'][0]);
        $r4 = $this->followUpOf($world['proposals'][1]);
        app(FollowUpCloser::class)->close($r4, $officer, 'selesai');
        $this->at('2026-11-18 03:00:00');

        $screen = $this->screen('?status=semua', $officer);
        $follow = $screen['deferred']['follow_ups'];

        $this->assertEqualsCanonicalizing(self::PAGINATION_KEYS, array_keys($follow));
        $this->assertSame(25, $follow['per_page']);
        $this->assertSame([$r1->id, $r4->id], array_column($follow['data'], 'id'), 'Urutan created_at naik.');

        foreach ($follow['data'] as $row) {
            $this->assertEqualsCanonicalizing(self::ROW_KEYS, array_keys($row));
        }

        $this->assertSame(3, $follow['data'][0]['age_days'], '15 Nov WIB sampai 18 Nov WIB.');
        $this->assertTrue($follow['data'][0]['can']['close']);
        $this->assertSame('terbuka', $follow['data'][0]['status']);
        $this->assertNull($follow['data'][1]['age_days']);
        $this->assertFalse($follow['data'][1]['can']['close'], 'Baris ditutup tidak dapat ditutup lagi.');
        $this->assertSame('ditutup', $follow['data'][1]['status']);
    }

    // FB4
    public function test_fb4_filters_are_echoed_without_page_or_unknown_keys_and_can_lists_exact_keys(): void
    {
        $this->factoryFollowUps(1);
        $query = '?status=semua&origin=ditolak&asset=%20&from=2026-13-01&po=PO1&page=1&foo=x';
        $props = $this->screen($query)['page']['props'];

        $this->assertSame(['status' => 'semua', 'origin' => 'ditolak', 'po' => 'PO1'], $props['filters']);
        $this->assertSame([], $this->screen()['page']['props']['filters'], 'Tanpa query: larik kosong.');
        $this->assertEqualsCanonicalizing(['close', 'move', 'view_asset', 'view_purchase_order'], array_keys($props['can']));
        $this->assertEquals(['close' => true, 'move' => true, 'view_asset' => true, 'view_purchase_order' => true], $props['can']);
    }

    // FB5
    public function test_fb5_a_page_beyond_the_last_is_redirected_while_an_empty_list_is_not(): void
    {
        $this->factoryFollowUps(3);
        $officer = $this->poUser('inventaris');

        $response = $this->actingAs($officer)->withSession($this->tenantSession())->get(route('follow-ups.index', ['page' => 99, 'status' => 'semua']));
        $response->assertStatus(302);
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertSame(['page' => '1', 'status' => 'semua'], $query);

        $this->factoryFollowUps(27);
        $this->assertSame(30, DB::table('follow_up_items')->where('tenant_id', $this->tenant->id)->count(), 'Prasyarat: 30 baris.');
        $second = $this->screen('?page=2', $officer);
        $this->assertCount(5, $second['deferred']['follow_ups']['data']);

        DB::table('follow_up_items')->delete();
        $this->actingAs($officer)->withSession($this->tenantSession())->get(route('follow-ups.index', ['page' => 5]))->assertOk();
    }

    // FB6
    public function test_fb6_rows_and_counts_never_cross_tenants_even_with_the_same_order_number(): void
    {
        $mine = $this->factoryFollowUp();
        $foreign = $this->factoryFollowUp($this->other);
        $number = (string) DB::table('purchase_orders')->where('tenant_id', $this->tenant->id)->value('po_number');
        DB::table('purchase_orders')->where('tenant_id', $this->other->id)->update(['po_number' => $number]);
        $this->assertSame(2, DB::table('purchase_orders')->where('po_number', $number)->count(), 'Prasyarat: dua PO bernomor sama di dua tenant.');
        $this->assertSame(1, DB::table('follow_up_items')->where('tenant_id', $this->other->id)->count());

        $screen = $this->screen('?po='.urlencode($number));
        $this->assertSame([$mine->id], array_column($screen['deferred']['follow_ups']['data'], 'id'));
        $this->assertNotContains($foreign->id, array_column($screen['deferred']['follow_ups']['data'], 'id'));

        $third = Tenant::factory()->create();
        $empty = $this->screen('', $this->poUser('inventaris', $third), $third);
        $this->assertFalse($empty['page']['props']['has_any']);
        $this->assertSame(0, $empty['page']['props']['open_count']);
        $this->assertSame(1, $this->screen()['page']['props']['open_count']);
        $this->assertTrue($this->screen()['page']['props']['has_any']);
    }

    // FB7
    public function test_fb7_the_deferred_query_count_does_not_grow_with_the_number_of_rows(): void
    {
        $officer = $this->poUser('inventaris');
        $this->factoryFollowUps(1);
        $one = count($this->deferredQueries(route('follow-ups.index'), ['follow_ups'], $officer, $this->tenantSession(), 'follow_ups.data', 1));
        $this->factoryFollowUps(24);
        $many = count($this->deferredQueries(route('follow-ups.index'), ['follow_ups'], $officer, $this->tenantSession(), 'follow_ups.data', 25));

        $this->assertSame($one, $many, "Jumlah kueri: 1 baris = {$one}, 25 baris = {$many}.");
    }

    // FB8
    public function test_fb8_prev_and_next_urls_keep_the_filters(): void
    {
        $this->factoryFollowUps(30);

        $first = $this->screen('?status=semua')['deferred']['follow_ups'];
        parse_str((string) parse_url((string) $first['next_url'], PHP_URL_QUERY), $next);
        $this->assertSame('semua', $next['status'] ?? null);
        $this->assertSame('2', $next['page'] ?? null);

        $second = $this->screen('?status=semua&page=2')['deferred']['follow_ups'];
        parse_str((string) parse_url((string) $second['prev_url'], PHP_URL_QUERY), $prev);
        $this->assertSame('semua', $prev['status'] ?? null);
    }

    // FB10
    public function test_fb10_the_maintenance_menu_has_four_children_in_order_and_follows_the_policies_for_every_role(): void
    {
        $inventaris = app(MenuBuilder::class)->build($this->poUser('inventaris'));
        $maintenance = collect($inventaris)->firstWhere('key', 'maintenance');

        $this->assertNotNull($maintenance);
        $this->assertSame(['recommendations', 'purchase_orders', 'status_proposals', 'follow_ups'], array_column($maintenance['children'], 'key'));
        $this->assertSame(['/maintenance/recommendations', '/purchase-orders', '/maintenance/status-proposals', '/maintenance/follow-ups'], array_column($maintenance['children'], 'href'));
        $this->assertSame(array_map(fn (string $key): string => "shell.maintenance_menu.{$key}", ['recommendations', 'purchase_orders', 'status_proposals', 'follow_ups']), array_column($maintenance['children'], 'label_key'));

        foreach (['status_proposals', 'follow_ups'] as $key) {
            $this->assertTrue(Lang::has("ui.shell.maintenance_menu.{$key}"));
        }

        $this->assertSame('Usulan Status Vendor', __('ui.shell.maintenance_menu.status_proposals'));
        $this->assertSame('Daftar Tindak Lanjut', __('ui.shell.maintenance_menu.follow_ups'));

        foreach (self::ROLES as $role) {
            $user = $this->poUser($role);
            $children = array_column(collect(app(MenuBuilder::class)->build($user))->firstWhere('key', 'maintenance')['children'] ?? [], 'key');

            $this->assertSame($user->can('viewAny', FollowUpItem::class), in_array('follow_ups', $children, true), "follow_ups untuk {$role}");
            $this->assertSame($user->can('viewAny', VendorStatusProposal::class), in_array('status_proposals', $children, true), "status_proposals untuk {$role}");
        }

        foreach (['admin', 'sarpras'] as $role) {
            $children = array_column(collect(app(MenuBuilder::class)->build($this->poUser($role)))->firstWhere('key', 'maintenance')['children'], 'key');
            $this->assertSame(['recommendations', 'purchase_orders'], $children, $role);
        }
    }
}
