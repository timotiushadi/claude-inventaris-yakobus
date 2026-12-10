<?php

namespace Tests\Feature\Deploy;

use App\Models\Borrower;
use App\Models\Donor;
use App\Models\Location;
use App\Models\MasterStatus;
use App\Models\Partner;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TransferReason;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Jalur D, checkpoint D.4b (G-363; keputusan pemilik P2 dan Q6), SD1-SD8: `db:seed` di production menanam data acuan
 * tetapi TIDAK Mitra dan Donatur contoh; local, testing, dan staging tidak berubah.
 *
 * Jebakan yang dijaga: di production `db:seed` tanpa `--force` meminta konfirmasi lalu batal diam-diam, sehingga
 * "0 Mitra" akan lulus palsu. Karena itu setiap jalan memakai `--force`, menuntut exit 0, dan memeriksa data acuan.
 */
class ProductionSeedTest extends TestCase
{
    use RefreshDatabase;

    /** Pasang lingkungan di KEDUA sumber yang dibaca pintu data contoh. */
    private function useEnvironment(string $environment, ?string $configured = null): void
    {
        $this->app['env'] = $environment;
        config(['app.env' => $configured ?? $environment]);
    }

    private function seedDatabase(?string $class = null): string
    {
        $exit = Artisan::call('db:seed', ['--force' => true] + ($class === null ? [] : ['--class' => $class]));
        $output = Artisan::output();

        $this->assertSame(0, $exit, $output);

        return $output;
    }

    /**
     * @return array{partners: int, donors: int}
     */
    private function sampleCounts(): array
    {
        return ['partners' => Partner::withTrashed()->count(), 'donors' => Donor::withTrashed()->count()];
    }

    private function assertReferenceData(): void
    {
        $this->assertSame(
            [3, 7, 58, 183],
            [Tenant::query()->count(), Role::query()->count(), Permission::query()->count(), DB::table('role_permissions')->count()],
        );
        $this->assertSame(8, MasterStatus::query()->count());
        $this->assertSame(3, Location::query()->withoutGlobalScopes()->whereNull('parent_id')->where('code', Location::CODE_UNKNOWN)->count());

        foreach (Tenant::query()->get() as $tenant) {
            $this->assertSame(10, TransferReason::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count(), $tenant->code);
            $this->assertSame(2, Borrower::withoutGlobalScopes()->where('tenant_id', $tenant->id)->whereNotNull('internal_tenant_id')->count(), $tenant->code);
        }
    }

    public function test_sd1_the_testing_environment_still_gets_the_sample_partners_and_donors(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertReferenceData();
        $this->assertSame(['CV Berkah Teknik', 'Toko Sumber Rejeki'], Partner::withTrashed()->orderBy('name')->pluck('name')->all());
        $this->assertSame(['Bapak Hartono', 'Keluarga Santoso'], Donor::withTrashed()->orderBy('name')->pluck('name')->all());
    }

    public function test_sd2_production_gets_the_reference_data_without_any_sample_partner_or_donor(): void
    {
        $this->useEnvironment('production');

        $output = $this->seedDatabase();

        $this->assertReferenceData();
        $this->assertSame(['partners' => 0, 'donors' => 0], $this->sampleCounts());
        $this->assertStringContainsString('Data contoh Mitra dan Donatur dilewati', $output);
        // Cabang di SampleMasterSeeder sendiri yang berhenti: seeder anaknya tidak dipanggil sama sekali.
        $this->assertStringNotContainsString('PartnerSeeder', $output);
        $this->assertStringNotContainsString('DonorSeeder', $output);
    }

