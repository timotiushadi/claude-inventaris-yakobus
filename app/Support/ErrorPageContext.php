<?php

namespace App\Support;

use App\Support\Tenancy\TenantAccess;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;

/**
 * Konteks bersama untuk SCR-A06 (403) dan SCR-A07 (404) -- Pola Halaman
 * Pesan (ST-P8). Indikator tenant hanya tampil bila halaman muncul di dalam
 * sesi yang sudah bertenant (UI Blueprint §0.2); tombol jalan keluar menuju
 * Dashboard bila tenant sudah aktif, atau Pemilihan Tenant bila belum --
 * termasuk tamu, karena middleware `auth` di rute itu yang lalu
 * mengalihkannya ke login (perilaku identik untuk kedua layar).
 */
class ErrorPageContext
{
    public function __construct(
        protected TenantContext $tenantContext,
        protected TenantAccess $tenantAccess,
    ) {}

    /**
     * @return array{tenant: array{code: string, name: string, role_name: string|null}|null, back_to: string}
     */
    public function forRequest(Request $request): array
    {
        $user = $request->user();

        // Hanya rute yang benar-benar dilewati ResolveTenantContext (jadi ikut
        // grup middleware `web`) yang mengisi TenantContext. Rute yang sama
        // sekali tidak cocok (404 murni di luar rute manapun) tidak pernah
        // melewati middleware itu -- indikator tenant memang tidak tampil di
        // sana, sama seperti tamu.
        if (! $user || ! $this->tenantContext->has()) {
            return [
                'tenant' => null,
                'back_to' => route('tenant.selection', absolute: false),
            ];
        }

        $active = $this->tenantAccess->grantedTenantsWithRole($user)
            ->firstWhere('id', $this->tenantContext->id());

        if (! $active) {
            return [
                'tenant' => null,
                'back_to' => route('tenant.selection', absolute: false),
            ];
        }

        return [
            'tenant' => [
                'code' => $active->code,
                'name' => $active->name,
                'role_name' => $active->userTenantRoles->first()?->role?->name,
            ],
            'back_to' => route('dashboard', absolute: false),
        ];
    }
}
