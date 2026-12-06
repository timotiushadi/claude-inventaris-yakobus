<?php

namespace Tests\Feature\DemoData;

use App\Models\Asset;
use App\Models\Division;
use App\Models\Location;
use App\Models\MasterCategory;
use App\Models\MasterItem;
use App\Models\MasterStatus;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsDemoWorld;
use Tests\TestCase;

/**
 * Fase periksa `demo:seed` (jalur D, checkpoint D.3d, G-360; katalog DM5 sampai DM8): seluruh rencana diperiksa
 * SEBELUM tulisan pertama, jadi data yang kurang atau bentrok menghentikan perintah dengan kode keluar 1,
 * keluaran yang menyebut penyebabnya, dan NOL tulisan. Tiap test juga membuktikan tidak ada aset yang
 * terbentuk. Kontrol positif (jalan normal dengan data awal yang sama) ada di `DemoSeedGateTest::test_dm4`.
 */
class DemoSeedCheckTest extends TestCase
{
    use BuildsDemoWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareDemoWorld();
    }

    /**
     * @return array{0: int, 1: string, 2: int}
     */
    private function runExpectingNoWrites(): array
    {
        $result = [0, ''];
        $writes = $this->writeCount(function () use (&$result): void {
            $result = $this->runDemoSeed();
        });

        $this->assertSame(1, $result[0], $result[1]);
        $this->assertSame(0, $writes, 'Fase periksa menolak sebelum menulis apa pun.');
        $this->assertSame(0, DB::table('assets')->count());
        $this->assertSame(0, DB::table('master_items')->count());
        $this->assertSame(0, DB::table('borrowers')->whereNull('internal_tenant_id')->count());

        return [$result[0], $result[1], $writes];
    }

    public function test_dm5_missing_actor_account_is_reported_with_the_fix(): void
    {
        User::query()->where('email', 'inventaris@parokisaya.com')->firstOrFail()->delete();

        [, $output] = $this->runExpectingNoWrites();

        $this->assertStringContainsString('inventaris@parokisaya.com', $output);
        $this->assertStringContainsString('users:staging-accounts', $output);
    }

    public function test_dm5_inactive_actor_account_is_reported(): void
    {
        $admin = User::query()->where('email', 'admin@parokisaya.com')->firstOrFail();
        $admin->is_active = false;
        $admin->save();

        [, $output] = $this->runExpectingNoWrites();

        $this->assertStringContainsString('admin@parokisaya.com nonaktif', $output);
    }

    public function test_dm5_actor_without_a_role_in_the_tenant_is_reported(): void
    {
        $inventaris = User::query()->where('email', 'inventaris@parokisaya.com')->firstOrFail();
        UserTenantRole::query()->where('user_id', $inventaris->id)->delete();

        [, $output] = $this->runExpectingNoWrites();

        $this->assertStringContainsString('Tenant SY: akun pelaku inventaris@parokisaya.com tidak memegang role', $output);
    }

    public function test_dm6_real_asset_in_the_last_processed_tenant_stops_everything_and_stays_untouched(): void
    {
        $ag = $this->tenantId('AG');
        $parent = MasterCategory::query()->where('code', '010')->firstOrFail();
        $sub = MasterCategory::query()->where('parent_id', $parent->id)->where('name', 'Kursi')->firstOrFail();
        $item = MasterItem::factory()->create(['tenant_id' => $ag, 'master_category_id' => $sub->id, 'name' => 'Kursi Gereja Asli']);

        $real = Asset::factory()->create([
            'tenant_id' => $ag,
            'master_category_id' => $parent->id,
            'master_item_id' => $item->id,
            'location_id' => Location::query()->withoutGlobalScopes()->where('tenant_id', $ag)->where('level', 'ruangan')->firstOrFail()->id,
            'division_id' => Division::query()->withoutGlobalScopes()->where('tenant_id', $ag)->firstOrFail()->id,
            'master_status_id' => MasterStatus::query()->where('code', 'BAIK')->firstOrFail()->id,
            'name_note' => 'Kursi gereja asli stasi',
        ]);
        $before = (array) DB::table('assets')->where('id', $real->id)->first();
        $itemsBefore = DB::table('master_items')->count();

        $result = [0, ''];
        $writes = $this->writeCount(function () use (&$result): void {
            $result = $this->runDemoSeed();
        });

        $this->assertSame(1, $result[0], $result[1]);
        $this->assertSame(0, $writes);
        $this->assertStringContainsString('Tenant AG: ada 1 aset tanpa penanda [CONTOH]', $result[1]);
        $this->assertSame(1, DB::table('assets')->count(), 'Tidak ada aset contoh yang terbentuk di tenant mana pun.');
        $this->assertSame($itemsBefore, DB::table('master_items')->count());
        $this->assertSame($before, (array) DB::table('assets')->where('id', $real->id)->first(), 'Aset nyata tidak berubah sekolom pun.');
    }

    public function test_dm6_an_asset_without_a_note_counts_as_real_data(): void
    {
        $sy = $this->tenantId('SY');
        $parent = MasterCategory::query()->where('code', '010')->firstOrFail();
        $sub = MasterCategory::query()->where('parent_id', $parent->id)->where('name', 'Kursi')->firstOrFail();
        $item = MasterItem::factory()->create(['tenant_id' => $sy, 'master_category_id' => $sub->id, 'name' => 'Kursi Tanpa Keterangan']);

        Asset::factory()->create([
            'tenant_id' => $sy,
            'master_category_id' => $parent->id,
            'master_item_id' => $item->id,
            'location_id' => Location::query()->withoutGlobalScopes()->where('tenant_id', $sy)->where('level', 'ruangan')->firstOrFail()->id,
            'division_id' => Division::query()->withoutGlobalScopes()->where('tenant_id', $sy)->firstOrFail()->id,
            'master_status_id' => MasterStatus::query()->where('code', 'BAIK')->firstOrFail()->id,
            'name_note' => null,
        ]);

        $result = $this->runDemoSeed();

        $this->assertSame(1, $result[0], $result[1]);
        $this->assertStringContainsString('Tenant SY: ada 1 aset tanpa penanda [CONTOH]', $result[1]);
        $this->assertSame(1, DB::table('assets')->count());
    }

    /**
     * Aset nyata (tanpa penanda) di tenant `$tenant` yang BUKAN SY, JP, atau AG.
     */
    private function realAssetInAnotherTenant(Tenant $tenant): Asset
    {
        return Asset::factory()->create([
            'tenant_id' => $tenant->id,
            'master_status_id' => MasterStatus::query()->where('code', 'BAIK')->firstOrFail()->id,
            'name_note' => 'Aset nyata tenant lain',
        ]);
    }

    public function test_dm6_a_real_asset_in_a_fourth_tenant_stops_everything(): void
    {
        $fourth = Tenant::factory()->create(['code' => 'ZX']);
        $real = $this->realAssetInAnotherTenant($fourth);
        $before = (array) DB::table('assets')->where('id', $real->id)->first();

        $result = [0, ''];
        $writes = $this->writeCount(function () use (&$result): void {
            $result = $this->runDemoSeed();
        });

        $this->assertSame(1, $result[0], $result[1]);
        $this->assertSame(0, $writes, 'Fase periksa menolak sebelum menulis apa pun.');
        $this->assertStringContainsString('Tenant ZX: ada 1 aset tanpa penanda [CONTOH]', $result[1]);
        $this->assertSame(1, DB::table('assets')->count(), 'Tidak ada aset contoh yang terbentuk di tenant mana pun.');
        $this->assertSame($before, (array) DB::table('assets')->where('id', $real->id)->first());
        $this->assertNull(app(TenantContext::class)->idOrNull(), 'Konteks tenant kembali kosong.');
    }

    public function test_dm6_a_real_asset_in_a_soft_deleted_tenant_stops_everything(): void
    {
        $gone = Tenant::factory()->create(['code' => 'ZY']);
        $this->realAssetInAnotherTenant($gone);
        $gone->delete();

        $result = [0, ''];
        $writes = $this->writeCount(function () use (&$result): void {
            $result = $this->runDemoSeed();
        });

        $this->assertSame(1, $result[0], $result[1]);
        $this->assertSame(0, $writes);
        $this->assertStringContainsString('Tenant ZY (dihapus lunak): ada 1 aset tanpa penanda [CONTOH]', $result[1]);
        $this->assertSame(1, DB::table('assets')->count());
    }

    public function test_dm6_a_fourth_tenant_without_assets_does_not_block_the_run(): void
    {
        Tenant::factory()->create(['code' => 'ZW']);

        [$exit, $output] = $this->runDemoSeed();

        $this->assertSame(0, $exit, $output);
        $this->assertSame(56, DB::table('assets')->count());
    }

    public function test_dm7_a_planned_subcategory_that_requires_a_photo_is_refused_before_any_write(): void
    {
        // Wajib Foto dipasang di Kategori Induk Elektronik; Sub-kategorinya mewarisi (BR-174).
        $parent = MasterCategory::query()->where('code', '030')->firstOrFail();
        $parent->requires_photo = true;
        $parent->save();

        [, $output] = $this->runExpectingNoWrites();

        $this->assertStringContainsString('mewajibkan foto', $output);
        $this->assertStringContainsString('Audio & Sound System', $output);
    }

    public function test_dm8_a_room_code_held_by_a_differently_named_room_is_refused(): void
    {
        $this->actInTenant('SY');
        $balai = Location::query()->where('level', 'utama')->where('code', '20')->firstOrFail();
        Location::query()->create(['parent_id' => $balai->id, 'code' => '20', 'name' => 'Ruang Lain Yang Sudah Ada', 'is_active' => true]);
        app(TenantContext::class)->forget(false);

        [, $output] = $this->runExpectingNoWrites();

        $this->assertStringContainsString('Tenant SY: kode ruangan 20-20 sudah dipakai ruangan lain (Ruang Lain Yang Sudah Ada)', $output);
    }

    public function test_every_finding_is_listed_at_once(): void
    {
        User::query()->where('email', 'inventaris@parokisaya.com')->firstOrFail()->delete();
        $parent = MasterCategory::query()->where('code', '030')->firstOrFail();
        $parent->requires_photo = true;
        $parent->save();

        [, $output] = $this->runExpectingNoWrites();

        $this->assertStringContainsString('inventaris@parokisaya.com tidak ada', $output);
        $this->assertStringContainsString('mewajibkan foto', $output);
        $this->assertStringContainsString('Pemeriksaan sebelum menulis menemukan', $output);
    }

    public function test_an_inactive_tenant_is_refused_before_any_write(): void
    {
        DB::table('tenants')->where('code', 'AG')->update(['is_active' => false]);

        [, $output] = $this->runExpectingNoWrites();

        $this->assertStringContainsString('Tenant AG tidak ada atau nonaktif', $output);
    }

    public function test_an_empty_app_url_is_refused(): void
    {
        config(['app.url' => '']);

        [, $output] = $this->runExpectingNoWrites();

        $this->assertStringContainsString('APP_URL kosong', $output);
    }

    public function test_a_non_https_app_url_is_refused_on_staging(): void
    {
        config(['app.url' => 'http://staging.test']);

        [, $output] = $this->runExpectingNoWrites();

        $this->assertStringContainsString('APP_URL di staging harus diawali https://', $output);
    }
}
