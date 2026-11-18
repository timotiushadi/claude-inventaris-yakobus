<?php

namespace Tests\Feature\FollowUps;

use App\Support\Tenancy\TenantContext;
use App\Support\VendorProposals\VendorProposalDecider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsFollowUps;
use Tests\Concerns\LoadsDeferredInertiaProps;
use Tests\TestCase;

/**
 * Checkpoint 6.10b, FB12 sampai FB14 -- layar baca-saja Usulan Status Vendor lintas PO (IA 7.5, `status-proposals.index`). Usulan
 * menunggu dibangun lewat penulis resmi (pemutus untuk yang diputuskan); tenant lain lewat pabrik dengan keberadaan yang diasersi.
 */
class StatusProposalListScreenTest extends TestCase
{
    use BuildsFollowUps, LoadsDeferredInertiaProps, RefreshDatabase;

    private const ROLES = ['admin', 'inventaris', 'sarpras', 'bendahara', 'sekretariat', 'romo', 'auditor'];

    private const ROW_KEYS = ['id', 'asset', 'current_status', 'proposed_status', 'purchase_order', 'created_at', 'session_label'];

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

    /**
     * @return array<string, mixed>
     */
    private function tenantSession(): array
    {
        return [TenantContext::SESSION_KEY => $this->tenant->id];
    }

    // FB12
    public function test_fb12_only_the_inventory_role_may_open_the_pending_proposal_list(): void
    {
        foreach (self::ROLES as $role) {
            $response = $this->actingAs($this->poUser($role))->withSession($this->tenantSession())->get(route('status-proposals.index'));

            if ($role === 'inventaris') {
                $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('status-proposals/index'));
            } else {
                $response->assertForbidden();
            }
        }
    }

    // FB13
    public function test_fb13_pending_rows_of_the_active_tenant_only_without_any_note_and_with_the_exact_keys(): void
    {
        $first = $this->pendingWorld(3);
        $this->pendingWorld(1);
        app(VendorProposalDecider::class)->approve($first['proposals'][0]->fresh(), $this->poUser('inventaris'), 'diputuskan');
        $this->factoryProposal($this->other, null);
        $this->assertSame(1, DB::table('vendor_status_proposals')->where('tenant_id', $this->other->id)->where('decision', 'menunggu')->count(), 'Prasyarat: satu usulan menunggu di tenant B.');
        $this->assertSame(3, DB::table('vendor_status_proposals')->where('tenant_id', $this->tenant->id)->where('decision', 'menunggu')->count(), 'Prasyarat: tiga menunggu di tenant A.');
        DB::table('vendor_status_proposals')->update(['vendor_note' => 'CATATAN-RAHASIA-VND']);

        $officer = $this->poUser('inventaris');
        $screen = $this->loadScreen(route('status-proposals.index'), $officer, $this->tenantSession(), ['pending_proposals']);
        $rows = $screen['deferred']['pending_proposals']['data'];

        $expected = DB::table('vendor_status_proposals')->where('tenant_id', $this->tenant->id)->where('decision', 'menunggu')->orderBy('created_at')->orderBy('id')->pluck('id')->all();
        $this->assertSame($expected, array_column($rows, 'id'));
        $this->assertCount(3, $rows);

        foreach ($rows as $row) {
            $this->assertEqualsCanonicalizing(self::ROW_KEYS, array_keys($row));
        }

        $this->assertEqualsCanonicalizing(['view_asset', 'view_purchase_order'], array_keys($screen['page']['props']['can']));
        $this->assertStringNotContainsString('CATATAN-RAHASIA-VND', (string) $screen['initial']->getContent());
        $this->assertStringNotContainsString('CATATAN-RAHASIA-VND', (string) $screen['partial']->getContent());

        // Permintaan awal tidak menyentuh tabel usulan (baris tertunda).
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($officer)->withSession($this->tenantSession())->get(route('status-proposals.index'))->assertOk();
        $log = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertCount(0, array_filter(array_column($log, 'query'), fn (string $query): bool => str_contains($query, 'vendor_status_proposals')));
    }

    // FB14
    public function test_fb14_a_page_beyond_the_last_is_redirected_to_the_last_page(): void
    {
        $this->pendingWorld(3);

        $response = $this->actingAs($this->poUser('inventaris'))->withSession($this->tenantSession())->get(route('status-proposals.index', ['page' => 9]));

        $response->assertStatus(302);
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertSame(['page' => '1'], $query);
    }
}
