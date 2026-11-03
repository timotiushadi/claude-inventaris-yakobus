<?php

namespace Tests\Feature\Support;

use App\Models\Tenant;
use App\Support\Menu\MenuBuilder;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use LogicException;
use ReflectionMethod;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 2.9 -- MenuBuilder (UI Blueprint §3, ADR-0003). Dua saringan
 * diuji terpisah: kapabilitas (N-01/K-04) dan rute terdaftar (N-06), karena
 * keduanya harus berlaku BERSAMA, bukan cukup salah satu.
 */
class MenuBuilderTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    public function test_only_nodes_with_a_real_route_appear(): void
    {
        $tenant = Tenant::factory()->create();
        // dashboard.view dipegang role apa pun -- lihat matriks PRD-10.
        $user = $this->userWithRole($tenant, $this->roleWith('inventaris', ['dashboard.view', 'asset.view']));
        app(TenantContext::class)->set($tenant, remember: false);

        $menu = app(MenuBuilder::class)->build($user);

        // Sejak 4.4a rute assets.index ada, jadi Aset ikut muncul; kapabilitas
        // lain (task.view, dst.) tidak dipegang atau rutenya belum ada (N-06).
        $this->assertSame(['dashboard', 'asset'], array_column($menu, 'key'));
    }

    public function test_a_node_appears_once_its_route_exists_and_the_capability_is_held(): void
    {
        Route::name('assets.index')->get('/uji-menu-aset', fn () => 'ok');

        $tenant = Tenant::factory()->create();
        $user = $this->userWithRole($tenant, $this->roleWith('inventaris', ['dashboard.view', 'asset.view']));
        app(TenantContext::class)->set($tenant, remember: false);

        $menu = app(MenuBuilder::class)->build($user);

        $this->assertContains('asset', array_column($menu, 'key'));
    }

    public function test_a_node_stays_hidden_when_the_route_exists_but_the_capability_is_missing(): void
    {
        Route::name('assets.index')->get('/uji-menu-aset', fn () => 'ok');

        $tenant = Tenant::factory()->create();
        // Role ini tidak memegang asset.view sama sekali.
        $user = $this->userWithRole($tenant, $this->roleWith('auditor', ['dashboard.view']));
        app(TenantContext::class)->set($tenant, remember: false);

        $menu = app(MenuBuilder::class)->build($user);

        $this->assertNotContains('asset', array_column($menu, 'key'));
    }

    public function test_scan_appears_only_for_holders_of_the_scan_capability(): void
    {
        $tenant = Tenant::factory()->create();
        app(TenantContext::class)->set($tenant, remember: false);

        $holder = $this->userWithRole($tenant, $this->roleWith('auditor', ['asset.scan-qr']));
        $nonHolder = $this->userWithRole($tenant, $this->roleWith('bendahara', ['dashboard.view']));

        $this->assertContains('scan', array_column(app(MenuBuilder::class)->build($holder), 'key'));
        $this->assertNotContains('scan', array_column(app(MenuBuilder::class)->build($nonHolder), 'key'));
    }

    public function test_movement_appears_for_holders_of_movement_view_only(): void
    {
        $tenant = Tenant::factory()->create();
        app(TenantContext::class)->set($tenant, remember: false);

        $holder = $this->userWithRole($tenant, $this->roleWith('romo', ['movement.view']));
        $nonHolder = $this->userWithRole($tenant, $this->roleWith('bendahara', ['dashboard.view', 'asset.view']));

        $menu = app(MenuBuilder::class)->build($holder);
        $this->assertContains('movement', array_column($menu, 'key'));
        $this->assertSame(route('movements.index', absolute: false), $menu[array_search('movement', array_column($menu, 'key'), true)]['href']);
        $this->assertNotContains('movement', array_column(app(MenuBuilder::class)->build($nonHolder), 'key'));
    }

    public function test_menu_items_carry_a_resolvable_href(): void
    {
        $tenant = Tenant::factory()->create();
        $user = $this->userWithRole($tenant, $this->roleWith('inventaris', ['dashboard.view']));
        app(TenantContext::class)->set($tenant, remember: false);

        $menu = app(MenuBuilder::class)->build($user);

        $this->assertSame(route('dashboard', absolute: false), $menu[0]['href']);
    }

    public function test_master_data_stays_hidden_while_no_permitted_master_screen_is_built(): void
    {
        // Tanpa kapabilitas master apa pun, grup berkatalog tidak boleh muncul
        // kosong. (Sejak 3.4 tidak ada lagi kapabilitas master yang layarnya
        // belum dibangun, jadi penahannya kini kapabilitas itu sendiri.)
        $tenant = Tenant::factory()->create();
        $user = $this->userWithRole($tenant, $this->roleWith('bendahara', ['dashboard.view']));
        app(TenantContext::class)->set($tenant, remember: false);

        $menu = app(MenuBuilder::class)->build($user);

        $this->assertNotContains('master_data', array_column($menu, 'key'));
    }

    public function test_master_data_carries_only_children_that_are_built_and_permitted(): void
    {
        Route::name('master-data.units.index')->get('/master-data/units', fn () => 'ok');
        Route::name('master-data.statuses.index')->get('/master-data/statuses', fn () => 'ok');

        $tenant = Tenant::factory()->create();
        // Memegang kapabilitas Satuan Hitung, tidak memegang master.status.view.
        $user = $this->userWithRole($tenant, $this->roleWith('admin', ['dashboard.view', 'master.other.manage']));
        app(TenantContext::class)->set($tenant, remember: false);

        $menu = app(MenuBuilder::class)->build($user);
        $group = collect($menu)->firstWhere('key', 'master_data');

        $this->assertNotNull($group);
        $this->assertSame(route('master-data.index', absolute: false), $group['href']);
        // Satuan Hitung, Kata Kunci (3.2), Alasan Pemindahan dan Divisi (3.4)
        // -- semuanya master.other.manage; Status Aset tertahan karena
        // master.status.view tidak dipegang.
        $this->assertSame(['units', 'transfer_reasons', 'consumable_keywords', 'divisions', 'main_locations', 'work_types'], array_column($group['children'], 'key'));
        $this->assertSame('/master-data/units', $group['children'][0]['href']);
        $this->assertSame('master_data.entries.units', $group['children'][0]['label_key']);
    }

    public function test_master_data_stays_hidden_when_every_built_child_is_forbidden(): void
    {
        Route::name('master-data.units.index')->get('/master-data/units', fn () => 'ok');

        $tenant = Tenant::factory()->create();
        // Tanpa kapabilitas master apa pun: Satuan Hitung yang sudah dibangun
        // butuh master.other.manage (Blueprint §7, L06 Admin saja), dan
        // seluruh layar lain sudah dibangun sampai 3.4.
        $user = $this->userWithRole($tenant, $this->roleWith('bendahara', ['dashboard.view']));
        app(TenantContext::class)->set($tenant, remember: false);

        $menu = app(MenuBuilder::class)->build($user);

        $this->assertNotContains('master_data', array_column($menu, 'key'));
    }

    public function test_the_asset_group_lists_the_asset_list_first_then_drafts_and_create(): void
    {
        $tenant = Tenant::factory()->create();
        // Checkpoint 4.4a: Daftar Aset (assets.index) kini terdaftar dan
        // menjadi anak pertama, di depan Draft Aset dan Catat Aset Baru.
        $user = $this->userWithRole($tenant, $this->roleWith('inventaris', ['dashboard.view', 'asset.view', 'asset.manage', 'asset.bulk-draft']));
        app(TenantContext::class)->set($tenant, remember: false);

        $menu = app(MenuBuilder::class)->build($user);
        $asset = collect($menu)->firstWhere('key', 'asset');

        $this->assertNotNull($asset);
        $this->assertSame(['list', 'drafts', 'create', 'bulk', 'invoice'], array_column($asset['children'], 'key'));
        $this->assertSame(route('assets.index', absolute: false), $asset['href']);
        $this->assertSame('shell.asset_menu.list', $asset['children'][0]['label_key']);
    }

    public function test_a_viewer_sees_only_the_asset_list_under_the_asset_group(): void
    {
        $tenant = Tenant::factory()->create();
        $user = $this->userWithRole($tenant, $this->roleWith('bendahara', ['dashboard.view', 'asset.view']));
        app(TenantContext::class)->set($tenant, remember: false);

        $menu = app(MenuBuilder::class)->build($user);
        $asset = collect($menu)->firstWhere('key', 'asset');

        $this->assertNotNull($asset);
        $this->assertSame(['list'], array_column($asset['children'], 'key'));
        $this->assertSame(route('assets.index', absolute: false), $asset['href']);
    }

    public function test_the_movement_group_lists_history_then_active_loans_then_the_ledger(): void
    {
        $tenant = Tenant::factory()->create();
        app(TenantContext::class)->set($tenant, remember: false);
        $user = $this->userWithRole($tenant, $this->roleWith('romo', ['dashboard.view', 'movement.view']));

        $menu = app(MenuBuilder::class)->build($user);
        $movement = collect($menu)->firstWhere('key', 'movement');

        $this->assertNotNull($movement);
        $this->assertSame(['history', 'loans', 'ledger'], array_column($movement['children'], 'key'));
        $this->assertSame(
            ['shell.movement_menu.history', 'shell.movement_menu.loans', 'shell.movement_menu.ledger'],
            array_column($movement['children'], 'label_key'),
        );
        $this->assertSame('Buku Antar Tenant', __('ui.shell.movement_menu.ledger'));
        $this->assertSame(
            [route('movements.index', absolute: false), route('loans.index', absolute: false), route('transfer-ledger.index', absolute: false)],
            array_column($movement['children'], 'href'),
        );
        $this->assertSame(route('movements.index', absolute: false), $movement['href']);
        $this->assertSame('/loans', $movement['children'][1]['href']);
    }

    // P6 (6.4b, K-5); 6.5b menambah anak `purchase_orders` (P24).
    public function test_the_maintenance_group_lists_exactly_the_recommendations_and_purchase_order_children_and_hides_without_the_capability(): void
    {
        $tenant = Tenant::factory()->create();
        app(TenantContext::class)->set($tenant, remember: false);
        $holder = $this->userWithRole($tenant, $this->roleWith('sarpras', ['dashboard.view', 'maintenance.view']));
        $auditor = $this->userWithRole($tenant, $this->roleWith('auditor', ['dashboard.view']));

        $maintenance = collect(app(MenuBuilder::class)->build($holder))->firstWhere('key', 'maintenance');

        $this->assertNotNull($maintenance);
        $this->assertSame(['recommendations', 'purchase_orders'], array_column($maintenance['children'], 'key'));
        $this->assertSame(['shell.maintenance_menu.recommendations', 'shell.maintenance_menu.purchase_orders'], array_column($maintenance['children'], 'label_key'));
        $this->assertSame(route('maintenance.recommendations.index', absolute: false), $maintenance['href']);
        $this->assertSame('/maintenance/recommendations', $maintenance['children'][0]['href']);
        $this->assertSame('/purchase-orders', $maintenance['children'][1]['href']);
        $this->assertSame('Rekomendasi Rutin', __('ui.shell.maintenance_menu.recommendations'));
        $this->assertSame('Purchase Order', __('ui.shell.maintenance_menu.purchase_orders'));
        $this->assertNull(collect(app(MenuBuilder::class)->build($auditor))->firstWhere('key', 'maintenance'));
    }

    // P6: jebakan `childGroup()` bawaan ASSET_CHILDREN (6.4b).
    public function test_an_unknown_child_group_key_fails_loudly_instead_of_borrowing_the_asset_children(): void
    {
        $tenant = Tenant::factory()->create();
        app(TenantContext::class)->set($tenant, remember: false);
        $user = $this->userWithRole($tenant, $this->roleWith('romo', ['dashboard.view', 'asset.view']));
        $childGroup = new ReflectionMethod(MenuBuilder::class, 'childGroup');

        $this->expectException(LogicException::class);

        $childGroup->invoke(app(MenuBuilder::class), $user, 'grup_baru_yang_lupa_didaftarkan');
    }

    public function test_receive_grant_is_a_movement_child_for_asset_manage_only(): void
    {
        $tenant = Tenant::factory()->create();
        app(TenantContext::class)->set($tenant, remember: false);

        $manager = $this->userWithRole($tenant, $this->roleWith('inventaris', ['dashboard.view', 'movement.view', 'asset.manage']));
        $movement = collect(app(MenuBuilder::class)->build($manager))->firstWhere('key', 'movement');

        $this->assertSame(['history', 'loans', 'ledger', 'incoming_grants'], array_column($movement['children'], 'key'));
        $this->assertSame('shell.movement_menu.incoming_grants', $movement['children'][3]['label_key']);
        $this->assertSame('Terima Hibah', __('ui.shell.movement_menu.incoming_grants'));
        $this->assertSame(route('grants.incoming.index', absolute: false), $movement['children'][3]['href']);
        $this->assertSame('/grants/incoming', $movement['children'][3]['href']);

        // Tanpa asset.manage anak ini tidak muncul.
        $viewer = $this->userWithRole($tenant, $this->roleWith('romo_2', ['dashboard.view', 'movement.view']));
        $viewerMovement = collect(app(MenuBuilder::class)->build($viewer))->firstWhere('key', 'movement');
        $this->assertNotContains('incoming_grants', array_column($viewerMovement['children'], 'key'));
    }

    public function test_the_movement_group_stays_hidden_without_movement_view(): void
    {
        $tenant = Tenant::factory()->create();
        app(TenantContext::class)->set($tenant, remember: false);
        $user = $this->userWithRole($tenant, $this->roleWith('bendahara', ['dashboard.view', 'asset.view', 'asset.loan.record']));

        $this->assertNotContains('movement', array_column(app(MenuBuilder::class)->build($user), 'key'));
    }
}
