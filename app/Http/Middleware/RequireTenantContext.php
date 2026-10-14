<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\PendingRoomDestination;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menutup route yang tidak punya arti tanpa tenant aktif.
 *
 * Dipasang sebagai alias `tenant` dan dipakai pada route data tenant, bukan pada
 * seluruh grup web: layar pemilihan tenant, profil, dan halaman galat justru
 * harus tetap terbuka tanpa tenant aktif.
 *
 * Layar pemilihan tenant (SCR-A02) lahir di checkpoint 2.6. Sampai route-nya
 * ada, middleware ini tidak menebak tujuan pengalihan — mendaftarkan route
 * placeholder dilarang (C10 `docs/CONTEXT_VALIDATION_CONFLICTS.md`), dan 409
 * lebih jujur daripada mengalihkan ke halaman yang belum ada.
 */
class RequireTenantContext
{
    /**
     * Nama route layar pemilihan tenant, didaftarkan checkpoint 2.6.
     */
    public const SELECTION_ROUTE = 'tenant.selection';

    public function __construct(protected TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->context->has()) {
            return $next($request);
        }

        if (Route::has(self::SELECTION_ROUTE)) {
            // Tautan QR Ruangan yang dibuka tanpa tenant aktif diingat supaya pengguna kembali setelah memilih tenant.
            app(PendingRoomDestination::class)->remember($request);

            return redirect()->route(self::SELECTION_ROUTE);
        }

        abort(409, 'Tenant aktif belum dipilih, dan layar pemilihan tenant belum tersedia (checkpoint 2.6).');
    }
}
