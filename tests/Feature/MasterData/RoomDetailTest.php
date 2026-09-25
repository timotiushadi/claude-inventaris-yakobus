<?php

namespace Tests\Feature\MasterData;

use App\Models\Location;
use App\Models\LocationCharacteristic;
use App\Models\LocationCharacteristicHistory;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 3.7 -- SCR-E03 Detail Ruangan, SCR-E05 Kelola Karakteristik,
 * SCR-E06 Riwayat Perubahan, SCR-E07/SCR-D02 QR Ruangan (FR-03, BR-15,
 * BR-22, keputusan K-5).
 */
class RoomDetailTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    private Tenant $tenant;

    private User $admin;

    private User $viewer;

    private Location $main;

    private Location $room;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        $this->admin = $this->userWithRole($this->tenant, $this->roleWith('admin', [
            'master.other.manage', 'location.view', 'master.room-characteristic.manage',
        ]));
        $this->viewer = $this->userWithRole($this->tenant, $this->roleWith('bendahara', ['location.view']));

        $this->main = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '30', 'name' => 'Gereja']);
        $this->room = Location::factory()->room($this->main)->create(['code' => '10', 'name' => 'Sakristi']);
    }

    // -- SCR-E03 Detail Ruangan, dilihat seluruh role ------------------------

    public function test_every_viewer_reaches_the_room_detail_screen(): void
    {
        $this->as($this->viewer)->get(route('locations.rooms.show', ['room' => $this->room->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('locations/rooms/show')
                ->where('room.room_number', $this->room->fresh()?->room_number)
                ->where('qrUrl', route('qr.rooms.show', $this->room))
                ->where('canManageRoom', false)
                ->where('canManageCharacteristics', false));
    }

    public function test_a_main_location_row_is_not_a_room_and_returns_404(): void
    {
        $this->as($this->viewer)->get(route('locations.rooms.show', ['room' => $this->main->id]))
            ->assertNotFound();
    }

    public function test_room_qr_url_is_generated_once_at_creation_and_never_changes(): void
    {
        $expected = route('qr.rooms.show', $this->room);
        $this->assertSame($expected, $this->room->fresh()?->qr_url);

        $this->room->update(['name' => 'Sakristi Baru']);
        $this->assertSame($expected, $this->room->fresh()?->qr_url);
    }

    // -- Tautan tetap QR Ruangan (SCR-D02 placeholder, keputusan K-5) -------

    public function test_the_permanent_qr_link_is_reachable_and_shows_the_placeholder(): void
    {
        $this->as($this->viewer)->get(route('qr.rooms.show', ['room' => $this->room->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('qr/room-placeholder')
                ->where('room.room_number', $this->room->fresh()?->room_number));
    }

    // -- SCR-E05 Kelola Karakteristik (BR-15, BR-22) -------------------------

    public function test_saving_characteristics_creates_rows_and_writes_one_history_row(): void
    {
        $this->as($this->admin)->put(route('locations.rooms.characteristics.update', ['room' => $this->room->id]), [
            'characteristics' => [
                ['name' => 'Lampu Downlight', 'quantity' => 6, 'unit' => 'titik', 'notes' => null],
                ['name' => 'Kipas Angin', 'quantity' => 2, 'unit' => 'unit', 'notes' => null],
            ],
        ])->assertRedirect(route('locations.rooms.show', $this->room));

        $this->assertSame(2, LocationCharacteristic::query()->where('location_id', $this->room->id)->count());

        $history = LocationCharacteristicHistory::query()->where('location_id', $this->room->id)->sole();
        $this->assertSame([], $history->before_json['characteristics']);
        $this->assertCount(2, $history->after_json['characteristics']);
        $this->assertSame(
            ['Tambah Lampu Downlight: 6.00 titik', 'Tambah Kipas Angin: 2.00 unit'],
            $history->describeChanges(),
        );
    }

    public function test_editing_an_existing_characteristic_writes_a_before_after_diff(): void
    {
        $row = $this->givenCharacteristic($this->room, ['name' => 'Kipas Angin', 'quantity' => 2, 'unit' => 'unit', 'notes' => null]);

        $this->as($this->admin)->put(route('locations.rooms.characteristics.update', ['room' => $this->room->id]), [
            'characteristics' => [
                ['id' => $row->id, 'name' => 'Kipas Angin', 'quantity' => 3, 'unit' => 'unit', 'notes' => null],
            ],
        ])->assertRedirect(route('locations.rooms.show', $this->room));

        $this->assertSame('3.00', $row->fresh()?->quantity);

        $history = LocationCharacteristicHistory::query()->where('location_id', $this->room->id)->sole();
        $this->assertSame(['Kipas Angin: 2.00 unit → 3.00 unit'], $history->describeChanges());
    }

    public function test_saving_with_no_actual_change_does_not_write_a_history_row(): void
    {
        $row = $this->givenCharacteristic($this->room, ['name' => 'Kipas Angin', 'quantity' => 2, 'unit' => 'unit', 'notes' => null]);

        $this->as($this->admin)->put(route('locations.rooms.characteristics.update', ['room' => $this->room->id]), [
            'characteristics' => [
                ['id' => $row->id, 'name' => 'Kipas Angin', 'quantity' => 2, 'unit' => 'unit', 'notes' => null],
            ],
        ])->assertRedirect(route('locations.rooms.show', $this->room));

        $this->assertSame(0, LocationCharacteristicHistory::query()->count());
    }

    public function test_a_characteristic_id_from_another_room_is_rejected(): void
    {
        $otherRoom = Location::factory()->room($this->main)->create(['code' => '20', 'name' => 'Gudang']);
        $foreign = $this->givenCharacteristic($otherRoom, ['name' => 'Rak', 'quantity' => 1, 'unit' => 'unit', 'notes' => null]);

        $this->as($this->admin)->put(route('locations.rooms.characteristics.update', ['room' => $this->room->id]), [
            'characteristics' => [
                ['id' => $foreign->id, 'name' => 'Rak', 'quantity' => 1, 'unit' => 'unit', 'notes' => null],
            ],
        ])->assertSessionHasErrors('characteristics.0.id');
    }

    public function test_only_a_role_with_the_capability_can_save_characteristics(): void
    {
        $this->as($this->viewer)->put(route('locations.rooms.characteristics.update', ['room' => $this->room->id]), [
            'characteristics' => [
                ['name' => 'Lampu', 'quantity' => 1, 'unit' => 'unit', 'notes' => null],
            ],
        ])->assertForbidden();
    }

    // -- SCR-E06 Riwayat: perubahan nama Ruangan (BR-22) ---------------------

    public function test_renaming_a_room_writes_a_name_history_row(): void
    {
        $this->as($this->admin)->put(route('locations.rooms.update', ['room' => $this->room->id]), [
            'main_location_id' => $this->main->id, 'name' => 'Sakristi Utama', 'code' => '10',
        ])->assertRedirect(route('locations.rooms.index'));

        $history = LocationCharacteristicHistory::query()->where('location_id', $this->room->id)->sole();
        $this->assertSame(['Nama: Sakristi → Sakristi Utama'], $history->describeChanges());
    }

    public function test_updating_a_room_without_changing_its_name_writes_no_history_row(): void
    {
        $this->as($this->admin)->put(route('locations.rooms.update', ['room' => $this->room->id]), [
            'main_location_id' => $this->main->id, 'name' => 'Sakristi', 'code' => '10',
        ])->assertRedirect(route('locations.rooms.index'));

        $this->assertSame(0, LocationCharacteristicHistory::query()->count());
    }

    private function as(User $user): self
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
    }

    /**
     * Buat baris karakteristik langsung (di luar request HTTP) untuk fixture
     * uji. `BelongsToTenant` mengisi `tenant_id` dari tenant aktif -- tanpa
     * request yang lebih dulu lewat `ResolveTenantContext`, tenant aktif itu
     * belum ada, jadi diaktifkan sendiri di sini seperlunya.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function givenCharacteristic(Location $room, array $attributes): LocationCharacteristic
    {
        app(TenantContext::class)->set($this->tenant, false);

        return $room->characteristics()->create($attributes);
    }
}
