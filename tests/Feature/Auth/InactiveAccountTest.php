<?php

namespace Tests\Feature\Auth;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Menonaktifkan akun mencabut seluruh akses sekaligus, dan akunnya tidak pernah
 * dihapus (PRD-10 FR-21 §Pencabutan). Dua lapis menegakkannya, dan keduanya
 * diuji di sini: penolakan saat masuk, dan pemutusan sesi yang sudah berjalan.
 *
 * Lapis otorisasi punya testnya sendiri di tests/Feature/Authorization —
 * AbilityResolver dan TenantAccess sudah mengosongkan hak untuk akun nonaktif
 * sejak checkpoint 2.3 dan 2.4. Yang diuji di sini adalah lapis autentikasi.
 */
class InactiveAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_inactive_users_can_not_authenticate(): void
    {
        $user = User::factory()->inactive()->create();

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors(['email' => __('auth.inactive')]);
    }

    public function test_inactive_users_are_told_the_account_is_disabled_not_that_credentials_are_wrong(): void
    {
        $user = User::factory()->inactive()->create();

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertSessionDoesntHaveErrors(['email' => __('auth.failed')]);
    }

    /**
     * Penolakan akun nonaktif memakai jatah rate limit yang sama dengan
     * percobaan lain — tidak ada jalur istimewa yang melewati pembatas.
     *
     * Sebabnya `config('fortify.limiters.login')` terisi, sehingga yang
     * membatasi adalah middleware `throttle:login` di route, dan middleware itu
     * menghitung setiap request sebelum pipeline Fortify sempat berjalan.
     */
    public function test_inactive_login_attempts_share_the_same_rate_limit(): void
    {
        $user = User::factory()->inactive()->create();

        RateLimiter::increment(md5('login'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertTooManyRequests();
    }

    /**
     * Akun dimatikan setelah penggunanya masuk. Request berikutnya harus
     * memutus sesinya, bukan menunggu SESSION_LIFETIME habis.
     */
    public function test_users_deactivated_mid_session_are_logged_out_on_the_next_request(): void
    {
        // Kode fixture sungguhan (checkpoint 2.10/2.11) -- lihat catatan sama
        // di DashboardTest.
        $tenant = Tenant::factory()->create(['code' => 'SY']);
        $role = Role::factory()->create();
        $user = User::factory()->create();

        UserTenantRole::factory()->create([
            'user_id' => $user->id,
            'tenant_id' => $tenant->id,
            'role_id' => $role->id,
            'granted_by' => $user->id,
        ]);

        $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $tenant->id]);
        $this->get(route('dashboard'))->assertOk();

        $user->forceFill(['is_active' => false])->save();

        $response = $this->get(route('dashboard'));

        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_users_deactivated_mid_session_are_told_why(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);
        $user->forceFill(['is_active' => false])->save();

        $this->get(route('dashboard'))->assertSessionHas('status', __('auth.inactive'));
    }

    /**
     * Sesi lama dibuang seluruhnya: id sesinya berganti, sehingga tidak ada
     * sisa sesi yang masih dapat dipakai ulang.
     */
    public function test_the_session_is_invalidated_when_an_account_is_deactivated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);
        $this->startSession();
        $before = session()->getId();

        $user->forceFill(['is_active' => false])->save();

        $this->get(route('dashboard'));

        $this->assertNotSame($before, session()->getId());
    }
}
