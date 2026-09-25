<?php

namespace Tests\Feature\Auth;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Keputusan K-4 (24 September 2026, docs/ROADMAP.md §20A), checkpoint 3.8 --
 * akun dengan kata sandi sementara dialihkan ke Ubah Kata Sandi di rute
 * mana pun selain itu sendiri dan Keluar, sampai kata sandinya diganti.
 */
class EnsurePasswordChangedTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    public function test_a_user_who_must_change_password_is_redirected_away_from_other_pages(): void
    {
        $tenant = Tenant::factory()->create();
        $role = $this->roleWith('inventaris', ['asset.view']);
        $user = $this->userWithRole($tenant, $role);
        $user->update(['must_change_password' => true]);

        $this->actingAs($user)->get(route('tenant.selection'))
            ->assertRedirect(route('security.edit'));
    }

    public function test_the_security_settings_page_itself_stays_reachable(): void
    {
        $tenant = Tenant::factory()->create();
        $role = $this->roleWith('inventaris', ['asset.view']);
        $user = $this->userWithRole($tenant, $role);
        $user->update(['must_change_password' => true]);

        $this->actingAs($user)->get(route('security.edit'))->assertOk();
    }

    public function test_the_flag_is_cleared_once_the_password_is_successfully_changed(): void
    {
        $tenant = Tenant::factory()->create();
        $role = $this->roleWith('inventaris', ['asset.view']);
        $user = User::factory()->create(['password' => 'Sandi-Lama-1', 'must_change_password' => true]);
        $this->userWithRole($tenant, $role, $user);

        $this->actingAs($user)->put(route('user-password.update'), [
            'current_password' => 'Sandi-Lama-1',
            'password' => 'Sandi-Baru-Sekali-2',
            'password_confirmation' => 'Sandi-Baru-Sekali-2',
        ])->assertSessionHasNoErrors();

        $this->assertFalse($user->fresh()->must_change_password);

        $this->actingAs($user)->get(route('tenant.selection'))->assertOk();
    }
}
