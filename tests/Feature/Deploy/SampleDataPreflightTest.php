<?php

namespace Tests\Feature\Deploy;

use App\Support\Deploy\SampleDataFacts;
use App\Support\Deploy\SampleDataProbe;
use App\Support\Users\InitialAccountProvisioner;
use Database\Seeders\DonorSeeder;
use Database\Seeders\PartnerSeeder;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\RunsDeployPreflight;
use Tests\Support\FakePhpRuntime;
use Tests\Support\FakeSampleDataProbe;
use Tests\Support\FakeServerProbe;
use Tests\TestCase;

/**
 * Jalur D, checkpoint D.4c (G-365, keputusan pemilik Q2 = B), P40-P45: butir 15 `deploy:preflight`. Di production tidak
 * boleh ada akun latihan staging, aset berpenanda `[CONTOH]`, maupun Mitra dan Donatur contoh (basis data staging yang
 * salah terpasang di `shared/.env` produksi). Keluaran dibaca di log Actions repo PUBLIK: HANYA jumlah, tidak pernah
 * surel, nama, atau pesan galat. Pembaca sungguhan diuji di {@see SampleDataProbeTest}; di sini probe diganti.
 *
 * Sengaja TANPA `RefreshDatabase`, sama dengan {@see ProductionPreflightTest}.
 */
class SampleDataPreflightTest extends TestCase
{
    use RunsDeployPreflight;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureDeployment('production');
        $this->useServer(FakeServerProbe::facts());
        $this->usePhp(new FakePhpRuntime);
    }

    /**
     * @return array<string, array{0: SampleDataFacts, 1: string}>
     */
    public static function traces(): array
    {
        return [
            'akun latihan' => [new SampleDataFacts(3, 0, 0), 'akun latihan=3, aset contoh=0, mitra dan donatur contoh=0'],
            'aset contoh' => [new SampleDataFacts(0, 12, 0), 'akun latihan=0, aset contoh=12, mitra dan donatur contoh=0'],
            'Mitra atau Donatur contoh' => [new SampleDataFacts(0, 0, 4), 'akun latihan=0, aset contoh=0, mitra dan donatur contoh=4'],
        ];
    }

    #[DataProvider('traces')]
    public function test_p40_any_sample_data_trace_fails_item_15_in_production_with_counts_only(SampleDataFacts $facts, string $detail): void
    {
        $this->useSampleData(new FakeSampleDataProbe($facts));

        $result = $this->runPreflight();

        $this->assertSame('GAGAL', $result['status']['15'], $result['output']);
        $this->assertSame(['15'], $result['failed'], $result['output']);
        $this->assertSame(1, $result['exit']);
        $this->assertStringContainsString($detail, $result['output']);
    }

    public function test_p41_a_clean_production_database_passes_item_15_and_the_probe_really_ran(): void
    {
        $probe = new FakeSampleDataProbe;
        $this->useSampleData($probe);

        $result = $this->runPreflight();

        $this->assertSame('OK', $result['status']['15'], $result['output']);
        $this->assertSame([], $result['failed']);
        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertSame(1, $probe->calls, 'probe dipanggil tepat sekali');
    }

    public function test_p42_outside_production_item_15_is_skipped_without_touching_the_probe(): void
    {
        $probe = new FakeSampleDataProbe(new SampleDataFacts(9, 9, 9));
        $this->configureDeployment('staging');
        $this->useSampleData($probe);

        $result = $this->runPreflight();

        $this->assertSame('DILEWATI', $result['status']['15'], $result['output']);
        $this->assertSame([], $result['failed']);
        $this->assertSame(0, $probe->calls, 'staging tidak membaca tabel apa pun');
        $this->assertStringNotContainsString('akun latihan=', $result['output']);
    }

    public function test_p42b_expecting_production_is_enough_to_read_the_traces(): void
    {
        $probe = new FakeSampleDataProbe(new SampleDataFacts(1, 0, 0));
        $this->configureDeployment('staging');
        $this->useSampleData($probe);

        $result = $this->runPreflight(['--expect-env' => 'production']);

        $this->assertSame('GAGAL', $result['status']['15'], $result['output']);
        $this->assertSame(1, $probe->calls);
    }

    public function test_p43_tables_that_do_not_exist_yet_count_as_zero_with_the_real_probe(): void
    {
        // Pembaca sungguhan di atas SQLite memori TANPA migrasi: preflight berjalan sebelum migrasi pertama.
        config(['database.default' => 'sqlite']);
        $this->app->forgetInstance(SampleDataProbe::class);
        $this->app->singleton(SampleDataProbe::class);

        $result = $this->runPreflight();

        $this->assertSame('OK', $result['status']['15'], $result['output']);
        $this->assertStringContainsString('akun latihan=0, aset contoh=0, mitra dan donatur contoh=0', $result['output']);
    }

    public function test_p44_an_unreadable_database_fails_item_15_in_production_without_leaking_the_error(): void
    {
        $secret = 'SQLSTATE[HY000] Access denied for user rahasia@10.1.2.3 password=kuncirahasia';
        $this->useSampleData(new FakeSampleDataProbe(new RuntimeException($secret, 1045)));

        $result = $this->runPreflight();

        $this->assertSame('GAGAL', $result['status']['15'], $result['output']);
        $this->assertStringContainsString('kode galat 1045', $result['output']);
        $this->assertStringNotContainsString('rahasia', $result['output']);
        $this->assertStringNotContainsString('SQLSTATE', $result['output']);
    }

    public function test_p45_the_output_never_names_an_account_or_a_sample_record(): void
    {
        $this->useSampleData(new FakeSampleDataProbe(new SampleDataFacts(7, 3, 4)));

        $output = $this->runPreflight()['output'];

        foreach ([...InitialAccountProvisioner::demoEmails(), ...PartnerSeeder::sampleNames(), ...DonorSeeder::sampleNames(), InitialAccountProvisioner::DEMO_DOMAIN] as $leak) {
            $this->assertStringNotContainsString($leak, $output);
        }

        $this->assertStringContainsString('akun latihan=7, aset contoh=3, mitra dan donatur contoh=4', $output);
    }
}
