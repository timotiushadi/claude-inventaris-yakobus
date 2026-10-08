<?php

namespace Tests\Support;

use RuntimeException;

/**
 * Penjaga nama database untuk test MySQL (checkpoint 4.7b, G-62).
 *
 * `phpunit.xml` memakai `<env>` tanpa `force="true"`, jadi nilai dari shell
 * menang dan `DB_DATABASE=inventory_yakobus php artisan test --group=mysql`
 * akan menjalankan `migrate:fresh` di database PENGEMBANGAN. Kelas ini
 * menolak itu: nama wajib berakhiran `_test` dan tidak boleh sama dengan
 * database pengembangan. Ia murni logika string supaya dapat diuji tanpa MySQL.
 */
final class MySqlTestDatabaseGuard
{
    /** Database pengembangan: tidak boleh disentuh test mana pun. */
    public const DEVELOPMENT_DATABASE = 'inventory_yakobus';

    /** Akhiran wajib nama database uji. */
    public const REQUIRED_SUFFIX = '_test';

    /**
     * @throws RuntimeException bila nama database tidak aman dipakai test
     */
    public static function assertSafeDatabaseName(?string $name): void
    {
        $normalized = strtolower(trim((string) $name));

        if ($normalized === '') {
            throw new RuntimeException('Nama database uji MySQL kosong. Setel DB_DATABASE ke database berakhiran "_test" (mis. inventory_yakobus_test).');
        }

        if ($normalized === self::DEVELOPMENT_DATABASE) {
            throw new RuntimeException(sprintf('DITOLAK: test MySQL diarahkan ke database pengembangan "%s". Test ini menjalankan migrate:fresh dan menghapus seluruh isinya. Pakai DB_DATABASE=inventory_yakobus_test.', $name));
        }

        if (! str_ends_with($normalized, self::REQUIRED_SUFFIX)) {
            throw new RuntimeException(sprintf('DITOLAK: nama database uji "%s" tidak berakhiran "%s". Test MySQL hanya boleh berjalan di database yang jelas-jelas khusus uji.', $name, self::REQUIRED_SUFFIX));
        }
    }
}
