<?php

namespace Tests\Feature\Concurrency;

use App\Models\Asset;
use App\Models\Division;
use App\Models\Location;
use App\Models\MasterItem;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Support\Tenancy\TenantContext;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\TestCase;

/**
 * Checkpoint 4.7b (G-61, G-68; ADR-0001): scan lintas tenant di MySQL
 * SUNGGUHAN. Kolom string MySQL memakai collation `utf8mb4_0900_ai_ci`
 * (tidak membedakan huruf besar/kecil), sedangkan SQLite membandingkan biner.
 * Test SQLite (`ScanTest`, `Fase4IntegrationTest`) tidak dapat membuktikan
 * bahwa perbedaan itu tidak membuka celah isolasi tenant; test ini yang
 * membuktikannya. Tidak ada proses kedua di sini -- yang diuji perilaku
 * pencarian, bukan kunci baris.
 */
#[Group('mysql')]
class ScanCrossTenantMySqlTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase;

    private Tenant $jp;

    private Asset $jpAsset;

    private Location $jpRoom;

    protected function setUp(): void
    {
        parent::setUp();

        // Job CI MySQL tidak membangun frontend (tanpa manifest Vite).
        $this->withoutVite();

        $this->jp = Tenant::query()->where('code', 'JP')->firstOrFail();

        $main = Location::query()->withoutGlobalScopes()->where('tenant_id', $this->jp->id)
            ->whereNull('parent_id')->where('code', '!=', Location::CODE_UNKNOWN)->orderBy('code')->firstOrFail();
        $this->jpRoom = Location::factory()->room($main)->create();

        $item = MasterItem::factory()->create([
            'tenant_id' => $this->jp->id,
            'master_category_id' => $this->seededSubcategory()->id,
            'name' => 'Kursi JP',
        ]);

        $this->jpAsset = Asset::factory()->create([
            'tenant_id' => $this->jp->id,
            'asset_number' => 'JP-010-000001-2024',
            'master_category_id' => $this->seededSubcategory()->parent->id,
            'master_item_id' => $item->id,
            'location_id' => $this->jpRoom->id,
            'division_id' => Division::query()->withoutGlobalScopes()->where('tenant_id', $this->jp->id)->firstOrFail()->id,
            'master_status_id' => $this->statusOf('BAIK')->id,
        ]);

        // Pengguna Admin hanya di SY; SY menjadi tenant aktif sesi.
        $user = User::factory()->create();
        UserTenantRole::factory()->create([
            'user_id' => $user->id,
            'tenant_id' => $this->sy->id,
            'role_id' => Role::query()->where('code', 'admin')->firstOrFail()->id,
            'granted_by' => $user->id,
        ]);
        $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->sy->id]);
    }

    private function scan(string $code): TestResponse
    {
        return $this->post(route('scan.resolve'), ['code' => $code]);
    }

    /**
     * Pastikan alihan ke SCR-D01 dengan tepat pesan `$expected` pada kolom `code`.
     */
    private function assertNotFoundAnswer(TestResponse $response, string $expected): void
    {
        $response->assertRedirect(route('scan.index'))->assertSessionHasErrors(['code' => $expected]);
    }

    /**
     * Nomor aset JP dalam huruf kecil dan campuran, dibaca dari tenant SY:
     * pesan dan alihan SAMA PERSIS dengan nomor yang memang tidak ada.
     */
    public function test_m6_another_tenants_asset_number_in_any_letter_case_is_indistinguishable_from_a_missing_one(): void
    {
        $expected = __('ui.asset_scan.errors.asset_not_found');
        $this->assertNotFoundAnswer($this->scan('SY-010-999999-2024'), $expected);

        foreach (['JP-010-000001-2024', 'jp-010-000001-2024', 'Jp-010-000001-2024', 'jP-010-000001-2024'] as $code) {
            $this->assertNotFoundAnswer($this->scan($code), $expected);
        }
    }

    /**
     * UUID Ruangan JP dalam huruf besar lewat URL QR, dibaca dari tenant SY:
     * pesan SAMA dengan ruangan yang tidak ada (bukan 403, bukan data).
     */
    public function test_m6_another_tenants_room_uuid_in_uppercase_is_indistinguishable_from_a_missing_one(): void
    {
        $expected = __('ui.asset_scan.errors.room_not_found');
        $this->assertNotFoundAnswer($this->scan(url('/qr/ruangan/00000000-0000-4000-8000-000000000000')), $expected);

        $upper = strtoupper($this->jpRoom->id);
        $this->assertNotSame($this->jpRoom->id, $upper);

        $this->assertNotFoundAnswer($this->scan(url('/qr/ruangan/'.$upper)), $expected);
        $this->assertNotFoundAnswer($this->scan(url('/qr/ruangan/'.$this->jpRoom->id)), $expected);
    }

    /**
     * Aset JP lewat alamat langsung kartu scan, UUID huruf besar: 404 (sama
     * dengan UUID yang tidak ada), kolom `id` MySQL yang tidak membedakan
     * huruf tidak membuka aset tenant lain.
     */
    public function test_m6_another_tenants_asset_card_is_404_even_with_an_uppercase_uuid(): void
    {
        $this->get(route('scan.assets.show', ['asset' => strtoupper($this->jpAsset->id)]))->assertNotFound();
        $this->get(route('scan.assets.show', ['asset' => $this->jpAsset->id]))->assertNotFound();
    }

    /**
     * Perilaku nyata UUID aset SENDIRI dalam huruf besar di kartu scan.
     *
     * PERBEDAAN SQLITE/MYSQL, tidak membocorkan data: kolom `assets.id`
     * ber-collation `utf8mb4_0900_ai_ci`, jadi di MySQL UUID huruf besar tetap
     * menemukan aset (200), sedangkan SQLite membandingkan biner dan memberi
     * 404. Aset yang ditemukan tetap milik tenant aktif karena TenantScope
     * ikut menyaring; yang berubah hanya kesediaan mencocokkan huruf.
     * Test ini mengunci perilaku MySQL yang sebenarnya.
     */
    public function test_m6_own_asset_card_opens_with_an_uppercase_uuid_on_mysql_collation(): void
    {
        $own = $this->makeAsset();
        $upper = strtoupper($own->id);
        $this->assertNotSame($own->id, $upper);

        $this->get(route('scan.assets.show', ['asset' => $upper]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('scan/index')->where('result.asset_number', $own->asset_number));
    }
}
