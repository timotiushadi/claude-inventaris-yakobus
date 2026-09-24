<?php

namespace Tests\Feature\Support;

use App\Models\Tenant;
use App\Support\Menu\MenuBuilder;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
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

    public function test_dashboard_is_the_only_node_when_no_other_route_is_registered_yet(): void
    {
        $tenant = Tenant::factory()->create();
        // dashboard.view dipegang role apa pun -- lihat matriks PRD-10.
        $user = $this->userWithRole($tenant, $this->roleWith('inventaris', ['dashboard.view', 'asset.view']));
        app(TenantContext::class)->set($tenant, remember: false);

        $menu = app(MenuBuilder::class)->build($user);

        // asset.view dipegang tapi rute assets.index belum ada (N-06) --
        // hanya dashboard yang punya rute sungguhan di test suite ini.
        $this->assertSame(['dashboard'], array_column($menu, 'key'));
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

    public function test_scan_has_no_capability_gate_and_appears_for_any_role_once_its_route_exists(): void
    {
        Route::name('scan.index')->get('/uji-menu-scan', fn () => 'ok');

        $tenant = Tenant::factory()->create();
        $user = $this->userWithRole($tenant, $this->roleWith('auditor', []));
        app(TenantContext::class)->set($tenant, remember: false);

        $menu = app(MenuBuilder::class)->build($user);

        $this->assertContains('scan', array_column($menu, 'key'));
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
        // Peminjam belum dibangun; kapabilitasnya dipegang, tapi grup
        // berkatalog tidak boleh muncul kosong. (master.reference.view tidak
        // lagi dipakai di sini: Kelompok Pajak sudah dibangun sejak 3.3a.)
        $tenant = Tenant::factory()->create();
        $user = $this->userWithRole($tenant, $this->roleWith('bendahara', ['dashboard.view', 'master.borrower.view']));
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
        // Satuan Hitung dan Kata Kunci (master.other.manage) sudah dibangun
        // sejak 3.2; Status Aset tertahan karena master.status.view tidak
        // dipegang.
        $this->assertSame(['units', 'consumable_keywords'], array_column($group['children'], 'key'));
        $this->assertSame('/master-data/units', $group['children'][0]['href']);
        $this->assertSame('master_data.entries.units', $group['children'][0]['label_key']);
    }

    public function test_master_data_stays_hidden_when_every_built_child_is_forbidden(): void
    {
        Route::name('master-data.units.index')->get('/master-data/units', fn () => 'ok');

        $tenant = Tenant::factory()->create();
        // Hanya memegang kapabilitas Peminjam (belum dibangun); Satuan Hitung
        // yang sudah dibangun butuh master.other.manage (Blueprint §7, L06
        // Admin saja). Kategori dan Kelompok Pajak sudah dibangun sejak 3.3a,
        // jadi kapabilitas lihatnya tidak dipakai di sini.
        $user = $this->userWithRole($tenant, $this->roleWith('bendahara', ['dashboard.view', 'master.borrower.view']));
        app(TenantContext::class)->set($tenant, remember: false);

        $menu = app(MenuBuilder::class)->build($user);

        $this->assertNotContains('master_data', array_column($menu, 'key'));
    }
}
