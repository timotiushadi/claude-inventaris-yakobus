<?php

namespace Tests\Feature\Deploy;

use Illuminate\Database\Connectors\MySqlConnector;
use PDO;
use Tests\TestCase;

/**
 * Issue #329 (ADR-0015 butir 9, ROADMAP G-358): sesi aplikasi dipaku REPEATABLE READ lewat kunci
 * `isolation_level` pada koneksi `mysql`, karena server Hostinger mengirim READ-COMMITTED sebagai bawaan global
 * (temuan deploy staging pertama, 3 Desember 2026) sedangkan seluruh bukti kunci proyek mengandaikan
 * REPEATABLE-READ. Test statis ini jalan di suite biasa (SQLite); bukti terhadap server sungguhan ada di
 * {@see SessionIsolationMySqlTest} (grup `mysql`). Mutasi "lepas kunci dari config" merahkan ketiganya.
 */
class SessionIsolationLevelTest extends TestCase
{
    public function test_i1_the_mysql_connection_pins_the_session_to_repeatable_read(): void
    {
        $this->assertSame('REPEATABLE READ', config('database.connections.mysql.isolation_level'));
    }

    public function test_i2_the_pinned_level_is_written_literally_and_not_read_from_the_environment(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 3).'/config/database.php');

        $this->assertSame(1, preg_match_all("/^\s*'isolation_level'\s*=>\s*'REPEATABLE READ',\s*$/m", $source), 'tepat satu kunci isolation_level tetap');
        $this->assertSame(0, preg_match("/'isolation_level'\s*=>[^\n]*env\(/", $source), 'isolation_level tidak boleh dari env');
    }

    public function test_i3_laravel_executes_the_session_statement_first_and_without_the_key_it_executes_none(): void
    {
        $config = config('database.connections.mysql');

        $this->assertSame(
            'SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ;',
            $this->statementsRunOnConnect($config)[0] ?? null,
            'pernyataan pertama yang dijalankan konektor harus mengunci isolasi sesi',
        );

        // Kontrol negatif: tanpa kunci, tidak ada pernyataan isolasi sama sekali (jadi asersi di atas tidak hampa).
        unset($config['isolation_level']);

        $this->assertSame(
            [],
            array_values(array_filter($this->statementsRunOnConnect($config), fn (string $sql): bool => stripos($sql, 'ISOLATION') !== false)),
        );
    }

    public function test_i3b_the_other_session_settings_of_the_connection_are_untouched(): void
    {
        $options = config('database.connections.mysql.options');

        // Init command snapshot isolation MariaDB (ADR-0015 butir 4) tetap ada: dipaku TERPISAH dari isolasi transaksi.
        $this->assertContains('SET @inventory_session = 1 /*M!110600 , SESSION innodb_snapshot_isolation = OFF */', $options);
    }

    /**
     * Menjalankan konfigurasi sesi sungguhan milik Laravel (`MySqlConnector::configureConnection`) terhadap PDO tiruan
     * dan mengembalikan pernyataan yang dikirim, berurutan.
     *
     * @param  array<string, mixed>  $config
     * @return list<string>
     */
    private function statementsRunOnConnect(array $config): array
    {
        $statements = [];

        $pdo = $this->getMockBuilder(PDO::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['exec', 'getAttribute'])
            ->getMock();
        $pdo->method('exec')->willReturnCallback(function (string $sql) use (&$statements): int {
            $statements[] = $sql;

            return 0;
        });
        $pdo->method('getAttribute')->willReturn('8.4.0');

        (new class extends MySqlConnector
        {
            /** @param  array<string, mixed>  $config */
            public function apply(PDO $pdo, array $config): void
            {
                $this->configureConnection($pdo, $config);
            }
        })->apply($pdo, $config);

        return $statements;
    }
}
