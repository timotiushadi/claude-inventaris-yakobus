<?php

namespace Tests\Concerns;

use Tests\Support\MySqlTestDatabaseGuard;

/**
 * Syarat test yang butuh MySQL sungguhan (checkpoint 4.7b, G-62): dilewati
 * (skip) bila koneksi bukan MySQL, dan GAGAL KERAS bila database yang dituju
 * adalah database pengembangan atau namanya tidak berakhiran `_test`
 * ({@see MySqlTestDatabaseGuard}).
 *
 * Penjaga dipasang di `refreshApplication()`, yaitu setelah konfigurasi
 * termuat tetapi SEBELUM trait `DatabaseMigrations`/`RefreshDatabase` sempat
 * menjalankan `migrate:fresh`. Menaruhnya di `setUp` biasa terlambat: migrasi
 * sudah menghapus database.
 */
trait RequiresMySqlTestDatabase
{
    protected function refreshApplication(): void
    {
        parent::refreshApplication();

        $connection = (string) config('database.default');

        if (config("database.connections.{$connection}.driver") !== 'mysql') {
            $this->markTestSkipped('Butuh MySQL sungguhan: SQLite tidak punya penguncian baris FOR UPDATE (ROADMAP §20B, G-61/G-62).');
        }

        MySqlTestDatabaseGuard::assertSafeDatabaseName(config("database.connections.{$connection}.database"));
    }
}
