<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered()
    {
        $response = $this->get(route('login'));

        $response->assertOk();
    }

    public function test_users_can_authenticate_using_the_login_screen()
    {
        $user = User::factory()->create();

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('tenant.selection', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password()
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('logout'));

        $response->assertRedirect(route('home'));

        $this->assertGuest();
    }

    /**
     * Id sesi wajib berganti saat masuk, supaya sesi tamu yang mungkin sudah
     * dipegang penyerang tidak ikut naik pangkat menjadi sesi terautentikasi
     * (ROADMAP §7 2.2 "session regeneration").
     */
    public function test_the_session_id_is_regenerated_on_login()
    {
        $user = User::factory()->create();

        $this->startSession();
        $before = session()->getId();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $this->assertNotSame($before, session()->getId());
    }

    /**
     * Dan berganti lagi saat keluar, sehingga sesi lama tidak dapat dipakai
     * ulang (ROADMAP §7 2.2 "safe session invalidation").
     */
    public function test_the_session_id_is_regenerated_on_logout()
    {
        $user = User::factory()->create();

        $this->actingAs($user);
        $this->startSession();
        $before = session()->getId();

        $this->post(route('logout'));

        $this->assertGuest();
        $this->assertNotSame($before, session()->getId());
    }

    /**
     * SCR-A01 tampil dalam bahasa Indonesia, dan teksnya datang dari
     * lang/id/ui.php lewat prop bersama `translations` (ADR-0010) — bukan
     * ditulis langsung di dalam komponen.
     */
    public function test_the_login_screen_is_rendered_in_indonesian()
    {
        $response = $this->get(route('login'));

        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('auth/login')
            ->where('translations.login.submit', 'Masuk')
            ->where('translations.login.email_label', 'Alamat email')
        );
    }

    public function test_users_are_rate_limited()
    {
        $user = User::factory()->create();

        RateLimiter::increment(md5('login'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $response->assertTooManyRequests();
    }
}
