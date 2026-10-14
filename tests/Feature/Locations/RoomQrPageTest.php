<?php

namespace Tests\Feature\Locations;

use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\AssetPhoto;
use App\Models\Location;
use App\Models\MasterStatus;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Assets\AssetStatusChanger;
use App\Support\Authorization\AbilityResolver;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsGrantWorld;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 5.7 (G-98, G-99, G-183) -- SCR-D02 Halaman QR Ruangan: halaman lapangan dengan daftar aset
 * ruangan saat ini, karakteristik, dan tombol tindakan (pindahkan, pindai, tambah aset). Wewenang,
 * isolasi tenant, paginasi aset, dan konvensi prop daftar aset yang stabil.
 */
class RoomQrPageTest extends TestCase
{
    use BuildsGrantWorld, BuildsTenantRoles, RefreshDatabase;

    private Tenant $sy;

    private Tenant $jp;

    private Location $main;

    private Location $sakristi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([TenantSeeder::class, RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class, MasterStatusSeeder::class]);
        $this->sy = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->jp = Tenant::query()->where('code', 'JP')->firstOrFail();

        // Setup BuildsGrantWorld manually: use seeded tenants
        $this->origin = $this->sy;
        $this->destination = $this->jp;
        $this->outsider = Tenant::query()->where('code', 'AG')->firstOrFail();
        $this->context = app(TenantContext::class);
        $this->context->set($this->sy, remember: false);

