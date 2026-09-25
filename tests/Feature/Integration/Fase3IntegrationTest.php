<?php

namespace Tests\Feature\Integration;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Checkpoint 3.9 -- Integrasi Fase 3 (ROADMAP §20A: "pola checkpoint 2.13:
 * alur HTTP sungguhan + matriks seeded, isolasi tenant master bertenant,
 * 403 langsung").
 *
 * Sama seperti {@see GroupABIntegrationTest}
 * (checkpoint 2.13), test ini menempuh alur HTTP sungguhan (login ->
 * SCR-A02 -> layar), bukan `actingAs()` + role sintetis, memakai matriks
 * kewenangan yang benar-benar di-seed (`RolePermissionSeeder`). Cakupannya
 * layar-layar yang lahir di Fase 3 (3.1-3.8): Master Data, Lokasi Utama, dan
 * Pengguna & Akses -- bukan mengulang test isolasi tiap checkpoint yang
 * sudah ada (mis. `UserManagementTest`), tapi membuktikan sambungannya lewat
 * satu alur nyata.
 */
class Fase3IntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_end_to_end_master_data_dan_pengguna_akses_lintas_tenant(): void
    {
        $this->seed(DatabaseSeeder::class);

        $sy = Tenant::query()->where('code', 'SY')->firstOrFail();
        $jp = Tenant::query()->where('code', 'JP')->firstOrFail();
        $ag = Tenant::query()->where('code', 'AG')->firstOrFail();
        $adminRole = Role::query()->where('code', 'admin')->firstOrFail();
        $admin = User::factory()->create();

        // Admin cuma dipegang di SY dan JP -- bukan AG (jangkauan PRD-10).
        UserTenantRole::factory()->create([
            'user_id' => $admin->id,
            'tenant_id' => $sy->id,
            'role_id' => $adminRole->id,
            'granted_by' => $admin->id,
        ]);
        UserTenantRole::factory()->create([
            'user_id' => $admin->id,
            'tenant_id' => $jp->id,
            'role_id' => $adminRole->id,
            'granted_by' => $admin->id,
        ]);

        // 1. Login sungguhan -- SCR-A02 menampilkan dua tenant granted.
        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect(route('tenant.selection', absolute: false));
        $this->get(route('tenant.selection'))->assertInertia(fn (Assert $page) => $page
            ->component('auth/tenant-select')
            ->has('tenants', 2)
        );

        // 2. Pilih SY -- shell.menu (MenuBuilder) berisi master_data dan
        // user_access karena admin memegang master.other.manage +
        // user-role.manage (matriks SEEDED sungguhan).
        $this->post(route('tenant.selection.store'), ['tenant_id' => $sy->id])
            ->assertRedirect(route('dashboard', absolute: false));

        $dashboardSy = $this->get(route('dashboard'));
        $menuKeysSy = array_column($dashboardSy->viewData('page')['props']['shell']['menu'], 'key');
        $this->assertContains('master_data', $menuKeysSy);
        $this->assertContains('user_access', $menuKeysSy);

        // 3. Master Data -- pintu masuk + SCR-L15 Lokasi Utama (Admin saja).
        $this->get(route('master-data.index'))->assertOk();

        $mainLocationsSy = $this->get(route('master-data.main-locations.index'));
        $mainLocationsSy->assertOk();
        $codesSy = array_column($mainLocationsSy->viewData('page')['props']['mainLocations'], 'code');
        $this->assertNotEmpty($codesSy);

        // 4. Pengguna & Akses -- SCR-M01, jangkauan Admin (PRD-10): baris
        // sendiri (admin) menampilkan role di SY *dan* JP, biarpun tenant
        // aktif cuma SY.
        $usersSy = $this->get(route('users.index'));
        $usersSy->assertOk();
        $adminRowSy = collect($usersSy->viewData('page')['props']['users'])
            ->firstWhere('id', $admin->id);
        $this->assertNotNull($adminRowSy);
        $this->assertStringContainsString('SY', $adminRowSy['role_summary']);
        $this->assertStringContainsString('JP', $adminRowSy['role_summary']);

        // 5. Pindah ke JP -- BR-167/isolasi tenant: Lokasi Utama JP beda
        // dari SY (LocationSeeder: SY 5 kode + 99, JP cuma kode 70 + 99).
        $this->post(route('tenant.selection.store'), ['tenant_id' => $jp->id])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertSame($jp->id, session(TenantContext::SESSION_KEY));

        $mainLocationsJp = $this->get(route('master-data.main-locations.index'));
        $codesJp = array_column($mainLocationsJp->viewData('page')['props']['mainLocations'], 'code');
        $this->assertNotEmpty($codesJp);
        $this->assertNotSame($codesSy, $codesJp, 'Isolasi tenant bocor: Lokasi Utama JP identik dengan SY.');

        // Jangkauan Pengguna & Akses TIDAK berubah cuma karena tenant aktif
        // pindah -- didasarkan pada role admin sendiri di seluruh tenant
        // (PRD-10 § Jangkauan Admin), bukan tenant aktif sesi.
        $usersJp = $this->get(route('users.index'));
        $adminRowJp = collect($usersJp->viewData('page')['props']['users'])
            ->firstWhere('id', $admin->id);
        $this->assertStringContainsString('SY', $adminRowJp['role_summary']);
        $this->assertStringContainsString('JP', $adminRowJp['role_summary']);

        // 6. Pindah ke AG ditolak -- admin tidak pegang role apa pun di sana.
        $this->post(route('tenant.selection.store'), ['tenant_id' => $ag->id])->assertForbidden();
        $this->assertSame($jp->id, session(TenantContext::SESSION_KEY));
    }

    /**
     * Inventaris tidak memegang `user-role.manage` maupun
     * `master.other.manage` di matriks seeded -- membuktikan simpul
     * `user_access` hilang dari `shell.menu` DAN url `/users` serta
     * `/master-data/main-locations` ditolak 403 langsung, sementara layar
     * lihat-saja Lokasi Utama (`location.view`) tetap terbuka.
     */
    public function test_inventaris_ditolak_langsung_dari_pengguna_akses_dan_kelola_lokasi_utama(): void
    {
        $this->seed(DatabaseSeeder::class);

        $sy = Tenant::query()->where('code', 'SY')->firstOrFail();
        $role = Role::query()->where('code', 'inventaris')->firstOrFail();
        $user = User::factory()->create();

        UserTenantRole::factory()->create([
            'user_id' => $user->id,
            'tenant_id' => $sy->id,
            'role_id' => $role->id,
            'granted_by' => $user->id,
        ]);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->post(route('tenant.selection.store'), ['tenant_id' => $sy->id])
            ->assertRedirect(route('dashboard', absolute: false));

        $menuKeys = array_column(
            $this->get(route('dashboard'))->viewData('page')['props']['shell']['menu'],
            'key',
        );
        $this->assertContains('master_data', $menuKeys);
        $this->assertNotContains('user_access', $menuKeys);

        $this->get(route('users.index'))->assertForbidden();
        $this->get(route('master-data.main-locations.index'))->assertForbidden();

        // Layar lihat-saja (SCR-E01, can:location.view) tetap terbuka.
        $this->get(route('locations.index'))->assertOk();
    }

    /**
     * Isolasi tenant Lokasi Utama lewat layar lihat-saja (SCR-E01, dilihat
     * seluruh role) -- bukan cuma layar kelola Admin di test pertama.
     */
    public function test_lokasi_utama_terisolasi_antar_tenant_lewat_layar_lihat_saja(): void
    {
        $this->seed(DatabaseSeeder::class);

        $sy = Tenant::query()->where('code', 'SY')->firstOrFail();
        $jp = Tenant::query()->where('code', 'JP')->firstOrFail();
        $role = Role::query()->where('code', 'inventaris')->firstOrFail();
        $user = User::factory()->create();

        UserTenantRole::factory()->create([
            'user_id' => $user->id,
            'tenant_id' => $sy->id,
            'role_id' => $role->id,
            'granted_by' => $user->id,
        ]);
        UserTenantRole::factory()->create([
            'user_id' => $user->id,
            'tenant_id' => $jp->id,
            'role_id' => $role->id,
            'granted_by' => $user->id,
        ]);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $this->post(route('tenant.selection.store'), ['tenant_id' => $sy->id]);
        $codesSy = array_column(
            $this->get(route('locations.index'))->viewData('page')['props']['mainLocations'],
            'code',
        );

        $this->post(route('tenant.selection.store'), ['tenant_id' => $jp->id]);
        $codesJp = array_column(
            $this->get(route('locations.index'))->viewData('page')['props']['mainLocations'],
            'code',
        );

        $this->assertNotEmpty($codesSy);
        $this->assertNotEmpty($codesJp);
        $this->assertNotSame($codesSy, $codesJp, 'Isolasi tenant bocor: Lokasi Utama JP identik dengan SY di layar lihat-saja.');
        $this->assertCount(6, $codesSy, 'SY: 5 kode Lokasi Utama + 99 placeholder (LocationSeeder).');
        $this->assertCount(2, $codesJp, 'JP: 1 kode Lokasi Utama + 99 placeholder (LocationSeeder).');
    }
}
