<?php

namespace Tests\Fixtures\Support;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Support\Tenancy\TenantContext;

/**
 * Test double {@see AssetUsageProvider} untuk master semu `test_*_masters`
 * (pola dasar checkpoint 3.1), yang tabel pemakainya tidak ada. Dipasang lewat
 * `$this->app->instance(AssetUsageProvider::class, ...)` -- larangan stub
 * ADR-0004 berlaku untuk kode aplikasi, bukan untuk test.
 *
 * Jawaban diisi test per id baris: berapa pemakaian di tenant aktif, dan
 * apakah baris dipakai di tenant lain.
 */
class ArrayAssetUsageProvider implements AssetUsageProvider
{
    /**
     * @var array<string, array<string, int>>
     */
    private array $activeTenantCounts = [];

    /**
     * @var array<string, array<string, true>>
     */
    private array $usedElsewhere = [];

    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    /**
     * Baris dipakai `$count` aset di tenant aktif (otomatis ikut dianggap
     * "dipakai di tenant mana pun").
     */
    public function useInActiveTenant(string $masterTable, string $recordId, int $count = 1): self
    {
        $this->activeTenantCounts[$masterTable][$recordId] = $count;

        return $this;
    }

    /**
     * Baris dipakai hanya di tenant lain.
     */
    public function useInAnotherTenant(string $masterTable, string $recordId): self
    {
        $this->usedElsewhere[$masterTable][$recordId] = true;

        return $this;
    }

    public function countInActiveTenant(string $masterTable, string $recordId): int
    {
        return $this->countsInActiveTenant($masterTable)[$recordId] ?? 0;
    }

    public function countsInActiveTenant(string $masterTable): array
    {
        $this->tenantContext->id();

        return $this->activeTenantCounts[$masterTable] ?? [];
    }

    public function isUsedInAnyTenant(string $masterTable, string $recordId): bool
    {
        return isset($this->usedElsewhere[$masterTable][$recordId])
            || ($this->activeTenantCounts[$masterTable][$recordId] ?? 0) > 0;
    }
}