        $this->main = Location::factory()->create(['tenant_id' => $this->sy->id, 'code' => '30', 'name' => 'Gereja']);
        $this->sakristi = Location::factory()->room($this->main)->create(['code' => '10', 'name' => 'Sakristi']);
    }

    private function actingAsRole(string $roleCode, ?Tenant $tenant = null): static
    {
        $tenant ??= $this->sy;
        $user = $this->userWithRole($tenant, Role::query()->where('code', $roleCode)->firstOrFail());

        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $tenant->id]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function asset(array $overrides = [], ?Tenant $tenant = null): Asset
    {
        $tenant ??= $this->sy;
        $defaults = ['tenant_id' => $tenant->id];

        if ($tenant->is($this->sy)) {
            // Tanpa ini pabrik membuat Ruangan acak sendiri dan aset tidak pernah masuk ke Sakristi.
            $defaults['location_id'] = $this->sakristi->id;
        }

        return Asset::factory()->create([...$defaults, ...$overrides]);
    }

    /**
     * Ubah status lewat jalur yang dibuka resmi (pabrik menolak penugasan langsung, BR-19).
     */
    private function setStatus(Asset $asset, MasterStatus $status): void
    {
        Asset::unlocking(['master_status_id'], function () use ($asset, $status): void {
            $asset->forceFill(['master_status_id' => $status->id])->save();
        });
    }

    /**
     * T01: Admin, Sakristi berisi 1 aset BAIK: 200, component('qr/room'); props persis {room, characteristics, assets, archived, can, move_here_blocked_reason}.
     */
    public function test_room_qr_page_displays_component_with_exact_props_for_admin(): void
    {
        $asset = $this->asset();

        $this->actingAsRole('admin')->get(route('qr.rooms.show', $this->sakristi))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('qr/room')
                ->has('room')
                ->has('characteristics')
                ->has('assets')
                ->has('archived')
                ->has('can')
                ->has('move_here_blocked_reason')
                ->missing('qr_url')
                ->missing('history')
                ->missing('transfer_options')
                ->missing('tenant_id')
            );
    }

    /**
     * T02: Kunci room persis [id, room_number, name, main_location_name, photo_url, is_active, is_unknown_placeholder].
     */
    public function test_room_object_has_exact_keys(): void
    {
        $this->asset();

        $this->actingAsRole('admin')->get(route('qr.rooms.show', $this->sakristi))
            ->assertInertia(fn (Assert $page) => $page
                ->has('room.id')
                ->has('room.room_number')
                ->has('room.name')
                ->has('room.main_location_name')
                ->has('room.photo_url')
                ->has('room.is_active')
                ->has('room.is_unknown_placeholder')
                ->missing('room.tenant_id')
                ->missing('room.code')
            );
    }

    /**
     * T03: DataProvider 7 peran seed: admin, inventaris, sarpras, bendahara, sekretariat, romo, auditor
     * dengan kapabilitas view_assets, move_here, scan, add_asset.
     */
    #[DataProvider('rolesAndCapabilities')]
    public function test_all_seven_roles_have_correct_capabilities(
        string $role,
        bool $viewAssets,
        bool $moveHere,
        bool $scan,
        bool $addAsset
    ): void {
        // Pastikan ada asset di sakristi
        if (Asset::query()->where('location_id', $this->sakristi->id)->count() === 0) {
            $this->asset();
        }

        $this->actingAsRole($role)->get(route('qr.rooms.show', $this->sakristi))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('can.view_assets', $viewAssets)
                ->where('can.move_here', $moveHere)
                ->where('can.scan', $scan)
                ->where('can.add_asset', $addAsset)
            );
    }

    /**
     * @return array<string, array{0: string, 1: bool, 2: bool, 3: bool, 4: bool}>
     */
    public static function rolesAndCapabilities(): array
    {
        return [
            'admin' => ['admin', true, true, true, true],
            'inventaris' => ['inventaris', true, true, true, true],
            'sarpras' => ['sarpras', true, true, true, true],
            'bendahara' => ['bendahara', true, false, false, false],
            'sekretariat' => ['sekretariat', true, false, false, false],
            'romo' => ['romo', true, false, false, false],
            'auditor' => ['auditor', true, false, true, false],
        ];
    }

    /**
     * T04: Role buatan hanya location.view: 200, assets null, archived null, can.view_assets false.
     */
    public function test_custom_role_with_only_location_view_gets_no_assets(): void
    {
        $this->asset();
        $role = $this->roleWith('viewer-only', ['location.view']);
        $user = $this->userWithRole($this->sy, $role);

        $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->sy->id])
            ->get(route('qr.rooms.show', $this->sakristi))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('assets', null)
                ->where('archived', null)
                ->where('can.view_assets', false)
            );
    }

    /**
     * T05: Role tanpa location.view: 403.
     */
    public function test_no_location_view_permission_returns_403(): void
    {
        $role = $this->roleWith('no-location', ['dashboard.view']);
        $user = $this->userWithRole($this->sy, $role);

        $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->sy->id])
            ->get(route('qr.rooms.show', $this->sakristi))
            ->assertForbidden();
    }

    /**
     * T06: Tamu (tidak login): redirect ke login.
     */
    public function test_guest_redirects_to_login(): void
    {
        $this->get(route('qr.rooms.show', $this->sakristi))
            ->assertRedirect(route('login'));
    }

    /**
     * T07: SY Sakristi (aset A1, A2), SY Gudang (aset A3); JP: ruangan+aset B1: assets.data.*.id persis {A1, A2} urut nomor.
     * Ruangan JP dibuka dengan tenant SY: 404.
     */
    public function test_room_assets_isolated_by_tenant(): void
    {
        $a1 = $this->asset(['asset_number' => 'SY-010-000001-2024']);
        $a2 = $this->asset(['asset_number' => 'SY-010-000002-2024']);

        $gudang = Location::factory()->room($this->main)->create(['code' => '20', 'name' => 'Gudang']);
        $this->asset(['location_id' => $gudang->id, 'asset_number' => 'SY-010-000003-2024']);

        $jpMain = Location::factory()->create(['tenant_id' => $this->jp->id, 'code' => '31', 'name' => 'Gereja JP']);
        $jpRoom = Location::factory()->room($jpMain)->create(['code' => '10', 'name' => 'Ruangan JP']);
        $this->asset(['location_id' => $jpRoom->id, 'asset_number' => 'JP-010-000001-2024'], $this->jp);

        $this->actingAsRole('admin')->get(route('qr.rooms.show', $this->sakristi))
            ->assertOk()
            ->assertInertia(function (Assert $page) use ($a1, $a2) {
                $ids = collect($page->toArray()['props']['assets']['data'])->pluck('id')->all();
                $this->assertSame([$a1->id, $a2->id], $ids);
            });

        $this->actingAsRole('admin')->get(route('qr.rooms.show', $jpRoom))->assertNotFound();
    }

    /**
     * T08: Lokasi Utama (id Lokasi Utama): 404. Ruangan di-discard(): 404.
     */
    public function test_main_location_and_discarded_room_return_404(): void
    {
        // Coba buka Lokasi Utama (bukan room): 404
        $this->actingAsRole('admin')->get(route('qr.rooms.show', $this->main->id))
            ->assertNotFound();

        // Discard ruangan
        $this->sakristi->delete();
        $this->actingAsRole('admin')->get(route('qr.rooms.show', $this->sakristi->id))
            ->assertNotFound();
    }

    /**
     * T09: Sakristi is_active=false: admin move_here_blocked_reason === __('ui.room_qr.move_here.blocked_inactive')
     * dan room.is_active false; bendahara: move_here_blocked_reason null (tanpa kapabilitas move_here).
     */
    public function test_inactive_room_blocks_move_here_for_writers(): void
    {
        $this->asset();
        $this->sakristi->update(['is_active' => false]);

        // Admin: blocked_reason terisi dengan kunci blocked_inactive
        $this->actingAsRole('admin')->get(route('qr.rooms.show', $this->sakristi))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('room.is_active', false)
                ->where('move_here_blocked_reason', __('ui.room_qr.move_here.blocked_inactive'))
            );

        // Bendahara: tanpa move_here capability, jadi blocked_reason null
        $this->actingAsRole('bendahara')->get(route('qr.rooms.show', $this->sakristi))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('move_here_blocked_reason', null)
            );
    }

    /**
     * T10: Ruangan placeholder (berkode 99 di bawah Lokasi Utama 99): is_unknown_placeholder true + blocked_placeholder.
     * Ruangan berkode 99 di bawah Utama 30: is_unknown_placeholder false + null.
     */
    public function test_placeholder_room_detection(): void
    {
        // Placeholder: Lokasi Utama kode 99, ruangan kode 99
        $placeholder_main = Location::factory()->create(['tenant_id' => $this->sy->id, 'code' => '99', 'name' => 'Tidak Diketahui']);
        $placeholder_room = Location::factory()->room($placeholder_main)->create(['code' => '99', 'name' => 'Tidak Diketahui']);
        $this->asset(['location_id' => $placeholder_room->id]);

        // Placeholder detection: true
        $this->actingAsRole('admin')->get(route('qr.rooms.show', $placeholder_room))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('room.is_unknown_placeholder', true)
                ->where('move_here_blocked_reason', __('ui.room_qr.move_here.blocked_placeholder'))
            );

        // Non-placeholder: ruangan 99 di bawah Utama 30
        $room99_under30 = Location::factory()->room($this->main)->create(['code' => '99', 'name' => 'Ruangan Kode 99']);
        $this->asset(['location_id' => $room99_under30->id]);

        $this->actingAsRole('admin')->get(route('qr.rooms.show', $room99_under30))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('room.is_unknown_placeholder', false)
                ->where('move_here_blocked_reason', null)
            );
    }

    /**
     * T11: Dua karakteristik (quantity 6): urut dibuat; kunci persis [id, name, quantity, unit, notes]; quantity '6.00'.
     */
    public function test_characteristics_structure_and_ordering(): void
    {
        $this->asset();
        $char1 = $this->sakristi->characteristics()->create(['name' => 'Lampu', 'quantity' => 6, 'unit' => 'titik', 'notes' => null]);
        $char2 = $this->sakristi->characteristics()->create(['name' => 'Kipas', 'quantity' => 2, 'unit' => 'unit', 'notes' => null]);

        $this->actingAsRole('admin')->get(route('qr.rooms.show', $this->sakristi))
            ->assertInertia(function (Assert $page) use ($char1, $char2) {
                $chars = $page->toArray()['props']['characteristics'];
                $this->assertCount(2, $chars);

                // Urutan: dibuat terlebih dulu char1 muncul duluan
                $this->assertSame($char1->id, $chars[0]['id']);
                $this->assertSame($char2->id, $chars[1]['id']);

                // Kunci char1
                $keys = array_keys($chars[0]);
                sort($keys);
                $expected = ['id', 'name', 'quantity', 'unit', 'notes'];
                sort($expected);
                $this->assertSame($expected, $keys);

                // Quantity = '6.00' (string desimal)
                $this->assertSame('6.00', $chars[0]['quantity']);
            });
    }

    /**
     * T12: 30 aset aktif di Sakristi: data 25, total 30, last_page 2, nomor naik; ?page=2 -> 5 baris, current_page 2.
     */
    public function test_asset_pagination_25_per_page(): void
    {
        // Pastikan tidak ada aset dari setUp
        Asset::query()->where('location_id', $this->sakristi->id)->delete();

        Asset::factory()->count(30)->create([
            'tenant_id' => $this->sy->id,
            'location_id' => $this->sakristi->id,
        ]);

        // Page 1
        $this->actingAsRole('admin')->get(route('qr.rooms.show', [$this->sakristi]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('assets.data', 25)
                ->where('assets.total', 30)
                ->where('assets.last_page', 2)
                ->where('assets.from', 1)
                ->where('assets.to', 25)
                ->where('assets.prev_url', null)
                ->where('assets.data', function ($rows): bool {
                    $numbers = collect($rows)->pluck('asset_number')->all();
                    $sorted = $numbers;
                    sort($sorted, SORT_STRING);

                    return $numbers === $sorted;
                })
            );

        // Page 2
        $this->actingAsRole('admin')->get(route('qr.rooms.show', [$this->sakristi]).'?page=2')
            ->assertInertia(fn (Assert $page) => $page
                ->has('assets.data', 5)
                ->where('assets.total', 30)
                ->where('assets.current_page', 2)
                ->where('assets.from', 26)
                ->where('assets.to', 30)
            );
    }

    /**
     * Buat `$count` aset di `$room`, masing-masing dengan foto utama, peminjaman terbuka, dan hibah aktif.
     */
    private function populateRoom(Location $room, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $asset = $this->asset(['location_id' => $room->id]);
            AssetPhoto::query()->create(['asset_id' => $asset->id, 'path' => "asset-photos/{$asset->id}.jpg", 'is_primary' => true]);
            AssetLoan::factory()->create([
                'asset_id' => $asset->id,
                'borrower_id' => $this->plainBorrower()->id,
                'planned_return_date' => '2020-01-01',
            ]);
            Asset::unlocking(['is_on_loan'], fn () => $asset->forceFill(['is_on_loan' => true])->save());
            $this->grantAt(attributes: ['from_asset_id' => $asset->id]);
        }
    }

    private function queriesForRoom(Location $room): int
    {
        $this->actingAsRole('admin');
        app(AbilityResolver::class)->flush();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('qr.rooms.show', $room))->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    /**
     * T13: jumlah query halaman TIDAK tumbuh per baris (2 aset vs 12 aset, toleransi 0).
     */
    public function test_query_count_does_not_grow_per_row(): void
    {
        $small = $this->sakristi;
        $large = Location::factory()->room($this->main)->create(['code' => '11', 'name' => 'Ruangan 11']);

        $this->populateRoom($small, 2);
        $this->populateRoom($large, 12);

        $queriesSmall = $this->queriesForRoom($small);
        $queriesLarge = $this->queriesForRoom($large);

        $this->assertSame($queriesSmall, $queriesLarge, 'Jumlah query tumbuh per baris');
    }

    /**
     * Buat `$count` aset ARSIP di `$room`: status DIHIBAHKAN lewat penulis resmi
     * (`AssetStatusChanger::markGrantedInterTenant`), masing-masing dengan foto utama dan catatan Buku hibah.
     */
    private function populateArchive(Location $room, int $count): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < $count; $i++) {
            $asset = $this->asset([
                'location_id' => $room->id,
                'master_status_id' => MasterStatus::query()->where('code', 'BAIK')->firstOrFail()->id,
            ]);
            AssetPhoto::query()->create(['asset_id' => $asset->id, 'path' => "asset-photos/{$asset->id}.jpg", 'is_primary' => true]);
            $this->grantAt(attributes: ['from_asset_id' => $asset->id]);
            $this->actAs($this->sy);
            app(AssetStatusChanger::class)->markGrantedInterTenant($asset, (string) Str::uuid7(), $user, 'Dihibahkan (uji arsip)');
        }
    }

    private function queriesForRoute(string $route, Location $room): int
    {
        $this->actingAsRole('admin');
        app(AbilityResolver::class)->flush();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route($route, $room))->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    /**
     * T13b (F5-T10): ruangan kecil (2 aset aktif + 2 arsip) dan besar (12 + 12), masing-masing dengan foto,
     * pinjam, dan hibah: jumlah query SAMA persis (toleransi 0) untuk SCR-D02 (`QrRoomController::show`) dan
     * tab Daftar Aset SCR-E03 (`RoomController::show`). Bagian arsip dan baris aktif tidak boleh tumbuh per baris.
     * Bukti angka: kedua ruangan memang berisi baris sebanyak yang dimaksud, dan arsip benar-benar terisi.
     */
    public function test_query_count_does_not_grow_per_row_including_archive_rows_on_d02_and_e03(): void
    {
        $small = $this->sakristi;
        $large = Location::factory()->room($this->main)->create(['code' => '11', 'name' => 'Ruangan 11']);

        $this->populateRoom($small, 2);
        $this->populateArchive($small, 2);
        $this->populateRoom($large, 12);
        $this->populateArchive($large, 12);

        foreach ([[$small, 2], [$large, 12]] as [$room, $expected]) {
            $this->actingAsRole('admin')->get(route('qr.rooms.show', $room))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('assets.total', $expected)
                ->where('archived.count', $expected)
                ->where('archived.truncated', false));
        }

        foreach (['qr.rooms.show' => 'D02', 'locations.rooms.show' => 'E03'] as $route => $screen) {
            $queriesSmall = $this->queriesForRoute($route, $small);
            $queriesLarge = $this->queriesForRoute($route, $large);

            $this->assertSame($queriesSmall, $queriesLarge, "Jumlah query {$screen} tumbuh per baris.");
        }
    }

    /**
     * T14: Aset dipinjam yang terlambat -> loan_overdue true; aset dalam proses hibah -> conditions.grant_in_process true.
     */
    public function test_loan_overdue_and_grant_conditions(): void
    {
        $late = $this->asset();
        AssetLoan::factory()->create([
            'asset_id' => $late->id,
            'borrower_id' => $this->plainBorrower()->id,
            'planned_return_date' => '2020-01-01',
        ]);
        Asset::unlocking(['is_on_loan'], fn () => $late->forceFill(['is_on_loan' => true])->save());

        $granted = $this->asset();
        $this->grantAt(attributes: ['from_asset_id' => $granted->id]);

        $plain = $this->asset();

        $this->actingAsRole('admin')->get(route('qr.rooms.show', $this->sakristi))
            ->assertInertia(function (Assert $page) use ($late, $granted, $plain) {
                $rows = collect($page->toArray()['props']['assets']['data'])->keyBy('id');

                $this->assertTrue($rows[$late->id]['loan_overdue']);
                $this->assertFalse($rows[$late->id]['conditions']['grant_in_process']);
                $this->assertTrue($rows[$granted->id]['conditions']['grant_in_process']);
                $this->assertFalse($rows[$granted->id]['loan_overdue']);
                $this->assertFalse($rows[$plain->id]['loan_overdue']);
                $this->assertFalse($rows[$plain->id]['conditions']['grant_in_process']);
            });
    }

    /**
     * T15: DIHIBAHKAN + status buatan Admin dihitung_aset_aktif=false + 2 aset BAIK: daftar utama hanya BAIK.
     */
    public function test_archived_section_shows_inactive_assets(): void
    {
        $baik1 = $this->asset(['asset_number' => 'SY-010-000001-2024']);
        $baik2 = $this->asset(['asset_number' => 'SY-010-000002-2024']);

        $granted = $this->asset();
        $this->setStatus($granted, MasterStatus::query()->where('code', 'DIHIBAHKAN')->firstOrFail());

        $custom = $this->asset();
        $this->setStatus($custom, MasterStatus::factory()->create(['dihitung_aset_aktif' => false]));

        $this->actingAsRole('admin')->get(route('qr.rooms.show', $this->sakristi))
            ->assertInertia(function (Assert $page) use ($baik1, $baik2, $granted, $custom) {
                $props = $page->toArray()['props'];

                $this->assertSame([$baik1->id, $baik2->id], collect($props['assets']['data'])->pluck('id')->all());
                $this->assertSame(2, $props['assets']['total']);
                $this->assertSame(2, $props['archived']['count']);
                $this->assertEqualsCanonicalizing([$granted->id, $custom->id], collect($props['archived']['data'])->pluck('id')->all());
                $this->assertFalse($props['archived']['truncated']);
            });
    }

    /**
     * T16: Role T04 dengan query log: tidak ada kueri yang menyentuh tabel assets.
     */
    public function test_no_asset_queries_without_asset_view_capability(): void
    {
        $this->asset();
        $role = $this->roleWith('viewer-only', ['location.view']);
        $user = $this->userWithRole($this->sy, $role);

        // Pencocokan tabel `assets` dengan kutip ganda, kutip balik, atau tanpa kutip (SQLite/MySQL).
        $touchesAssets = fn (array $query): bool => preg_match('/\b(from|join|update|into)\s+["`]?assets["`]?(\s|$)/i', $query['query']) === 1;

        DB::enableQueryLog();
        $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->sy->id])
            ->get(route('qr.rooms.show', $this->sakristi));
        $queries = DB::getQueryLog();
        DB::flushQueryLog();

        $this->assertEmpty(array_filter($queries, $touchesAssets), 'Tidak boleh ada query yang menyentuh assets table tanpa asset.view');

        // Kontrol positif: pola yang sama MENEMUKAN kueri aset bagi admin, jadi asersi di atas tidak lulus palsu.
        $this->actingAsRole('admin')->get(route('qr.rooms.show', $this->sakristi));
        $adminQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertNotEmpty(array_filter($adminQueries, $touchesAssets), 'Pola kueri aset tidak cocok dengan kueri admin');
    }
}
