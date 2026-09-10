<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Memutus sesi yang akunnya dinonaktifkan setelah pengguna masuk.
 *
 * Menolak akun mati di layar login saja tidak cukup: sesi yang sudah berjalan
 * bertahan sampai SESSION_LIFETIME habis, sehingga penonaktifan baru berlaku
 * berjam-jam kemudian. PRD-10 FR-21 §Pencabutan menuntut "seluruh akses hilang
 * sekaligus", dan ADR-0003 menuntut pencabutan berlaku seketika tanpa menunggu
 * login ulang — keduanya menuntut pemeriksaan per request, di sini.
 *
 * Dipasang sebelum ResolveTenantContext supaya konteks tenant tidak pernah
 * dihitung untuk akun yang sudah mati. TenantAccess dan AbilityResolver memang
 * sudah mengembalikan kosong untuk akun nonaktif, tetapi keduanya melindungi
 * data, bukan memutus sesi; tanpa middleware ini pengguna terjebak di shell
 * yang seluruh tombolnya menolak.
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $user->is_active) {
            return $next($request);
        }

        Auth::guard('web')->logout();

        // Sesi lama dibuang seluruhnya, bukan sekadar dilupakan penggunanya:
        // id sesi berganti dan token CSRF dibangkitkan ulang, sehingga tidak ada
        // sisa sesi yang masih dapat dipakai ulang (ROADMAP §7 2.2
        // "safe session invalidation").
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->route('login')->with('status', __('auth.inactive'));
    }
}
