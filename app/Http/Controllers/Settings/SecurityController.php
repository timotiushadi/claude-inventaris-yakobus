<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Support\PasswordPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class SecurityController extends Controller
{
    /**
     * Show the user's security settings page.
     */
    public function edit(): Response
    {
        // Two-factor dan passkey dicopot mengikuti ADR-0008 — keduanya tidak
        // diminta requirement dan fiturnya dimatikan di config/fortify.php.
        // Halaman ini kini hanya menangani ganti kata sandi.
        return Inertia::render('settings/security', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            // Kunci teks + placeholder untuk indikator syarat SCR-A05 --
            // teksnya sendiri di lang/id/ui.php (ADR-0010), yang mana yang
            // berlaku sekarang datang dari PasswordPolicy (sumber yang sama
            // dipakai AppServiceProvider untuk aturan validasi sungguhan).
            'passwordRequirements' => PasswordPolicy::requirementLines(),
        ]);
    }

    /**
     * Update the user's password.
     *
     * `must_change_password` dihapus di sini begitu penggantian berhasil --
     * satu-satunya jalan penanda K-4 (checkpoint 3.8) bisa hilang, sesuai
     * bunyi keputusan "penanda wajib-ganti dihapus begitu kata sandi berhasil
     * diganti" (docs/ROADMAP.md §20A).
     */
    public function update(PasswordUpdateRequest $request): RedirectResponse
    {
        $request->user()->update([
            'password' => $request->password,
            'must_change_password' => false,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Password updated.')]);

        return back();
    }
}
