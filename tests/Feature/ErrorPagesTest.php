<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 2.8 — SCR-A06 (403) & SCR-A07 (404), Pola Halaman Pesan (ST-P8).
 * Indikator tenant (+ role untuk SCR-A06) hanya tampil bila halaman muncul
 * di dalam sesi yang sudah bertenant (UI Blueprint §0.2).
 */
class ErrorPagesTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    public function test_forbidden_renders_the_custom_403_page_without_a_tenant_indicator_when_no_tenant_is_active(): void
    {
        $granted = Tenant::factory()->create();
        $foreign = Tenant::factory()->create();
        $user = $this->userWithRole($granted, $this->roleWith('admin', []));

        $response = $this->actingAs($user)->post(route('tenant.selection.store'), [
            'tenant_id' => $foreign->id,
        ]);

        $response->assertForbidden();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('errors/403')
            ->where('tenant', null)
            ->where('back_to', route('tenant.selection', absolute: false))
        );
    }

    public function test_forbidden_renders_the_active_tenant_and_role_when_a_tenant_is_already_active(): void
    {
        $active = Tenant::factory()->create(['code' => 'SY']);
        $foreign = Tenant::factory()->create();
        $role = $this->roleWith('inventaris', []);
        $role->forceFill(['name' => 'Inventaris'])->save();
        $user = $this->userWithRole($active, $role);

        $response = $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $active->id])
            ->post(route('tenant.selection.store'), [
                'tenant_id' => $foreign->id,
            ]);

        $response->assertForbidden();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('errors/403')
            ->where('tenant.code', 'SY')
            ->where('tenant.role_name', 'Inventaris')
            ->where('back_to', route('dashboard', absolute: false))
        );
    }

    public function test_not_found_renders_the_custom_404_page_for_a_guest(): void
    {
        $response = $this->get('/rute-yang-tidak-ada');

        $response->assertNotFound();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('errors/404')
            ->where('tenant', null)
        );
    }

    public function test_not_found_shows_the_tenant_indicator_when_a_tenant_is_already_active(): void
    {
        // Rute yang benar-benar tidak terdaftar tidak pernah melewati
        // ResolveTenantContext, jadi diuji lewat rute sungguhan yang ikut
        // middleware `tenant` -- mensimulasikan 404 atas resource yang tidak
        // ada di dalam sesi yang sudah bertenant (mis. GET /aset/{id-palsu}).
        Route::middleware(['web', 'auth', 'tenant'])->get('/uji-404-bertenant', function () {
            throw new NotFoundHttpException;
        });

        $active = Tenant::factory()->create(['code' => 'SY']);
        $user = $this->userWithRole($active, $this->roleWith('admin', []));

        $response = $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $active->id])
            ->get('/uji-404-bertenant');

        $response->assertNotFound();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('errors/404')
            ->where('tenant.code', 'SY')
            ->where('back_to', route('dashboard', absolute: false))
        );
    }
}
