<?php

namespace App\Support\MasterData;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use RuntimeException;

/**
 * Implementasi fixture {@see AssetUsageProvider} -- keputusan K-2 Fase 3,
 * pola ADR-0004. Aktif selama `ASSET_USAGE_DATA_SOURCE=fixture` (lihat
 * `App\Providers\AppServiceProvider`).
 *
 * Data hidup di `database/fixtures/asset-usage/{KODE_TENANT}.php`, beda
 * angka per tenant supaya isolasi tenant teruji sejak Fase 3. Bentuk berkas:
 *
 *     ['master_units' => ['UNIT' => 212, 'SET' => 34], ...]
 *
 * Master yang belum didaftarkan di berkas tenant melempar, tidak dibaca nol:
 * setiap checkpoint yang membangun layar master wajib menambah bagiannya
 * sendiri, supaya angka nol tidak pernah menyamar sebagai "tidak dipakai".
 * Kunci alami yang tidak tercantum di bagian yang sudah terdaftar dibaca nol
 * -- itu memang arti "belum ada aset yang memakainya".
 */
class FixtureAssetUsageProvider implements AssetUsageProvider
{
    /**
     * @var array<string, array<string, array<string, int>>>
     */
    private array $data = [];

    public function __construct(
        protected TenantContext $tenantContext,
    ) {}

    public function countInActiveTenant(string $masterTable, string $naturalKey): int
    {
        return $this->countsInActiveTenant($masterTable)[$naturalKey] ?? 0;
    }

    public function countsInActiveTenant(string $masterTable): array
    {
        return $this->section($this->tenantContext->tenant()->code, $masterTable);
    }

    public function isUsedInAnyTenant(string $masterTable, string $naturalKey): bool
    {
        // Seluruh tenant, termasuk yang dinonaktifkan: aset tenant nonaktif
        // tetap aset yang memakai baris itu.
        $codes = Tenant::query()->withTrashed()->pluck('code');

        foreach ($codes as $code) {
            if (($this->section($code, $masterTable)[$naturalKey] ?? 0) > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, int>
     */
    private function section(string $tenantCode, string $masterTable): array
    {
        $data = $this->tenantData($tenantCode);

        if (! array_key_exists($masterTable, $data)) {
            throw new RuntimeException(
                "Fixture pemakaian aset tenant [{$tenantCode}] belum memuat master [{$masterTable}]. "
                .'Tambahkan bagiannya di berkas fixture tenant itu (ADR-0004, K-2) -- '
                .'tidak dibaca nol diam-diam.'
            );
        }

        return $data[$masterTable];
    }

    /**
     * @return array<string, array<string, int>>
     */
    private function tenantData(string $tenantCode): array
    {
        if (array_key_exists($tenantCode, $this->data)) {
            return $this->data[$tenantCode];
        }

        $path = rtrim((string) config('master_data.asset_usage_fixture_path'), '/')."/{$tenantCode}.php";

        if (! is_file($path)) {
            throw new RuntimeException(
                "Fixture pemakaian aset untuk tenant [{$tenantCode}] tidak ditemukan di [{$path}]. "
                .'Setiap tenant wajib punya berkas fixture sendiri (ADR-0004) -- '
                .'tidak ada fallback ke tenant lain.'
            );
        }

        /** @var array<string, array<string, int>> $loaded */
        $loaded = require $path;

        return $this->data[$tenantCode] = $loaded;
    }
}
