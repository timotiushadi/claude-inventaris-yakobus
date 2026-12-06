<?php

namespace Tests\Feature\DemoData;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsDemoWorld;
use Tests\TestCase;

/**
 * Pintu `demo:seed` (jalur D, checkpoint D.3d, G-360; katalog DM1 sampai DM4 dan DM9): perintah ditolak dengan
 * kode keluar 1 dan NOL tulisan bila flag atau lingkungan tidak cocok, atau bila jalan lain memegang kunci.
 * Pintu itu pintu akun latihan yang SAMA (dua sumber lingkungan, flag harus boolean asli `true`). DM4 adalah
 * kontrol positif: dengan data awal yang sama persis, pintu terbuka menulis 56 aset; tanpa itu penolakan
 * di test lain tidak membuktikan apa-apa.
 */
class DemoSeedGateTest extends TestCase
{
    use BuildsDemoWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareDemoWorld();
    }

    /**
     * Jalankan perintah dan pastikan ia ditolak tanpa satu pun INSERT/UPDATE/DELETE.
     */
    private function assertRefusedWithoutWrites(string $messagePart): void
    {
        $result = [0, ''];
        $writes = $this->writeCount(function () use (&$result): void {
            $result = $this->runDemoSeed();
        });

        $this->assertSame(1, $result[0]);
        $this->assertStringContainsString($messagePart, $result[1]);
        $this->assertSame(0, $writes, 'Pintu tertutup tidak boleh menulis apa pun.');
        $this->assertSame(0, DB::table('assets')->count());
        $this->assertSame(0, DB::table('master_items')->count());
    }

    public function test_dm4_open_gate_writes_the_demo_data(): void
    {
        [$exit, $output] = $this->runDemoSeed();

        $this->assertSame(0, $exit, $output);
        $this->assertSame(56, DB::table('assets')->count());
    }

    public function test_dm1_flag_off_is_refused_without_writes(): void
    {
        config(['inventory.demo_accounts.enabled' => false]);

        $this->assertRefusedWithoutWrites('INVENTORY_DEMO_ACCOUNTS');
    }

    public function test_dm2_production_is_refused_without_writes(): void
    {
        $this->useEnvironment('production');

        $this->assertRefusedWithoutWrites('staging');
    }

    public function test_dm3_cli_env_option_cannot_bypass_the_config_environment(): void
    {
        // `--env=staging` mengubah lingkungan aplikasi tetapi tidak config('app.env').
        $this->app['env'] = 'staging';
        config(['app.env' => 'production']);

        $this->assertRefusedWithoutWrites('staging');
    }

    public function test_dm3b_config_staging_alone_is_refused_when_the_application_environment_differs(): void
    {
        $this->app['env'] = 'production';
        config(['app.env' => 'staging']);

        $this->assertRefusedWithoutWrites('staging');
    }

    public function test_dm3c_flag_must_be_a_real_boolean_true(): void
    {
        foreach (['true', 1, '1', 'yes'] as $loose) {
            config(['inventory.demo_accounts.enabled' => $loose]);

            $this->assertRefusedWithoutWrites('INVENTORY_DEMO_ACCOUNTS');
        }
    }

    public function test_dm3d_testing_environment_is_refused_without_writes(): void
    {
        $this->useEnvironment('testing');

        $this->assertRefusedWithoutWrites('staging');
    }

    public function test_dm9_a_second_run_is_refused_while_the_lock_is_held(): void
    {
        $lock = Cache::lock('demo:seed', 60);
        $this->assertTrue($lock->get());

        try {
            $this->assertRefusedWithoutWrites('sedang berjalan');
        } finally {
            $lock->release();
        }

        // Kunci dilepas sesudah jalan: perintah berikutnya jalan normal (kontrol positif DM9).
        [$exit] = $this->runDemoSeed();
        $this->assertSame(0, $exit);

        $again = Cache::lock('demo:seed', 60);
        $this->assertTrue($again->get(), 'Kunci dilepas sesudah perintah selesai.');
        $again->release();
    }
}
