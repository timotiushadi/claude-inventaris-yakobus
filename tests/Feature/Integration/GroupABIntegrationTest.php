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
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 2.13 -- Integrasi Group A+B (ROADMAP §7 2.11).
 *
 * Beda dari test isolasi tiap checkpoint (2.4 RBAC, 2.6/2.7 tenant
 * selection/switch, 2.9 MenuBuilder, 2.10-2.12 Dashboard/Tugas Saya): test
 * itu semua memvalidasi SATU komponen dengan role sintetis
 * ({@see BuildsTenantRoles}) dan pintasan `actingAs()` +
 * `withSession()`. Test ini menempuh satu ALUR HTTP sungguhan -- login ->
 * SCR-A02 -> dashboard -> Tugas Saya -> tenant switch -> 403 langsung --
 * memakai matriks kewenangan yang benar-benar di-seed
 * ({@see RolePermissionSeeder}), supaya kesalahan yang cuma muncul saat
 * komponen-komponen itu tersambung (bukan saat masing-masing diuji
 * sendirian) ketahuan di sini.
 */
class GroupABIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_inventaris_end_to_end_login_through_tenant_switch_dashboard_and_tasks(): void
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

        // 1. Login sungguhan (bukan actingAs) -- checkpoint 2.2/2.5.
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('tenant.selection', absolute: false));
        $this->assertAuthenticated();

        // 2. SCR-A02 -- dua tenant granted tampil, tanpa auto-select
        // (checkpoint 2.6).
        $this->get(route('tenant.selection'))->assertInertia(fn (Assert $page) => $page
            ->component('auth/tenant-select')
            ->has('tenants', 2)
        );

        // 3. Pilih SY.
        $this->post(route('tenant.selection.store'), ['tenant_id' => $sy->id])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertSame($sy->id, session(TenantContext::SESSION_KEY));

        // 4. Dashboard: role dari matriks SEEDED sungguhan, `shell.menu`
        // berisi Dashboard+Tugas Saya (task.view dipegang inventaris di
        // RolePermissionSeeder). Aset tampil sejak 4.2a lewat anak menu Draft
        // Aset dan Catat Aset Baru; Daftar Aset sendiri menyusul di 4.4.
        $dashboardSy = $this->get(route('dashboard'));
        $dashboardSy->assertInertia(fn (Assert $page) => $page
            ->where('dashboard.role', 'inventaris')
            ->where('dashboard.level1.kind', 'queue')
        );
        $menuKeysSy = array_column($dashboardSy->viewData('page')['props']['shell']['menu'], 'key');
        // Master Data ikut sejak 3.2: Inventaris memegang master.status.view
        // dan layar Status Aset sudah terdaftar (N-06). Scan ikut sejak 4.6:
        // Inventaris memegang asset.scan-qr dan rute scan.index terdaftar. Pemindahan
        // ikut sejak 5.1b: Inventaris memegang movement.view dan rute movements.index terdaftar.
        // Pemeliharaan ikut sejak 6.4b: Inventaris memegang maintenance.view dan rute
        // maintenance.recommendations.index terdaftar.
        $this->assertSame(['dashboard', 'task', 'asset', 'scan', 'location', 'movement', 'maintenance', 'master_data'], $menuKeysSy);

        $level1ItemsSy = array_column(
            $dashboardSy->viewData('page')['props']['dashboard']['level1']['items'],
            'id',
        );
        $this->assertNotEmpty($level1ItemsSy);

        // 5. Tugas Saya SY (checkpoint 2.12), lewat rute sungguhan, digerbangi
        // `can:task.view` yang barusan lolos di langkah 4.
        $tasksSy = $this->get(route('tasks.index'));
        $tasksSy->assertInertia(fn (Assert $page) => $page->where('task.role', 'inventaris'));
        $taskItemsSy = array_column($tasksSy->viewData('page')['props']['task']['items'], 'id');
        $this->assertNotEmpty($taskItemsSy);

        // 6. Pindah ke JP -- BR-167/isolasi tenant: konteks sesi benar-benar
        // berganti dan data yang tersaji ikut berganti, tidak menyisakan
        // baris SY (checkpoint 2.7).
        $this->post(route('tenant.selection.store'), ['tenant_id' => $jp->id])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertSame($jp->id, session(TenantContext::SESSION_KEY));

        $dashboardJp = $this->get(route('dashboard'));
        $level1ItemsJp = array_column(
            $dashboardJp->viewData('page')['props']['dashboard']['level1']['items'],
            'id',
        );
        $this->assertNotEmpty($level1ItemsJp);
        $this->assertNotSame($level1ItemsSy, $level1ItemsJp, 'Isolasi tenant bocor: dashboard JP identik dengan SY.');

        $tasksJp = $this->get(route('tasks.index'));
        $taskItemsJp = array_column($tasksJp->viewData('page')['props']['task']['items'], 'id');
        $this->assertNotEmpty($taskItemsJp);
        $this->assertNotSame($taskItemsSy, $taskItemsJp, 'Isolasi tenant bocor: Tugas Saya JP identik dengan SY.');
    }

    /**
     * Bendahara tidak memegang `task.view` di matriks seeded (RolePermissionSeeder)
     * -- membuktikan simpul Tugas Saya benar-benar hilang dari `shell.menu`
     * DAN url `/tasks` langsung ditolak 403 (AC-09/N-01), bukan salah satu saja.
     */
    public function test_bendahara_end_to_end_never_reaches_tugas_saya(): void
    {
        $this->seed(DatabaseSeeder::class);

        $sy = Tenant::query()->where('code', 'SY')->firstOrFail();
        $role = Role::query()->where('code', 'bendahara')->firstOrFail();
        $user = User::factory()->create();

        UserTenantRole::factory()->create([
            'user_id' => $user->id,
            'tenant_id' => $sy->id,
            'role_id' => $role->id,
            'granted_by' => $user->id,
        ]);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('tenant.selection', absolute: false));

        $this->post(route('tenant.selection.store'), ['tenant_id' => $sy->id])
            ->assertRedirect(route('dashboard', absolute: false));

        $dashboard = $this->get(route('dashboard'));
        $dashboard->assertInertia(fn (Assert $page) => $page->where('dashboard.level1.kind', 'value'));

        $menuKeys = array_column($dashboard->viewData('page')['props']['shell']['menu'], 'key');
        $this->assertNotContains('task', $menuKeys);

        $this->get(route('tasks.index'))->assertForbidden();
    }

    /**
     * Checkpoint 2.6/2.7 -- pindah ke tenant tanpa baris `user_tenant_roles`
     * ditolak dan konteks aktif tidak ikut berubah, ditempuh lewat login
     * sungguhan + matriks seeded (bukan role sintetis).
     */
    public function test_switching_to_a_tenant_without_a_granted_role_is_rejected_end_to_end(): void
    {
        $this->seed(DatabaseSeeder::class);

        $sy = Tenant::query()->where('code', 'SY')->firstOrFail();
        $foreign = Tenant::factory()->create();
        $role = Role::query()->where('code', 'admin')->firstOrFail();
        $user = User::factory()->create();

        UserTenantRole::factory()->create([
            'user_id' => $user->id,
            'tenant_id' => $sy->id,
            'role_id' => $role->id,
            'granted_by' => $user->id,
        ]);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->post(route('tenant.selection.store'), ['tenant_id' => $sy->id]);

        $this->post(route('tenant.selection.store'), ['tenant_id' => $foreign->id])->assertForbidden();
        $this->assertSame($sy->id, session(TenantContext::SESSION_KEY));
    }
}
