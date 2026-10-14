<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\Tenancy\PendingRoomDestination;
use App\Support\Tenancy\TenantAccess;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-A02 — Pemilihan Tenant. Selalu tampil setelah login, termasuk bagi
 * pengguna dengan satu tenant; tidak ada auto-select (UI Blueprint v2.0
 * G-1/U-04, checkpoint 2.6). Hanya tenant dengan baris eksplisit
 * `user_tenant_roles` yang tampil (BR-167).
 */
class TenantSelectionController extends Controller
{
    public function __construct(
        protected TenantAccess $access,
        protected TenantContext $context,
        protected PendingRoomDestination $destination,
    ) {}

    public function index(Request $request): Response
    {
        $granted = $this->access->grantedTenantsWithRole($request->user());

        return Inertia::render('auth/tenant-select', [
            'tenants' => $granted->map(fn ($tenant) => [
                'id' => $tenant->id,
                'code' => $tenant->code,
                'name' => $tenant->name,
                'type' => $tenant->type,
                'role_name' => $tenant->userTenantRoles->first()?->role?->name,
            ])->values(),
        ]);
    }

    /**
     * `tenant_id` diperiksa ulang lewat TenantAccess::hasAccess() — masukan
     * klien tidak pernah dipercaya begitu saja, kartu yang tidak tampil di
     * layar tidak berarti kartu itu tidak bisa dikirim manual (BR-167).
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tenant_id' => ['required', 'string', 'uuid'],
        ]);

        abort_unless(
            $this->access->hasAccess($request->user(), $validated['tenant_id']),
            403,
        );

        // Pindah tenant lewat panel switcher (tenant sudah aktif) memakai rute yang sama: bukan alur masuk lewat QR.
        $isSwitching = $this->context->has();

        $this->context->set($validated['tenant_id']);

        // Kembali ke ruangan dari tautan QR yang dibuka sebelum memilih tenant (5.7, G-183); gagal validasi = dashboard.
        // Switcher tidak pernah memakai tujuan itu (hanya membuangnya).
        $destination = $this->destination->pull($request, $request->user());

        if ($isSwitching) {
            $destination = null;
        }

        return $destination === null ? redirect()->route('dashboard') : redirect()->to($destination);
    }
}
