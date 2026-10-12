<?php

namespace Tests\Feature\Http\Controllers;

use App\Http\Controllers\DashboardController;
use App\Models\Tenant;
use App\Support\Dashboard\DashboardComposer;
use App\Support\Dashboard\FixtureDashboardProvider;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use ReflectionClassConstant;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 2.11 -- SCR-B01 Dashboard Tenant Aktif. Angka yang diperiksa
 * berasal dari fixture SY/AG ({@see FixtureDashboardProvider},
 * checkpoint 2.10) -- lihat `database/fixtures/dashboard/`. Logika
 * penggabungan/pengurutan Level 1 sendiri sudah diuji terisolasi di
 * `DashboardComposerTest`; test ini memeriksa kontroler benar-benar
 * menyambungkannya jadi props Inertia yang tepat (per role, banner, deferred
 * per blok, graceful-degrade href).
 *
 * Peran null di {@see DashboardComposer} tidak diuji
 * di sini: `RequireTenantContext` sudah menolak request sebelum kontroler ini
 * pernah jalan bila pengguna tidak punya baris role sama sekali (tidak ada
 * tenant granted -- lihat `ResolveTenantContext`). Kasus itu sudah diuji
 * terisolasi di `DashboardComposerTest::test_level1_for_unknown_or_null_role_is_empty`.
 */
class DashboardControllerTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    public function test_inventaris_level1_is_the_merged_action_queue_from_sy_fixture_data(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'SY']);
        $user = $this->userWithRole($tenant, $this->roleWith('inventaris', []));

        $response = $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $tenant->id])
            ->get(route('dashboard'));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('dashboard.role', 'inventaris')
            // usingFixtureData dihitung ulang di kontroler sendiri (lihat
            // PHPDoc DashboardController) -- kalau ini kembali hilang berarti
            // prop bersama HandleInertiaRequests menimpanya lagi.
            ->where('dashboard.usingFixtureData', true)
            ->where('dashboard.level1.kind', 'queue')
            ->where('dashboard.level1.total', 4)
            ->where('dashboard.level2Blocks', ['procurement_status', 'stock_opname_progress', 'child_item_due_dates', 'active_loans'])
            ->where('dashboard.level3Blocks', ['asset_statistics', 'asset_counts'])
        );

        $page = $response->viewData('page');
        $this->assertSame(
            ['aud-sy-1', 'po-sy-1', 'tl-sy-1'],
            array_column($page['props']['dashboard']['level1']['items'], 'id'),
        );

        // Level 2 + Level 3 sepenuhnya lewat deferred prop, tidak satu pun
        // dikirim langsung di payload awal (ST-P1). Satu grup per kunci blok
        // (bukan satu grup "default" bersama) supaya blok cepat sungguh tidak
        // menunggu blok lambat -- tiap grup jadi permintaan partial reload
        // tersendiri di sisi klien.
        $this->assertSame([], $page['props']['dashboard']['blocks']);
        $expectedKeys = ['procurement_status', 'stock_opname_progress', 'child_item_due_dates', 'active_loans', 'asset_statistics', 'asset_counts'];
        foreach ($expectedKeys as $key) {
            $this->assertSame(["dashboard.blocks.{$key}"], $page['deferredProps'][$key]);
        }
    }

    public function test_sarpras_level1_only_counts_po_physical_signatures_from_sy_fixture(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'SY']);
        $user = $this->userWithRole($tenant, $this->roleWith('sarpras', []));

        $response = $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $tenant->id])
            ->get(route('dashboard'));

        // SY punya 2 pending_signatures (po_physical + audit_recap) -- Sarpras
        // cuma boleh melihat baris po_physical (DASHBOARD_BLOCK_MAPPING.md).
        $response->assertInertia(fn (Assert $page) => $page
            ->where('dashboard.role', 'sarpras')
            ->where('dashboard.level1.kind', 'queue')
        );

        $items = $response->viewData('page')['props']['dashboard']['level1']['items'];
        $this->assertContains('sig-sy-1', array_column($items, 'id'));
        $this->assertNotContains('sig-sy-2', array_column($items, 'id'));
    }

    public function test_romo_level1_queue_never_gets_a_lihat_semua_link(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'SY']);
        $user = $this->userWithRole($tenant, $this->roleWith('romo', []));

        $response = $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $tenant->id])
            ->get(route('dashboard'));

        $level1 = $response->viewData('page')['props']['dashboard']['level1'];

        // Romo punya antrian gabungan (kind queue) tapi SCR-B02 Tugas Saya
        // tidak dirender untuknya (Blueprint AC-09) -- sengaja tanpa detailHref,
        // walau rute `tasks.index` sekarang ada.
        $this->assertSame('queue', $level1['kind']);
        $this->assertArrayNotHasKey('detailHref', $level1);
    }

    /**
     * `tasks.index` sungguhan lahir di checkpoint 2.12 -- detailHref sekarang
     * selalu aktif bagi Inventaris/Admin/Sarpras, bukan lagi menunggu
     * `Route::has()` seperti saat test ini ditulis di 2.11. Mekanisme
     * graceful-degrade `Route::has()` itu sendiri masih diuji generik lewat
     * blok Level 2/3 lain yang rutenya memang belum ada (lihat test lain di
     * kelas ini) -- test ini sekarang memeriksa bahwa 2.12 benar-benar
     * menyambungkannya, bukan mekanismenya sendiri.
     */
    public function test_action_queue_detail_link_points_to_the_real_tasks_index_route(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'SY']);
        $user = $this->userWithRole($tenant, $this->roleWith('inventaris', ['task.view']));

        $response = $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $tenant->id])
            ->get(route('dashboard'));

        $this->assertSame(
            route('tasks.index', absolute: false),
            $response->viewData('page')['props']['dashboard']['level1']['detailHref'],
        );
    }

    public function test_audit_period_banner_shows_only_while_rooms_remain_unaudited(): void
    {
        $role = $this->roleWith('bendahara', []);

        $sy = Tenant::factory()->create(['code' => 'SY']);
        $syUser = $this->userWithRole($sy, $role);

        // SY: 18/24 ruangan -- periode masih berjalan.
        $syResponse = $this->actingAs($syUser)
            ->withSession([TenantContext::SESSION_KEY => $sy->id])
            ->get(route('dashboard'));
        $syResponse->assertInertia(fn (Assert $page) => $page
            ->where('dashboard.banners.auditPeriod', ['roomsAudited' => 18, 'roomsTotal' => 24])
        );

        // AG: 3/3 ruangan -- periode sudah tuntas, pita tidak tampil.
        $ag = Tenant::factory()->create(['code' => 'AG']);
        $agUser = $this->userWithRole($ag, $role);

        $agResponse = $this->actingAs($agUser)
            ->withSession([TenantContext::SESSION_KEY => $ag->id])
            ->get(route('dashboard'));
        $agResponse->assertInertia(fn (Assert $page) => $page
            ->where('dashboard.banners.auditPeriod', null)
        );
    }

    public function test_pending_tenant_transfer_banner_shows_only_when_a_transfer_is_tertahan(): void
    {
        $role = $this->roleWith('bendahara', []);

        $sy = Tenant::factory()->create(['code' => 'SY']);
        $syUser = $this->userWithRole($sy, $role);

        // SY punya 1 baris pending_tenant_transfers (BR-175).
        $syResponse = $this->actingAs($syUser)
            ->withSession([TenantContext::SESSION_KEY => $sy->id])
            ->get(route('dashboard'));
        $syResponse->assertInertia(fn (Assert $page) => $page
            ->where('dashboard.banners.pendingTenantTransfers.count', 1)
        );

        // AG tidak punya perpindahan Tertahan sama sekali.
        $ag = Tenant::factory()->create(['code' => 'AG']);
        $agUser = $this->userWithRole($ag, $role);

        $agResponse = $this->actingAs($agUser)
            ->withSession([TenantContext::SESSION_KEY => $ag->id])
            ->get(route('dashboard'));
        $agResponse->assertInertia(fn (Assert $page) => $page
            ->where('dashboard.banners.pendingTenantTransfers', null)
        );
    }

    /**
     * Sejak 5.1b `movements.index` ada (Riwayat Pemindahan), tetapi blok
     * peminjaman aktif dan pita Tertahan bukan miliknya. Sejak 5.4b `loans.index`
     * (Daftar Peminjaman Aktif) ada, jadi blok peminjaman aktif bertautan ke `/loans`;
     * pita Tertahan diarahkan ke `transfer-ledger.index`, yang hidup sejak 5.5b (G-113):
     * tautannya kini `/transfer-ledger` (tadinya null lewat `Route::has()`).
     */
    public function test_loan_and_tertahan_links_do_not_point_to_the_transfer_history(): void
    {
        $detailRoutes = (new ReflectionClassConstant(DashboardController::class, 'DETAIL_ROUTES'))->getValue();

        $this->assertSame('loans.index', $detailRoutes['active_loans']);
        $this->assertSame('transfer-ledger.index', $detailRoutes['tertahan_banner']);
        $this->assertNotContains('movements.index', $detailRoutes);

        $tenant = Tenant::factory()->create(['code' => 'SY']);
        $user = $this->userWithRole($tenant, $this->roleWith('bendahara', []));

        $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $tenant->id])
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('dashboard.banners.pendingTenantTransfers.href', '/transfer-ledger?status=tertahan'));
        $this->assertSame('/transfer-ledger', route('transfer-ledger.index', absolute: false));
    }

    /**
     * Checkpoint 5.4b: blok peminjaman aktif bertautan ke Daftar Peminjaman Aktif (`/loans`)
     * bagi Inventaris dan Admin. Blok dikirim sebagai deferred prop, jadi dibaca lewat
     * partial reload.
     */
    public function test_the_active_loans_block_links_to_the_loan_list_for_inventaris_and_admin(): void
    {
        $this->assertSame('/loans', route('loans.index', absolute: false));

        $tenant = Tenant::factory()->create(['code' => 'SY']);

        foreach (['inventaris', 'admin'] as $roleCode) {
            $user = $this->userWithRole($tenant, $this->roleWith($roleCode, []));
            $session = [TenantContext::SESSION_KEY => $tenant->id];

            $version = $this->actingAs($user)->withSession($session)->get(route('dashboard'))->viewData('page')['version'];

            $partial = $this->actingAs($user)->withSession($session)->getJson(route('dashboard'), [
                'X-Inertia' => 'true',
                'X-Inertia-Version' => $version,
                'X-Inertia-Partial-Component' => 'dashboard',
                'X-Inertia-Partial-Data' => 'dashboard.blocks.active_loans',
            ]);

            $partial->assertOk();
            $this->assertSame('/loans', $partial->json('props.dashboard.blocks.active_loans.detailHref'), $roleCode);
        }
    }

    public function test_bendahara_level1_carries_the_value_summary_not_a_queue(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'SY']);
        $user = $this->userWithRole($tenant, $this->roleWith('bendahara', []));

        $response = $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $tenant->id])
            ->get(route('dashboard'));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('dashboard.level1', [
                'kind' => 'value',
                'data' => ['acquisition_value' => 850_000_000, 'book_value' => 612_400_000],
            ])
            ->where('dashboard.level2Blocks', ['depreciation', 'maintenance_expense'])
            ->where('dashboard.level3Blocks', ['report_shortcuts'])
        );
    }
}
