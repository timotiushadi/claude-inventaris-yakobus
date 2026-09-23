<?php

namespace Tests\Feature\Settings;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserIdentityEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 2.8 — SCR-A04. Nama/email dapat diubah sendiri tanpa konfirmasi
 * kata sandi (PRD-10 § Identitas Akun Sendiri); setiap field yang berubah
 * dicatat satu baris di user_identity_events.
 */
class ProfileUpdateTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    public function test_profile_page_is_displayed()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get(route('profile.edit'));

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_changing_name_and_email_records_one_identity_event_per_field()
    {
        $user = User::factory()->create(['name' => 'Nama Lama', 'email' => 'lama@paroki-sy.org']);

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => 'Nama Baru',
            'email' => 'baru@paroki-sy.org',
        ]);

        $this->assertSame(2, UserIdentityEvent::query()->count());

        $nameEvent = UserIdentityEvent::query()->where('field', 'name')->first();
        $this->assertSame('Nama Lama', $nameEvent->old_value);
        $this->assertSame('Nama Baru', $nameEvent->new_value);
        $this->assertSame($user->id, $nameEvent->actor_id);

        $emailEvent = UserIdentityEvent::query()->where('field', 'email')->first();
        $this->assertSame('lama@paroki-sy.org', $emailEvent->old_value);
        $this->assertSame('baru@paroki-sy.org', $emailEvent->new_value);
        $this->assertSame($user->id, $emailEvent->actor_id);
    }

    public function test_updating_only_name_does_not_record_an_email_event()
    {
        $user = User::factory()->create();

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => 'Nama Baru',
            'email' => $user->email,
        ]);

        $this->assertSame(1, UserIdentityEvent::query()->count());
        $this->assertSame('name', UserIdentityEvent::query()->first()->field);
    }

    public function test_changing_email_to_one_already_used_by_another_account_is_rejected()
    {
        $existing = User::factory()->create(['email' => 'dipakai@paroki-sy.org']);
        $user = User::factory()->create();
        $originalEmail = $user->email;

        $response = $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => 'dipakai@paroki-sy.org',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertSame($originalEmail, $user->refresh()->email);
        $this->assertSame(0, UserIdentityEvent::query()->count());
    }

    public function test_profile_page_lists_every_granted_tenant_with_role()
    {
        $sy = Tenant::factory()->create(['code' => 'SY']);
        $jp = Tenant::factory()->create(['code' => 'JP']);
        $ag = Tenant::factory()->create(['code' => 'AG']);

        $inventaris = Role::factory()->create(['code' => 'inventaris', 'name' => 'Inventaris']);
        $user = $this->userWithRole($sy, $inventaris);
        $this->userWithRole($jp, $this->roleWith('auditor', []), $user);
        // $ag sengaja tidak diberi role -- tidak boleh ikut tampil.

        $response = $this->actingAs($user)->get(route('profile.edit'));

        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('settings/profile')
            ->has('tenants', 2)
        );
        $response->assertSee('Inventaris');
        $response->assertDontSee($ag->code);
    }
}
