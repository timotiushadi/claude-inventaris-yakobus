<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\Tenancy\TenantAccess;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Memulihkan tenant aktif dari session dan memvalidasinya ulang setiap request.
 *
 * Validasi ulang tiap request adalah syarat ADR-0003: role dan hak dihitung
 * ulang dari `user_tenant_roles`, tidak disimpan di session, supaya pencabutan
 * berlaku seketika tanpa menunggu login ulang atau session kedaluwarsa. Karena
 * itu tenant di session diperiksa lagi di sini, bukan dipercaya.
 *
 * Tidak ada auto-select, termasuk bagi pengguna dengan satu tenant — SCR-A02
 * selalu tampil setelah login (UI Blueprint v2.0 G-1/U-04, checkpoint 2.6).
 * Ini membatalkan teks lama ROADMAP §7 2.3 yang menyebut auto-select.
 *
 * Middleware ini tidak pernah mengalihkan halaman. Tugasnya hanya menetapkan
 * atau mengosongkan konteks; yang memaksa adanya tenant aktif adalah
 * RequireTenantContext pada route yang memang membutuhkannya. Pemisahan ini
 * membuat layar yang sah berjalan tanpa tenant — pemilihan tenant, profil,
 * halaman galat — tidak terjebak pengalihan berulang.
 */
class ResolveTenantContext
{
    public function __construct(
        protected TenantContext $context,
        protected TenantAccess $access,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            $this->context->forget();

            return $next($request);
        }

        $granted = $this->access->grantedTenants($user);
        $remembered = $request->hasSession()
            ? $request->session()->get(TenantContext::SESSION_KEY)
            : null;

        $active = is_string($remembered)
            ? $granted->firstWhere('id', $remembered)
            : null;

        // Tenant di session sudah tidak boleh diakses — role dicabut, tenant
        // dinonaktifkan, atau akun dimatikan. Dilupakan supaya tidak ada sisa
        // pilihan lama yang terbawa; pengguna memilih ulang di SCR-A02.
        if (! $active instanceof Tenant) {
            $this->context->forget();

            return $next($request);
        }

        $this->context->set($active);

        return $next($request);
    }
}
