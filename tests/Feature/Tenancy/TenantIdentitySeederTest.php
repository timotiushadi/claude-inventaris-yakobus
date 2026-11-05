<?php

namespace Tests\Feature\Tenancy;

use App\Models\Tenant;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\TenantIdentitySeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Checkpoint 6.6c-1, T1 sampai T2 -- identitas Penerbit lembar PO per tenant (`address`, `phone`, `logo_path`).
 * Satu-satunya penulisnya `TenantIdentitySeeder`; `TenantSeeder` tidak boleh menimpanya (T1), dan seeder identitas
 * idempoten serta tidak pernah menghapus nilai terisi dengan null (T2). T3 (matriks 3/7/58/183) ada di
 * `PermissionMatrixSeedTest`.
 */
class TenantIdentitySeederTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, array{address: string|null, phone: string|null, logo_path: string|null}>  $identities
     */
    private function seederWith(array $identities): TenantIdentitySeeder
    {
        return new class($identities) extends TenantIdentitySeeder
        {
            /**
             * @param  array<string, array{address: string|null, phone: string|null, logo_path: string|null}>  $identities
             */
            public function __construct(private array $identities) {}

            protected function identities(): array
            {
                return $this->identities;
            }
        };
    }

    /**
     * @return array<string, array{address: string|null, phone: string|null, logo_path: string|null}>
     */
    private function sample(): array
    {
        return [
            'SY' => ['address' => "Jl. Uji SY No. 1\nKota Uji", 'phone' => '(021) 555-0001', 'logo_path' => 'images/tenant-logos/sy.png'],
            'JP' => ['address' => 'Jl. Uji JP No. 2', 'phone' => null, 'logo_path' => null],
        ];
    }

    public function test_columns_exist_and_are_nullable_with_the_documented_lengths(): void
    {
        $tenantColumns = collect(Schema::getColumns('tenants'))->keyBy('name');

        // SQLite tidak melaporkan panjang varchar; panjang persisnya dibuktikan M102 di MySQL.
        foreach (['address', 'phone', 'logo_path'] as $column) {
            $this->assertTrue($tenantColumns->has($column), "tenants.{$column} harus ada");
            $this->assertTrue($tenantColumns[$column]['nullable']);
            $this->assertSame('varchar', $tenantColumns[$column]['type_name']);
        }

        $phone = collect(Schema::getColumns('partners'))->firstWhere('name', 'phone');
        $this->assertNotNull($phone);
        $this->assertTrue($phone['nullable']);
        $this->assertSame('varchar', $phone['type_name']);
    }

    /**
     * T1.
     */
    public function test_t1_rerunning_the_tenant_seeder_keeps_the_identity_intact(): void
    {
        $this->seed(TenantSeeder::class);
        $sy = Tenant::query()->where('code', 'SY')->firstOrFail();
        $sy->update(['address' => 'Jl. Isi Pemilik 9', 'phone' => '021-999', 'logo_path' => 'images/tenant-logos/sy.png']);

        $this->seed(TenantSeeder::class);

        $fresh = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->assertSame(['Jl. Isi Pemilik 9', '021-999', 'images/tenant-logos/sy.png'], [$fresh->address, $fresh->phone, $fresh->logo_path]);
        $this->assertSame(3, Tenant::query()->count());
    }

    /**
     * T2.
     */
    public function test_t2_the_identity_seeder_is_idempotent_and_touches_only_the_identity_columns(): void
    {
        $this->seed(TenantSeeder::class);
        $before = Tenant::query()->orderBy('code')->get()->map->only(['code', 'name', 'type', 'color_token', 'is_active'])->all();

        $seeder = $this->seederWith($this->sample());
        $seeder->run();
        $once = Tenant::query()->orderBy('code')->get(['code', 'address', 'phone', 'logo_path'])->toArray();
        $seeder->run();
        $twice = Tenant::query()->orderBy('code')->get(['code', 'address', 'phone', 'logo_path'])->toArray();

        $this->assertSame($once, $twice);
        $this->assertSame($before, Tenant::query()->orderBy('code')->get()->map->only(['code', 'name', 'type', 'color_token', 'is_active'])->all());
        $this->assertSame(3, Tenant::query()->count());

        $byCode = Tenant::query()->get()->keyBy('code');
        $this->assertSame(["Jl. Uji SY No. 1\nKota Uji", '(021) 555-0001', 'images/tenant-logos/sy.png'], [$byCode['SY']->address, $byCode['SY']->phone, $byCode['SY']->logo_path]);
        $this->assertSame(['Jl. Uji JP No. 2', null, null], [$byCode['JP']->address, $byCode['JP']->phone, $byCode['JP']->logo_path]);
        $this->assertSame([null, null, null], [$byCode['AG']->address, $byCode['AG']->phone, $byCode['AG']->logo_path], 'Tenant tanpa entri tidak disentuh.');
    }

    public function test_t2_a_null_in_the_seeder_never_erases_a_filled_value_and_an_unknown_code_creates_nothing(): void
    {
        $this->seed(TenantSeeder::class);
        Tenant::query()->where('code', 'SY')->firstOrFail()->update(['address' => 'Terisi pemilik', 'phone' => '021-1', 'logo_path' => 'images/tenant-logos/sy.png']);

        $this->seederWith(['SY' => ['address' => null, 'phone' => null, 'logo_path' => null], 'ZZ' => ['address' => 'Tak ada', 'phone' => null, 'logo_path' => null]])->run();

        $sy = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->assertSame(['Terisi pemilik', '021-1', 'images/tenant-logos/sy.png'], [$sy->address, $sy->phone, $sy->logo_path]);
        $this->assertSame(3, DB::table('tenants')->count());
        $this->assertNull(DB::table('tenants')->where('code', 'ZZ')->first());
    }

    public function test_the_default_seeder_fills_sy_from_the_owner_and_leaves_jp_and_ag_null_via_the_database_seeder(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $byCode = Tenant::query()->get()->keyBy('code');
        $this->assertSame(['Puri Widya Kencana Blok LL01, Citraland, Surabaya', '0317412800', 'images/tenant-logos/sy.png'], [$byCode['SY']->address, $byCode['SY']->phone, $byCode['SY']->logo_path]);

        foreach (['JP', 'AG'] as $code) {
            $this->assertSame([null, null, null], [$byCode[$code]->address, $byCode[$code]->phone, $byCode[$code]->logo_path], "{$code} belum diberikan pemilik.");
        }

        $this->assertSame(3, Tenant::query()->count());
    }
}
