<?php

namespace Tests\Feature\Deploy;

use App\Exceptions\WebHealthException;
use App\Support\Deploy\PhpRuntime;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsDeployPreflight;
use Tests\Support\FakePhpRuntime;
use Tests\TestCase;

/**
 * Jalur D, checkpoint D.4a (G-362), H8: pemeriksaan kesehatan web dengan probe SUNGGUHAN terhadap server uji, jalan di
 * job `concurrency (MySQL)` (8.4) dan `concurrency (MariaDB 11.8)` (grup `mysql`). Hanya runtime PHP yang diganti
 * (versi 8.4 dan `zend.exception_ignore_args` sesuai kasus), karena CI test utama memakai PHP 8.3 dan php.ini mesin
 * penguji tidak dijamin. Bukti utamanya: koneksi aplikasi (init command dan `isolation_level` di `config/database.php`)
 * benar-benar menghasilkan butir 1, 3, dan 5 yang LULUS di server sungguhan: mutasi "hapus init command" membuat
 * `/up` 500 di MariaDB (butir 3), dan mutasi "hapus isolation_level" membuatnya 500 di server yang bawaannya
 * READ-COMMITTED (butir 5).
 */
#[Group('mysql')]
class WebHealthCheckMySqlTest extends TestCase
{
    use RequiresMySqlTestDatabase, RunsDeployPreflight;

    /** @var list<array<string, mixed>> */
    private array $reported = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->app['env'] = 'production';
        $this->configureDeployment('production');

        Log::listen(function (MessageLogged $event): void {
            if (($event->context['exception'] ?? null) instanceof WebHealthException) {
                $this->reported[] = $event->context;
            }
        });
    }

    public function test_h8_the_real_server_passes_items_1_3_and_5_so_the_health_page_is_up(): void
    {
        $this->app->instance(PhpRuntime::class, new FakePhpRuntime);

        $this->get('/up')->assertOk();
        $this->assertSame([], $this->reported);
    }

    public function test_h8b_with_the_real_server_only_the_wrong_php_setting_fails_the_health_page(): void
    {
        $this->app->instance(PhpRuntime::class, new FakePhpRuntime(exceptionIgnoreArgs: '0'));

        $this->get('/up')->assertStatus(500);

        $this->assertCount(1, $this->reported);
        $this->assertSame(['10'], $this->reported[0]['failed_items'], 'butir 1, 3, 5 lulus di server sungguhan; hanya butir 10 yang gagal');
    }
}
