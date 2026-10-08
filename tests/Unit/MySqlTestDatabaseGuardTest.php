<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\MySqlTestDatabaseGuard;

/**
 * Logika penjaga nama database test MySQL (checkpoint 4.7b, G-62). Murni
 * string: berjalan di SQLite biasa tanpa menyentuh MySQL.
 */
class MySqlTestDatabaseGuardTest extends TestCase
{
    #[DataProvider('safeNames')]
    public function test_it_accepts_dedicated_test_databases(string $name): void
    {
        MySqlTestDatabaseGuard::assertSafeDatabaseName($name);

        $this->addToAssertionCount(1);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function safeNames(): array
    {
        return [
            'lokal' => ['inventory_yakobus_test'],
            'huruf besar' => ['Inventory_Yakobus_TEST'],
            'nama lain berakhiran _test' => ['apa_saja_test'],
        ];
    }

    #[DataProvider('unsafeNames')]
    public function test_it_refuses_development_or_unmarked_databases(?string $name): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('DITOLAK');

        MySqlTestDatabaseGuard::assertSafeDatabaseName($name);
    }

    /**
     * @return array<string, array{string|null}>
     */
    public static function unsafeNames(): array
    {
        return [
            'database pengembangan' => ['inventory_yakobus'],
            'pengembangan huruf besar dan spasi' => ['  Inventory_Yakobus '],
            'tanpa akhiran' => ['inventory_yakobus_staging'],
            'akhiran tanpa garis bawah' => ['inventorytest'],
            'akhiran di tengah' => ['inventory_test_prod'],
        ];
    }

    #[DataProvider('emptyNames')]
    public function test_it_refuses_an_empty_name(?string $name): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('kosong');

        MySqlTestDatabaseGuard::assertSafeDatabaseName($name);
    }

    /**
     * @return array<string, array{string|null}>
     */
    public static function emptyNames(): array
    {
        return ['null' => [null], 'kosong' => [''], 'spasi' => ['   ']];
    }
}
