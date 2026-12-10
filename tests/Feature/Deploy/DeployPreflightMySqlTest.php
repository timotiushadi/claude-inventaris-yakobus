<?php

namespace Tests\Feature\Deploy;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsDeployPreflight;
use Tests\TestCase;

/**
 * Jalur D, checkpoint D.3 (G-357), P12: `deploy:preflight` dengan pembaca server dan PHP SUNGGUHAN terhadap
 * server uji, jalan di job `concurrency (MySQL)` (8.4) dan `concurrency (MariaDB 12.3)` (grup `mysql`).
 *
 * Bukti utamanya: koneksi aplikasi (init command `config/database.php`) benar-benar menurunkan
 * `innodb_snapshot_isolation` sesi ke 0 di MariaDB. Mutasi "hapus init command" membuat butir 3 GAGAL dan job
 * MariaDB merah. Butir yang bergantung mesin (versi server uji bisa lain di PC pengembang, PHP CI test utama
 * 8.3, ekstensi) tidak dipaksa lulus: hanya butir basis data yang harus sesuai server, dan exit 0 dituntut
 * persis bila seluruh lingkungan memang didukung (job MariaDB: PHP 8.4 dengan semua ekstensi).
 */
#[Group('mysql')]
class DeployPreflightMySqlTest extends TestCase
{
    use RequiresMySqlTestDatabase, RunsDeployPreflight;

    public function test_p12_the_real_probe_reads_the_session_setting_of_the_application_connection(): void
    {
        // Koneksi bawaan sudah `mysql` (penjaga RequiresMySqlTestDatabase); configureDeployment() hanya menyetel konfigurasi aplikasi.
        $this->configureDeployment('staging');

        $version = (string) DB::selectOne('select version() as v')->v;
        $isMaria = stripos($version, 'mariadb') !== false;
        $supported = preg_match($isMaria ? '/^12\.3\./' : '/^8\.4\./', $version) === 1;

        $result = $this->runPreflight();

        // Butir basis data yang tidak bergantung versi mesin uji: wajib lulus di server mana pun yang dipakai test.
        foreach (['1', '4', '5'] as $item) {
            $this->assertSame('OK', $result['status'][$item], "butir {$item}: ".$result['output']);
        }

        // Butir 3: MariaDB WAJIB 0 pada sesi koneksi aplikasi; MySQL dilewati.
        if ($isMaria) {
            $this->assertSame('OK', $result['status']['3'], $result['output']);
            $this->assertStringContainsString('sesi=0', $result['output']);
        } else {
            $this->assertSame('DILEWATI', $result['status']['3'], $result['output']);
        }

        // Butir 2 gagal tepat bila versi server uji bukan yang didukung (PC pengembang boleh MySQL 8.0).
        $this->assertSame(! $supported, in_array('2', $result['failed'], true), $result['output']);

        // Tidak ada kegagalan di luar versi, PHP CLI, dan ekstensi (yang bergantung mesin penguji).
        $this->assertSame([], array_values(array_diff($result['failed'], ['2', '8a', '8b'])), $result['output']);

        // Lingkungan yang seluruhnya didukung (job MariaDB 12.3 dengan PHP 8.4) harus exit 0.
        if ($supported && PHP_VERSION_ID >= 80400 && $result['failed'] === []) {
            $this->assertSame(0, $result['exit'], $result['output']);
        } else {
            $this->assertSame($result['failed'] === [] ? 0 : 1, $result['exit']);
        }
    }
}
