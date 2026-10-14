<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\PendingRoomDestination;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * T30-T34 (checkpoint 5.7, G-183, Q3 keputusan pemilik 14 Oktober 2026): tamu yang membuka QR Ruangan kembali ke
 * ruangan itu setelah login dan memilih tenant. Yang diingat hanya ID ruangan di session server (dari parameter
 * rute permintaan sendiri), divalidasi ulang terhadap tenant yang dipilih; tujuan yang gagal divalidasi jatuh ke
 * dashboard (bukan 404), dan alamat akhir selalu dibangun dari rute `qr.rooms.show`.
 */
class TenantSelectionIntendedTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    private Tenant $sy;

    private Tenant $jp;

    private User $user;

    private Location $syRoom;

    private Location $jpRoom;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sy = Tenant::factory()->create(['code' => 'SY']);
        $this->jp = Tenant::factory()->create(['code' => 'JP']);

        $role = $this->roleWith('admin', ['location.view']);
        $this->user = $this->userWithRole($this->sy, $role);
        $this->userWithRole($this->jp, $role, $this->user);

        $this->syRoom = $this->roomOf($this->sy, 'Sakristi');
        $this->jpRoom = $this->roomOf($this->jp, 'Aula JP');
    }

    private function roomOf(Tenant $tenant, string $name): Location
    {
        $main = Location::factory()->create(['tenant_id' => $tenant->id, 'code' => '30']);

        return Location::factory()->room($main)->create(['name' => $name]);
    }

    private function logIn(): TestResponse
    {
        return $this->post(route('login.store'), ['email' => $this->user->email, 'password' => 'password']);
    }

    /** Versi aset yang dikirim klien Inertia; tanpa ini permintaan Inertia dijawab 409 (muat ulang penuh). */
    private function inertiaVersion(): string
    {
        return (string) app(HandleInertiaRequests::class)->version(request());
    }

    private function selectTenant(Tenant $tenant): TestResponse
    {
        return $this->post(route('tenant.selection.store'), ['tenant_id' => $tenant->id]);
    }

    public function test_t30_a_guest_opening_a_room_qr_returns_to_that_room_after_login_and_tenant_selection(): void
    {
        $qr = route('qr.rooms.show', $this->syRoom);

        $this->get($qr)->assertRedirect(route('login'));
        $this->logIn()->assertRedirect($qr);
        // Tiba di tautan QR tanpa tenant aktif: dialihkan ke pemilihan tenant dan tujuannya diingat.
        $this->get($qr)->assertRedirect(route('tenant.selection', absolute: false));
        $this->assertSame($this->syRoom->id, session(PendingRoomDestination::SESSION_KEY.'.room'));

        $this->selectTenant($this->sy)->assertRedirect($qr);
        $this->assertFalse(session()->has(PendingRoomDestination::SESSION_KEY));

        $this->get($qr)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('qr/room')
            ->where('room.id', $this->syRoom->id));
    }

    /**
     * T30 versi peramban: login dan tautan QR dibuka lewat XHR Inertia (`X-Inertia` + `X-Requested-With`,
     * Accept text/html), persis seperti <Form> Inertia di halaman login. Tujuan tetap harus diingat.
     */
    public function test_t30b_the_destination_survives_the_inertia_xhr_login_flow(): void
    {
        $qr = route('qr.rooms.show', $this->syRoom);
        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => $this->inertiaVersion(), 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html, application/xhtml+xml'];

        $this->get($qr)->assertRedirect(route('login'));
        $this->post(route('login.store'), ['email' => $this->user->email, 'password' => 'password'], $headers)
            ->assertRedirect($qr);
        $this->get($qr, $headers)->assertRedirect(route('tenant.selection', absolute: false));
        $this->assertSame($this->syRoom->id, session(PendingRoomDestination::SESSION_KEY.'.room'));

        $this->post(route('tenant.selection.store'), ['tenant_id' => $this->sy->id], $headers)->assertRedirect($qr);
        $this->assertFalse(session()->has(PendingRoomDestination::SESSION_KEY));
    }

    public function test_t31_a_plain_login_without_a_destination_still_lands_on_the_dashboard(): void
    {
        $this->logIn();
        $this->get(route('tenant.selection'))->assertOk();

        $this->selectTenant($this->sy)->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_t32_a_destination_in_another_tenant_is_rejected_on_revalidation_and_goes_to_the_dashboard(): void
    {
        $qr = route('qr.rooms.show', $this->jpRoom);

        $this->get($qr)->assertRedirect(route('login'));
        $this->logIn();
        $this->get($qr)->assertRedirect(route('tenant.selection', absolute: false));

        // Memilih SY padahal tujuannya ruangan JP: divalidasi ulang terhadap SY, ditolak, jatuh ke dashboard.
        $this->selectTenant($this->sy)->assertRedirect(route('dashboard', absolute: false));
        $this->assertFalse(session()->has(PendingRoomDestination::SESSION_KEY));

        // Dan seandainya diikuti manual, ruangan JP tetap 404 di SY (C27).
        $this->get($qr)->assertNotFound();
    }

    public function test_t33_only_a_get_navigation_of_the_room_qr_remembers_a_destination(): void
    {
        $qr = route('qr.rooms.show', $this->syRoom);
        $this->actingAs($this->user);
        $navigation = ['X-Inertia' => 'true', 'X-Inertia-Version' => $this->inertiaVersion(), 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html'];

        // Reload parsial Inertia, JSON, dan prefetch: tidak disimpan.
        $this->get($qr, $navigation + ['X-Inertia-Partial-Component' => 'qr/room', 'X-Inertia-Partial-Data' => 'assets']);
        $this->assertFalse(session()->has(PendingRoomDestination::SESSION_KEY));
        $this->getJson($qr);
        $this->assertFalse(session()->has(PendingRoomDestination::SESSION_KEY));
        $this->get($qr, ['Purpose' => 'prefetch']);
        $this->assertFalse(session()->has(PendingRoomDestination::SESSION_KEY));
        $this->get($qr, ['Sec-Purpose' => 'prefetch;anonymous-client-ip']);
        $this->assertFalse(session()->has(PendingRoomDestination::SESSION_KEY));

        // POST ke rute bertenant lain tanpa tenant aktif: tidak disimpan.
        $this->post(route('scan.resolve'), ['code' => $qr]);
        $this->assertFalse(session()->has(PendingRoomDestination::SESSION_KEY));

        // Rute lain (bukan QR Ruangan) tanpa tenant aktif: tidak disimpan.
        $this->get(route('dashboard'))->assertRedirect(route('tenant.selection', absolute: false));
        $this->assertFalse(session()->has(PendingRoomDestination::SESSION_KEY));

        // Nilai bukan UUID tidak pernah disimpan.
        $this->get(route('qr.rooms.show', ['room' => 'bukan-uuid']));
        $this->assertFalse(session()->has(PendingRoomDestination::SESSION_KEY));

        // Navigasi Inertia biasa MENYIMPAN (alur peramban sungguhan).
        $this->get($qr, $navigation)->assertRedirect(route('tenant.selection', absolute: false));
        $this->assertSame($this->syRoom->id, session(PendingRoomDestination::SESSION_KEY.'.room'));
        $this->app['session.store']->forget(PendingRoomDestination::SESSION_KEY);

        // Dan GET biasa menyimpan.
        $this->get($qr)->assertRedirect(route('tenant.selection', absolute: false));
        $this->assertTrue(session()->has(PendingRoomDestination::SESSION_KEY));
    }

    public function test_t34_switching_tenant_from_the_panel_goes_to_the_dashboard_and_discards_a_pending_destination(): void
    {
        $this->actingAs($this->user)->withSession([
            TenantContext::SESSION_KEY => $this->sy->id,
            PendingRoomDestination::SESSION_KEY => ['room' => $this->jpRoom->id, 'at' => now()->getTimestamp()],
        ]);

        $this->selectTenant($this->jp)->assertRedirect(route('dashboard', absolute: false));
        $this->assertFalse(session()->has(PendingRoomDestination::SESSION_KEY));
    }

    public function test_a_stale_destination_is_ignored(): void
    {
        $this->actingAs($this->user)->withSession([
            PendingRoomDestination::SESSION_KEY => [
                'room' => $this->syRoom->id,
                'at' => now()->subMinutes(PendingRoomDestination::TTL_MINUTES + 1)->getTimestamp(),
            ],
        ]);

        $this->selectTenant($this->sy)->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_a_tampered_destination_never_becomes_a_redirect(): void
    {
        $this->actingAs($this->user)->withSession([
            PendingRoomDestination::SESSION_KEY => ['room' => 'https://evil.example/phish', 'at' => now()->getTimestamp()],
        ]);

        $this->selectTenant($this->sy)->assertRedirect(route('dashboard', absolute: false));
    }
}