    public function test_sd3_staging_keeps_the_sample_partners_and_donors(): void
    {
        $this->useEnvironment('staging');

        $output = $this->seedDatabase();

        $this->assertSame(['partners' => 2, 'donors' => 2], $this->sampleCounts());
        $this->assertStringContainsString('PartnerSeeder', $output);
        $this->assertStringNotContainsString('dilewati', $output);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function disagreeingEnvironments(): array
    {
        return [
            '--env=staging di server produksi' => ['staging', 'production'],
            'kebalikannya' => ['production', 'staging'],
        ];
    }

    #[DataProvider('disagreeingEnvironments')]
    public function test_sd4_both_environment_sources_must_agree(string $application, string $configured): void
    {
        $this->useEnvironment($application, $configured);

        $this->seedDatabase();

        $this->assertReferenceData();
        $this->assertSame(['partners' => 0, 'donors' => 0], $this->sampleCounts());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function misspelledEnvironments(): array
    {
        return ['prod' => ['prod'], 'huruf besar' => ['Production'], 'kosong' => ['']];
    }

    #[DataProvider('misspelledEnvironments')]
    public function test_sd5_an_unknown_environment_name_does_not_open_the_sample_data(string $environment): void
    {
        $this->useEnvironment($environment);

        $this->seedDatabase();

        $this->assertReferenceData();
        $this->assertSame(['partners' => 0, 'donors' => 0], $this->sampleCounts());
    }

    /**
     * @return array<string, array{0: string, 1: array{partners: int, donors: int}}>
     */
    public static function directSeederClasses(): array
    {
        return [
            'SampleMasterSeeder' => ['SampleMasterSeeder', ['partners' => 2, 'donors' => 2]],
            'PartnerSeeder' => ['PartnerSeeder', ['partners' => 2, 'donors' => 0]],
            'DonorSeeder' => ['DonorSeeder', ['partners' => 0, 'donors' => 2]],
        ];
    }

    /**
     * @param  array{partners: int, donors: int}  $staging
     */
    #[DataProvider('directSeederClasses')]
    public function test_sd6_naming_a_sample_seeder_directly_writes_nothing_in_production(string $class, array $staging): void
    {
        $this->useEnvironment('production');

        $this->seedDatabase($class);

        $this->assertSame(['partners' => 0, 'donors' => 0], $this->sampleCounts());

        // Kontrol positif: perintah yang sama sungguh menulis di staging, jadi nol di atas bukan karena --class diabaikan.
        $this->useEnvironment('staging');
        $this->seedDatabase($class);

        $this->assertSame($staging, $this->sampleCounts());
    }

    public function test_sd7_seeding_production_twice_changes_nothing(): void
    {
        $this->useEnvironment('production');
        // Seluruh tabel yang ditulis db:seed, bukan hanya yang disebut test lain.
        $counts = function (): array {
            $counts = [];

            foreach (Schema::getTableListing(schemaQualified: false) as $table) {
                $counts[$table] = DB::table($table)->count();
            }

            return $counts;
        };

        $this->seedDatabase();
        $first = $counts();
        $this->seedDatabase();

        $this->assertSame($first, $counts());
        $this->assertSame(['partners' => 0, 'donors' => 0], $this->sampleCounts());
    }

    public function test_sd8_the_reference_seeder_keeps_the_old_order_and_the_sample_seeder_holds_only_the_sample_data(): void
    {
        $this->assertSame([
            'TenantSeeder',
            'TenantIdentitySeeder',
            'RoleSeeder',
            'PermissionSeeder',
            'RolePermissionSeeder',
            'MasterUnitSeeder',
            'MasterStatusSeeder',
            'MasterConsumableKeywordSeeder',
            'MasterCategorySeeder',
            'CategoryCustomFieldSeeder',
            'TenantMasterSeeder',
            'LocationSeeder',
        ], $this->calledSeeders('ReferenceDataSeeder'));
        $this->assertSame(['PartnerSeeder', 'DonorSeeder'], $this->calledSeeders('SampleMasterSeeder'));
        $this->assertSame(['ReferenceDataSeeder', 'SampleMasterSeeder'], $this->calledSeeders('DatabaseSeeder'));
    }

    /**
     * Kelas yang disebut di dalam `$this->call([...])` sebuah seeder, berurutan.
     *
     * @return list<string>
     */
    private function calledSeeders(string $seeder): array
    {
        $source = (string) file_get_contents(database_path("seeders/{$seeder}.php"));

        $this->assertSame(1, preg_match_all('/\$this->call\(\[(.*?)\]\)/s', $source, $calls), "{$seeder}: tepat satu panggilan call()");
        preg_match_all('/(\w+)::class/', $calls[1][0], $classes);

        return $classes[1];
    }
}
