<?php

namespace App\Support\Deploy;

/**
 * Keadaan server basis data yang dibaca {@see DatabaseServerProbe} lewat koneksi APLIKASI (bukan koneksi
 * lain), sehingga setelan sesi yang dipasang init command di `config/database.php` ikut terbaca.
 *
 * `null` pada sebuah nilai berarti variabelnya tidak ada atau tidak terbaca di server ini.
 */
final readonly class ServerFacts
{
    public function __construct(
        public string $version,
        public ?int $sessionSnapshotIsolation,
        public ?int $globalSnapshotIsolation,
        public ?string $defaultRowFormat,
        public ?string $transactionIsolation,
        public ?string $padAttribute,
    ) {}

    public function isMariaDb(): bool
    {
        return stripos($this->version, 'mariadb') !== false;
    }
}
