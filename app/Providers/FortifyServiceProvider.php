<?php

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureAuthentication();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
    }

    /**
     * Configure how a login attempt is resolved into a user.
     *
     * Menonaktifkan akun mencabut seluruh akses sekaligus, dan akunnya tidak
     * pernah dihapus supaya namanya tetap terbaca pada jejak transaksi lama
     * (PRD-10 FR-21 §Pencabutan). Penolakannya dipasang di lapis autentikasi —
     * bukan hanya di lapis otorisasi — supaya akun mati tidak pernah sempat
     * memegang sesi (ROADMAP §7 2.2 "inactive user handling").
     *
     * Pesannya sengaja eksplisit, bukan "email atau kata sandi salah".
     * Keputusan pemilik proyek 10 September 2026: sistem ini tidak punya
     * registrasi publik, jadi daftar emailnya bukan rahasia, dan kejelasan bagi
     * petugas sekretariat lebih berharga daripada perlindungan enumerasi yang
     * di sini hampir tidak bernilai.
     */
    private function configureAuthentication(): void
    {
        Fortify::authenticateUsing(function (Request $request): ?User {
            $user = User::query()
                ->where(Fortify::username(), (string) $request->input(Fortify::username()))
                ->first();

            // Kredensial salah dikembalikan sebagai null, bukan dilempar dari
            // sini, supaya Fortify sendiri yang melempar pesan bakunya sekaligus
            // menaikkan hitungan rate limiter.
            if (! $user instanceof User || ! Hash::check((string) $request->input('password'), $user->password)) {
                return null;
            }

            // Penolakan ini memakai jatah rate limit yang sama dengan percobaan
            // lain. Bukan pilihan: `config('fortify.limiters.login')` terisi,
            // sehingga pembatasnya adalah middleware `throttle:login` di route,
            // yang menghitung setiap request sebelum pipeline Fortify berjalan.
            // Melempar dari sini tidak melewatkan hitungan itu.
            if (! $user->is_active) {
                throw ValidationException::withMessages([
                    Fortify::username() => [__('auth.inactive')],
                ]);
            }

            return $user;
        });
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
        ]));

        // Tidak ada registerView maupun verifyEmailView — registrasi publik dan
        // verifikasi email dilarang FR-21 dan dimatikan di config/fortify.php (ADR-0008).

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * Configure rate limiting.
     *
     * Lima percobaan per menit, berkunci email + IP. Tidak ada NFR yang menuntut
     * angka lain, dan kuncinya per email membuat satu orang yang salah ketik
     * tidak ikut mengunci rekannya di komputer sekretariat yang sama.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });
    }
}
