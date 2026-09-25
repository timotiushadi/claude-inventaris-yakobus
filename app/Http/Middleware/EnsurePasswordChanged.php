<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Memaksa akun yang masih memegang kata sandi sementara ganti kata sandi
 * dulu sebelum membuka layar lain (keputusan K-4, 24 September 2026 --
 * docs/ROADMAP.md §20A, PRD-10 baris 8).
 *
 * Akun buatan Admin (SCR-M02) diberi `must_change_password = true`. Sebelum
 * penanda itu dihapus, SETIAP rute selain Ubah Kata Sandi dan Keluar
 * dialihkan ke Ubah Kata Sandi -- termasuk pemilihan tenant (SCR-A02),
 * sesuai bunyi keputusan apa adanya. Penanda dihapus di
 * SecurityController::update() begitu kata sandi berhasil diganti.
 *
 * Dipasang sesudah EnsureAccountIsActive (akun mati diputus dulu) dan
 * sebelum ResolveTenantContext -- pengguna yang belum ganti kata sandi tidak
 * perlu tenant aktif dihitung sama sekali.
 */
class EnsurePasswordChanged
{
    /**
     * Nama rute yang tetap boleh dibuka walau kata sandi belum diganti.
     *
     * @var list<string>
     */
    private const ALLOWED_ROUTES = ['security.edit', 'user-password.update', 'logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->must_change_password) {
            return $next($request);
        }

        if (in_array($request->route()?->getName(), self::ALLOWED_ROUTES, true)) {
            return $next($request);
        }

        Inertia::flash('toast', ['type' => 'info', 'message' => __('auth.must_change_password')]);

        return redirect()->route('security.edit');
    }
}
