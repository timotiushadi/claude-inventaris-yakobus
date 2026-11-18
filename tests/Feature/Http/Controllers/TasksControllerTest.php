<?php

namespace Tests\Feature\Http\Controllers;

use App\Http\Controllers\TasksController;
use App\Models\AssetDraft;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Task\FixtureTaskProvider;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 2.12 -- SCR-B02 Tugas Saya. Angka yang diperiksa berasal dari
 * fixture SY/AG ({@see FixtureTaskProvider}) --
 * lihat `database/fixtures/tasks/`. Logika penggabungan/pengurutan sendiri
 * sudah diuji terisolasi di `TaskComposerTest`; test ini memeriksa kontroler
 * benar-benar menyambungkannya jadi props Inertia yang tepat, dan bahwa
 * rute `tasks.index` benar-benar tertutup bagi role yang tidak berwenang
 * (AC-09), bukan cuma disembunyikan dari menu.
 */
class TasksControllerTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    public function test_inventaris_sees_stale_real_drafts_merged_with_sy_fixture_data(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'SY']);
        $other = Tenant::factory()->create(['code' => 'JP']);
        $user = $this->userWithRole($tenant, $this->roleWith('inventaris', ['task.view']));

        // Sejak 4.2a butir draft membaca draft sungguhan (BR-123): hanya yang
        // dibuat lebih dari sebulan lalu, hanya tenant aktif.
        $older = AssetDraft::factory()->create(['tenant_id' => $tenant->id, 'created_at' => now()->subMonths(3)]);
        $old = AssetDraft::factory()->create(['tenant_id' => $tenant->id, 'created_at' => now()->subMonths(2)]);
        AssetDraft::factory()->create(['tenant_id' => $tenant->id, 'created_at' => now()->subDays(10)]);
        AssetDraft::factory()->create(['tenant_id' => $other->id, 'created_at' => now()->subMonths(3)]);

        $response = $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $tenant->id])
            ->get(route('tasks.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('task.role', 'inventaris')
            ->where('task.usingFixtureData', true)
            // 2 draft menggantung + 2 temuan audit + 1 tindak lanjut, SY.
            ->where('task.total', 5)
        );

        // Draft (due_at null) urut paling lama dulu; temuan audit tetap
        // mengikuti due_at fixture: aud-sy-2 sebelum aud-sy-1.
        $items = $response->viewData('page')['props']['task']['items'];
        $this->assertSame(
            [$older->id, $old->id, 'aud-sy-2', 'aud-sy-1', 'tl-sy-1'],
            array_column($items, 'id'),
        );
        $this->assertSame(
            ['asset_draft', 'asset_draft', 'audit_finding', 'audit_finding', 'follow_up'],
            array_column($items, 'category'),
        );
        $this->assertSame(route('assets.drafts.index', absolute: false), $items[0]['href']);
    }

    public function test_sarpras_only_sees_po_signatures_from_sy_fixture(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'SY']);
        $user = $this->userWithRole($tenant, $this->roleWith('sarpras', ['task.view']));

        $response = $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $tenant->id])
            ->get(route('tasks.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('task.role', 'sarpras')
            ->where('task.total', 1)
        );

        $items = $response->viewData('page')['props']['task']['items'];
        $this->assertSame(['po-sy-1'], array_column($items, 'id'));
        $this->assertSame(['po_signature'], array_column($items, 'category'));
    }

    public function test_auditor_only_sees_the_suspended_audit_session_from_sy_fixture(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'SY']);
        $user = $this->userWithRole($tenant, $this->roleWith('auditor', ['task.view']));

        $response = $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $tenant->id])
            ->get(route('tasks.index'));

        $items = $response->viewData('page')['props']['task']['items'];
        $this->assertSame(['ses-sy-1'], array_column($items, 'id'));
        $this->assertSame(['audit_session'], array_column($items, 'category'));
    }

    public function test_empty_categories_from_ag_fixture_yield_the_empty_positive_state(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'AG']);
        $user = $this->userWithRole($tenant, $this->roleWith('inventaris', ['task.view']));

        $response = $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $tenant->id])
            ->get(route('tasks.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('task.items', [])
            ->where('task.total', 0)
        );
    }

    public function test_roles_without_task_view_are_forbidden_direct_url_access(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'SY']);

        foreach (['bendahara', 'sekretariat', 'romo'] as $roleCode) {
            // Tanpa `task.view` sama sekali -- persis matriks kewenangan PRD-10.
            $user = $this->userWithRole($tenant, $this->roleWith($roleCode, []));

            $this->actingAs($user)
                ->withSession([TenantContext::SESSION_KEY => $tenant->id])
                ->get(route('tasks.index'))
                ->assertForbidden();
        }
    }

    /**
     * 6.5b (P25): rute `purchase-orders.index` sudah ada, jadi tautan butir "TTD PO" langsung ke Daftar PO. Versi 6.5a menguji
     * peralihan "tanpa rute -> null -> rute uji -> tautan"; peralihan itu tidak dapat diulang karena rute sungguhan terdaftar.
     */
    public function test_item_detail_link_points_to_the_purchase_order_list_now_that_its_route_exists(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'SY']);
        $user = $this->userWithRole($tenant, $this->roleWith('sarpras', ['task.view']));

        $response = $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $tenant->id])
            ->get(route('tasks.index'));
        $items = $response->viewData('page')['props']['task']['items'];

        $this->assertSame('/purchase-orders', $items[0]['href']);
        $this->assertSame(route('purchase-orders.index', absolute: false), $items[0]['href']);
    }

    /**
     * 6.5b (N4): mekanisme graceful-degrade `Route::has()` tetap terjaga dengan nama rute yang belum terdaftar: kategori
     * tanpa rute bertautan `null`; begitu rutenya terdaftar (di sini rute uji fiktif), tautannya muncul.
     */
    public function test_a_category_without_a_registered_route_degrades_to_a_null_link_until_the_route_exists(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'SY']);
        $user = $this->userWithRole($tenant, $this->roleWith('admin', ['task.view']));
        $routes = (new \ReflectionClassConstant(TasksController::class, 'CATEGORY_ROUTES'))->getValue();
        $load = fn (): array => $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $tenant->id])
            ->get(route('tasks.index'))
            ->viewData('page')['props']['task']['items'];

        $unregistered = array_keys(array_filter($routes, fn (string $name): bool => ! Route::has($name)));
        $this->assertNotEmpty($unregistered, 'Perlu sedikitnya satu kategori yang rutenya belum ada.');

        $items = $load();
        $target = collect($items)->first(fn (array $item): bool => in_array($item['category'], $unregistered, true));
        $this->assertNotNull($target, 'Peran uji harus punya butir dari kategori tanpa rute.');
        $this->assertNull($target['href']);

        Route::get('/uji-rute-fiktif', fn () => 'ok')->name($routes[$target['category']]);
        Route::getRoutes()->refreshNameLookups();

        $after = collect($load())->first(fn (array $item): bool => $item['category'] === $target['category']);
        $this->assertSame('/uji-rute-fiktif', $after['href']);
    }

    /**
     * @return array<string, mixed>
     */
    private function followUpItem(User $user, Tenant $tenant): array
    {
        $items = $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $tenant->id])
            ->get(route('tasks.index'))
            ->viewData('page')['props']['task']['items'];

        return collect($items)->firstWhere('category', 'follow_up') ?? $this->fail('Butir follow_up tidak ada.');
    }

    /**
     * FB11 (6.10b, Q-E3 = A): tautan butir Tindak Lanjut hanya bagi yang lolos Policy `viewAny` daftar (`followup.manage` DAN
     * `maintenance.view`). Pemegang penuh bertaut ke daftar sungguhan.
     */
    public function test_fb11_the_follow_up_item_links_to_the_list_for_a_holder_of_both_capabilities(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'SY']);
        $user = $this->userWithRole($tenant, $this->roleWith('inventaris', ['task.view', 'maintenance.followup.manage', 'maintenance.view']));

        $item = $this->followUpItem($user, $tenant);

        $this->assertSame('/maintenance/follow-ups', $item['href']);
        $this->assertSame(route('follow-ups.index', absolute: false), $item['href']);
    }

    /**
     * FB11: Admin tetap MELIHAT butir (isi fixture) tetapi tanpa tautan (Policy menolaknya), sementara butir draft tetap bertaut;
     * pemegang `followup.manage` tanpa `maintenance.view` juga tanpa tautan (Policy memeriksa DUA kapabilitas, bukan satu).
     */
    public function test_fb11_the_follow_up_item_has_no_link_without_the_policy_while_the_item_itself_stays_visible(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'SY']);
        AssetDraft::factory()->create(['tenant_id' => $tenant->id, 'created_at' => now()->subMonths(3)]);
        $admin = $this->userWithRole($tenant, $this->roleWith('admin', ['task.view']));
        $custom = $this->userWithRole($tenant, $this->roleWith('inventaris', ['task.view', 'maintenance.followup.manage']));

        $adminItem = $this->followUpItem($admin, $tenant);
        $this->assertSame('tl-sy-1', $adminItem['id']);
        $this->assertNull($adminItem['href']);
        $draft = collect($this->actingAs($admin)->withSession([TenantContext::SESSION_KEY => $tenant->id])->get(route('tasks.index'))->viewData('page')['props']['task']['items'])->firstWhere('category', 'asset_draft');
        $this->assertSame(route('assets.drafts.index', absolute: false), $draft['href']);

        $this->assertNull($this->followUpItem($custom, $tenant)['href']);
    }
}
