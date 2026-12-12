<?php

namespace Tests\Feature\MasterData;

use App\Exceptions\LocationStructureException;
use App\Exceptions\MasterDataDeletionException;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\LocationSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\BuildsUsageWorld;
use Tests\TestCase;

/**
 * Checkpoint 3.6 -- SCR-L15 Master Lokasi Utama, SCR-E01 Daftar Lokasi
 * Utama, SCR-E02 Daftar Ruangan, SCR-E04 Form Ruangan (FR-03, FR-04,
 * BR-159, BR-162). Angka pemakaian dibaca dari aset sungguhan (checkpoint 4.5c).
 */
class LocationMasterTest extends TestCase
{
    use BuildsTenantRoles, BuildsUsageWorld, RefreshDatabase;

    private Tenant $tenant;

    private Tenant $other;

    private User $admin;

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        $this->other = Tenant::factory()->create(['code' => 'JP']);
        $this->admin = $this->userWithRole($this->tenant, $this->roleWith('admin', ['master.other.manage', 'location.view']));
        $this->viewer = $this->userWithRole($this->tenant, $this->roleWith('bendahara', ['location.view']));
    }

    // -- Seed (BR-159) -------------------------------------------------------

    public function test_the_seed_gives_each_tenant_its_own_codes_plus_a_shared_99_placeholder(): void
    {
        $this->seed(TenantSeeder::class);
        $this->seed(LocationSeeder::class);

        $sy = Tenant::query()->where('code', 'SY')->sole();
        $jp = Tenant::query()->where('code', 'JP')->sole();
        $ag = Tenant::query()->where('code', 'AG')->sole();

        $this->assertSame(
            ['10', '20', '30', '40', '50', '99'],
            Location::withoutGlobalScopes()->where('tenant_id', $sy->id)->where('level', Location::LEVEL_UTAMA)->orderBy('code')->pluck('code')->all(),
        );
        $this->assertSame(['70', '99'], Location::withoutGlobalScopes()->where('tenant_id', $jp->id)->where('level', Location::LEVEL_UTAMA)->orderBy('code')->pluck('code')->all());
        $this->assertSame(['60', '99'], Location::withoutGlobalScopes()->where('tenant_id', $ag->id)->where('level', Location::LEVEL_UTAMA)->orderBy('code')->pluck('code')->all());

        // Tiga baris kode 99 terpisah (satu per tenant) -- bukan satu baris bersama.
        $this->assertSame(3, Location::withoutGlobalScopes()->where('level', Location::LEVEL_UTAMA)->where('code', '99')->count());

        // Satu Ruangan placeholder per tenant, nomor resmi sesuai FR-04.
        $placeholder = Location::withoutGlobalScopes()->where('tenant_id', $sy->id)->where('level', Location::LEVEL_RUANGAN)->sole();
        $this->assertSame('SY-99-99', $placeholder->room_number);
        $this->assertSame('Tidak Diketahui', $placeholder->name);

        // Seed ulang tidak menggandakan: 5 kode SY + kode 99 + 1 placeholder Ruangan.
        $this->seed(LocationSeeder::class);
        $this->assertSame(7, Location::withoutGlobalScopes()->where('tenant_id', $sy->id)->count());
    }

    // -- SCR-L15 Admin CRUD ---------------------------------------------------

    public function test_admin_adds_a_main_location_with_a_valid_code(): void
    {
        $this->as($this->admin)->post(route('master-data.main-locations.store'), ['code' => '30', 'name' => 'Gereja'])
            ->assertRedirect(route('master-data.main-locations.index'))
            ->assertInertiaFlash('toast.type', 'success');

        $location = Location::withoutGlobalScopes()->where('code', '30')->sole();
        $this->assertSame($this->tenant->id, $location->tenant_id);
        $this->assertSame(Location::LEVEL_UTAMA, $location->level);
        $this->assertNull($location->parent_id);
    }

    public function test_a_code_that_is_not_a_multiple_of_ten_is_rejected(): void
    {
        $this->as($this->admin)->post(route('master-data.main-locations.store'), ['code' => '35', 'name' => 'Aneh'])
            ->assertSessionHasErrors('code');
        $this->assertSame(0, Location::query()->count());
    }

    public function test_code_99_is_reserved_and_cannot_be_added_through_the_form(): void
    {
        $this->as($this->admin)->post(route('master-data.main-locations.store'), ['code' => '99', 'name' => 'Coba-coba'])
            ->assertSessionHasErrors('code');
        $this->assertSame(0, Location::query()->count());
    }

    public function test_a_code_already_used_by_another_tenant_is_rejected(): void
    {
        Location::factory()->create(['tenant_id' => $this->other->id, 'code' => '30', 'name' => 'Gereja JP']);

        $this->as($this->admin)->post(route('master-data.main-locations.store'), ['code' => '30', 'name' => 'Gereja SY'])
            ->assertSessionHasErrors('code');
    }

    public function test_admin_renames_and_deactivates_a_main_location(): void
    {
        $location = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '40', 'name' => 'Pastoran']);

        $this->as($this->admin)->put(route('master-data.main-locations.update', ['main_location' => $location->id]), ['code' => '40', 'name' => 'Pastoran Lama', 'is_active' => false])
            ->assertRedirect(route('master-data.main-locations.index'));

        $this->assertSame('Pastoran Lama', $location->fresh()?->name);
        $this->assertFalse($location->fresh()?->is_active);
    }

    public function test_a_main_location_still_holding_rooms_cannot_be_discarded(): void
    {
        $location = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '50', 'name' => 'Outdoor']);
        Location::factory()->room($location)->create(['name' => 'Taman']);

        $this->as($this->admin)->delete(route('master-data.main-locations.destroy'), ['ids' => [$location->id]])
            ->assertInertiaFlash('toast.type', 'warning');
        $this->assertNotSoftDeleted('locations', ['id' => $location->id]);
    }

    public function test_only_admin_reaches_the_main_location_master(): void
    {
        $location = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '30', 'name' => 'Gereja']);

        $this->as($this->viewer)->get(route('master-data.main-locations.index'))->assertForbidden();
        $this->as($this->viewer)->post(route('master-data.main-locations.store'), ['code' => '20', 'name' => 'Baru'])->assertForbidden();
        $this->as($this->viewer)->put(route('master-data.main-locations.update', ['main_location' => $location->id]), ['code' => '30', 'name' => 'Baru'])->assertForbidden();
        $this->as($this->viewer)->delete(route('master-data.main-locations.destroy'), ['ids' => [$location->id]])->assertForbidden();
    }

    // -- SCR-E01 & SCR-E02 read-only for every role --------------------------

    public function test_every_viewer_sees_the_main_location_list_scoped_to_the_active_tenant(): void
    {
        $mine = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '30', 'name' => 'Gereja']);
        Location::factory()->room($mine)->create(['name' => 'Sakristi']);
        Location::factory()->create(['tenant_id' => $this->other->id, 'code' => '70', 'name' => 'Kapel']);

        $this->as($this->viewer)->get(route('locations.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('locations/index')
                ->has('mainLocations', 1)
                ->where('mainLocations.0.code', '30')
                ->where('mainLocations.0.room_count', 1));
    }

    public function test_every_viewer_sees_the_room_list(): void
    {
        $mine = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '30', 'name' => 'Gereja']);
        $room = Location::factory()->room($mine)->create(['name' => 'Sakristi']);

        $this->as($this->viewer)->get(route('locations.rooms.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('locations/rooms/index')
                ->has('rooms', 1)
                ->where('rooms.0.room_number', $room->fresh()?->room_number)
                ->where('rooms.0.main_location_name', 'Gereja'));
    }

    // -- SCR-E04 Tambah Ruangan (Admin saja) ---------------------------------

    public function test_admin_adds_a_room_with_an_auto_generated_room_number(): void
    {
        $main = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '30', 'name' => 'Gereja']);

        $this->as($this->admin)->post(route('locations.rooms.store'), [
            'main_location_id' => $main->id, 'name' => 'Sakristi', 'code' => '10',
        ])->assertRedirect(route('locations.rooms.index'));

        $room = Location::withoutGlobalScopes()->where('name', 'Sakristi')->sole();
        $this->assertSame('SY-30-10', $room->room_number);
        $this->assertSame(Location::LEVEL_RUANGAN, $room->level);
    }

    public function test_a_duplicate_sub_location_code_under_the_same_parent_is_rejected(): void
    {
        $main = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '30', 'name' => 'Gereja']);
        Location::factory()->room($main)->create(['code' => '10', 'name' => 'Sakristi']);

        $this->as($this->admin)->post(route('locations.rooms.store'), [
            'main_location_id' => $main->id, 'name' => 'Ruang Lain', 'code' => '10',
        ])->assertSessionHasErrors('code');
    }

    public function test_the_same_sub_location_code_is_allowed_under_a_different_parent(): void
    {
        $gereja = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '30', 'name' => 'Gereja']);
        $pastoran = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '40', 'name' => 'Pastoran']);
        Location::factory()->room($gereja)->create(['code' => '10', 'name' => 'Sakristi']);

        $this->as($this->admin)->post(route('locations.rooms.store'), [
            'main_location_id' => $pastoran->id, 'name' => 'Ruang Tamu', 'code' => '10',
        ])->assertSessionHasNoErrors();
    }

    // -- Saran kode sub-lokasi berurutan (issue #346) ------------------------

    public function test_the_room_code_suggestion_starts_at_01_and_follows_the_first_free_code(): void
    {
        $main = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '30', 'name' => 'Gereja']);

        $this->assertSame('01', Location::nextRoomCodeSuggestion($main->id));

        Location::factory()->room($main)->create(['code' => '01', 'name' => 'Sakristi']);
        Location::factory()->room($main)->create(['code' => '03', 'name' => 'Gudang']);

        // Celah pertama dipakai lebih dulu, bukan kode tertinggi + 1.
        $this->assertSame('02', Location::nextRoomCodeSuggestion($main->id));
    }

    public function test_a_soft_deleted_room_code_still_counts_as_used_and_other_parents_do_not(): void
    {
        $gereja = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '30', 'name' => 'Gereja']);
        $pastoran = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '40', 'name' => 'Pastoran']);
        $deleted = Location::factory()->room($gereja)->create(['code' => '01', 'name' => 'Lama']);
        app(TenantContext::class)->set($this->tenant, remember: false);
        $deleted->discard();
        Location::factory()->room($pastoran)->create(['code' => '02', 'name' => 'Ruang Tamu']);

        $this->assertSame('02', Location::nextRoomCodeSuggestion($gereja->id));
        $this->assertSame('01', Location::nextRoomCodeSuggestion($pastoran->id));
    }

    public function test_old_multiples_of_ten_do_not_shift_the_new_sequence(): void
    {
        $main = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '30', 'name' => 'Gereja']);
        Location::factory()->room($main)->create(['code' => '10', 'name' => 'Sakristi']);
        Location::factory()->room($main)->create(['code' => '20', 'name' => 'Gudang']);

        $this->assertSame('01', Location::nextRoomCodeSuggestion($main->id));
    }

    public function test_the_suggestion_falls_back_to_99_when_01_to_98_are_all_used(): void
    {
        $main = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '30', 'name' => 'Gereja']);

        app(TenantContext::class)->set($this->tenant, remember: false);

        // Tanpa factory: `unique()->words()` pada state `room()` habis sebelum 98 baris.
        for ($code = 1; $code <= 98; $code++) {
            (new Location(['parent_id' => $main->id, 'code' => str_pad((string) $code, 2, '0', STR_PAD_LEFT), 'name' => "Ruang {$code}", 'is_active' => true]))->save();
        }

        $this->assertSame(Location::CODE_UNKNOWN, Location::nextRoomCodeSuggestion($main->id));
    }

    public function test_the_room_page_carries_the_sequential_suggestion_per_main_location(): void
    {
        $gereja = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '30', 'name' => 'Gereja']);
        $pastoran = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '40', 'name' => 'Pastoran']);
        Location::factory()->room($gereja)->create(['code' => '01', 'name' => 'Sakristi']);

        $this->as($this->admin)->get(route('locations.rooms.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('locations/rooms/index')
                ->where('mainLocations', fn ($list) => collect($list)->pluck('next_room_code', 'code')->all() === ['30' => '02', '40' => '01']));
    }

    public function test_admin_renames_a_room_and_replaces_its_photo(): void
    {
        Storage::fake('public');
        $main = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '30', 'name' => 'Gereja']);
        $room = Location::factory()->room($main)->create(['code' => '10', 'name' => 'Sakristi', 'photo_path' => 'locations/rooms/old.jpg']);
        Storage::disk('public')->put('locations/rooms/old.jpg', 'isi lama');

        $this->as($this->admin)->put(route('locations.rooms.update', ['room' => $room->id]), [
            'main_location_id' => $main->id, 'name' => 'Sakristi Utama', 'code' => '10',
            'photo' => UploadedFile::fake()->image('baru.jpg'),
        ])->assertRedirect(route('locations.rooms.index'));

        $room->refresh();
        $this->assertSame('Sakristi Utama', $room->name);
        $this->assertSame('SY-30-10', $room->room_number);
        Storage::disk('public')->assertMissing('locations/rooms/old.jpg');
        Storage::disk('public')->assertExists((string) $room->photo_path);
    }

    public function test_a_room_cannot_be_moved_to_a_different_main_location(): void
    {
        $gereja = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '30', 'name' => 'Gereja']);
        $pastoran = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '40', 'name' => 'Pastoran']);
        $room = Location::factory()->room($gereja)->create(['code' => '10', 'name' => 'Sakristi']);

        // Model menolak juga di luar form (sama pola CategoryMasterTest).
        $this->expectException(LocationStructureException::class);
        $room->update(['parent_id' => $pastoran->id]);
    }

    public function test_admin_uploads_a_room_photo(): void
    {
        Storage::fake('public');
        $main = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '30', 'name' => 'Gereja']);

        $this->as($this->admin)->post(route('locations.rooms.store'), [
            'main_location_id' => $main->id, 'name' => 'Sakristi', 'code' => '10',
            'photo' => UploadedFile::fake()->image('sakristi.jpg'),
        ])->assertRedirect(route('locations.rooms.index'));

        $room = Location::withoutGlobalScopes()->where('name', 'Sakristi')->sole();
        $this->assertNotNull($room->photo_path);
        Storage::disk('public')->assertExists($room->photo_path);
    }

    public function test_only_admin_can_add_a_room(): void
    {
        $main = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '30', 'name' => 'Gereja']);

        $this->as($this->viewer)->post(route('locations.rooms.store'), [
            'main_location_id' => $main->id, 'name' => 'Sakristi', 'code' => '10',
        ])->assertForbidden();
    }

    public function test_a_room_cannot_be_added_under_a_main_location_of_another_tenant(): void
    {
        $foreign = Location::factory()->create(['tenant_id' => $this->other->id, 'code' => '70', 'name' => 'Kapel']);

        $this->as($this->admin)->post(route('locations.rooms.store'), [
            'main_location_id' => $foreign->id, 'name' => 'Sakristi', 'code' => '10',
        ])->assertSessionHasErrors('main_location_id');
    }

    // -- Pemakaian & buang (agregat dari Ruangan) ----------------------------

    public function test_a_main_locations_usage_aggregates_its_rooms(): void
    {
        // Dua Ruangan di bawah Lokasi Utama "99": 2 aset dan 1 aset SY. Aset JP di
        // Ruangannya sendiri tidak ikut terhitung.
        $unknown = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '99', 'name' => 'Tidak Diketahui']);
        $first = Location::factory()->room($unknown)->create(['code' => '99', 'name' => 'Tidak Diketahui']);
        $second = Location::factory()->room($unknown)->create(['code' => '10', 'name' => 'Gudang']);
        $asset = $this->assetOf($this->tenant, null, ['location_id' => $first->id]);
        $this->siblingOf($asset);
        $this->siblingOf($asset, ['location_id' => $second->id]);
        $this->assetOf($this->other);

        $this->as($this->admin)->get(route('master-data.main-locations.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('mainLocations', fn ($rows) => collect($rows)->firstWhere('id', $unknown->id)['usage'] === 3)
                ->where('mainLocations.0.is_unknown_placeholder', true));

        $this->as($this->admin)->get(route('locations.rooms.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('rooms', fn ($rows) => collect($rows)->firstWhere('id', $first->id)['usage'] === 2
                    && collect($rows)->firstWhere('id', $second->id)['usage'] === 1));

        $this->as($this->viewer)->get(route('locations.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('mainLocations', fn ($rows) => collect($rows)->firstWhere('id', $unknown->id)['asset_count'] === 3));
    }

    public function test_a_room_and_a_main_location_with_assets_cannot_be_discarded_but_unused_ones_can(): void
    {
        $main = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '30', 'name' => 'Gereja']);
        $used = Location::factory()->room($main)->create(['code' => '10', 'name' => 'Sakristi']);
        $free = Location::factory()->room($main)->create(['code' => '20', 'name' => 'Gudang']);
        $this->assetOf($this->tenant, null, ['location_id' => $used->id]);
        app(TenantContext::class)->set($this->tenant, remember: false);

        $this->assertTrue($used->isInUse());
        $this->assertTrue($main->isInUse());

        try {
            $used->discard();
            $this->fail('Ruangan yang dipakai aset seharusnya tidak dapat dibuang.');
        } catch (MasterDataDeletionException) {
            $this->assertNull($used->fresh()?->deleted_at);
        }

        $free->discard();
        $this->assertNotNull(Location::withTrashed()->find($free->id)?->deleted_at);

        // Lokasi Utama masih punya Ruangan (dan Ruangannya dipakai aset).
        $this->as($this->admin)->delete(route('master-data.main-locations.destroy'), ['ids' => [$main->id]])
            ->assertInertiaFlash('toast.type', 'warning');
    }

    public function test_a_room_used_by_assets_cannot_be_force_deleted_and_stays_readable(): void
    {
        $main = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '30', 'name' => 'Gereja']);
        $room = Location::factory()->room($main)->create(['code' => '10', 'name' => 'Sakristi']);
        $asset = $this->assetOf($this->tenant, null, ['location_id' => $room->id]);

        app(TenantContext::class)->set($this->tenant, remember: false);

        try {
            $room->forceDelete();
            $this->fail('Hapus permanen master seharusnya ditolak (BR-08).');
        } catch (MasterDataDeletionException) {
            $this->assertSame($room->id, $asset->location->id);
        }
    }

    private function as(User $user): self
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
    }
}
