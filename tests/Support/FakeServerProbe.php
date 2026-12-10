<?php

namespace Tests\Support;

use App\Support\Deploy\DatabaseServerProbe;
use App\Support\Deploy\ServerFacts;
use Throwable;

/**
 * Pengganti {@see DatabaseServerProbe} untuk test `deploy:preflight` (P1-P11): menyajikan fakta buatan atau
 * melempar pengecualian, tanpa menyentuh server basis data sungguhan.
 */
class FakeServerProbe extends DatabaseServerProbe
{
    /** Berapa kali probe dipanggil (test lingkungan local/testing membuktikan nol). */
    public int $calls = 0;

    public function __construct(private readonly ServerFacts|Throwable $result) {}

    public function probe(?string $connection = null): ServerFacts
    {
        $this->calls++;

        if ($this->result instanceof Throwable) {
            throw $this->result;
        }

        return $this->result;
    }

    /**
     * Fakta server bawaan = MariaDB 11.8.9 yang benar; `$overrides` mengganti sebagian (kunci: version, session,
     * global, rowFormat, isolation, pad). `null` eksplisit dipertahankan.
     *
     * @param  array<string, mixed>  $overrides
     */
    public static function facts(array $overrides = []): ServerFacts
    {
        $value = fn (string $key, mixed $default): mixed => array_key_exists($key, $overrides) ? $overrides[$key] : $default;

        return new ServerFacts(
            version: $value('version', '11.8.9-MariaDB-ubu2404'),
            sessionSnapshotIsolation: $value('session', 0),
            globalSnapshotIsolation: $value('global', 1),
            defaultRowFormat: $value('rowFormat', 'dynamic'),
            transactionIsolation: $value('isolation', 'REPEATABLE-READ'),
            padAttribute: $value('pad', 'PAD SPACE'),
        );
    }

    /** Fakta MySQL 8.4 yang benar (variabel snapshot isolation tidak ada). */
    public static function mysqlFacts(array $overrides = []): ServerFacts
    {
        return self::facts($overrides + ['version' => '8.4.5', 'session' => null, 'global' => null, 'pad' => 'NO PAD']);
    }
}
