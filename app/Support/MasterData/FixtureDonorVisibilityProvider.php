<?php

namespace App\Support\MasterData;

use App\Contracts\MasterData\DonorVisibilityProvider;
use App\Support\Tenancy\TenantContext;
use RuntimeException;

/**
 * Implementasi fixture {@see DonorVisibilityProvider} -- checkpoint 3.5, pola
 * ADR-0004. Aktif selama `DONOR_VISIBILITY_DATA_SOURCE=fixture` (lihat
 * `App\Providers\AppServiceProvider`).
 *
 * SY tidak dibatasi (BR-151) -- dijawab tanpa menyentuh berkas fixture.
 * Stasi/Kapel dijawab dari `database/fixtures/donor-visibility/{KODE}.php`,
 * berisi daftar nama donatur yang tercatat pernah menyumbang aset ke tenant
 * itu:
 *
 *     ['Keluarga Santoso', 'Bapak Hartono', ...]
 *
 * Berkas tenant yang tidak ditemukan melempar, tidak dibaca kosong diam-diam
 * -- setiap tenant yang dibatasi wajib punya berkas sendiri.
 */
class FixtureDonorVisibilityProvider implements DonorVisibilityProvider
{
    /**
     * @var array<string, list<string>>
     */
    private array $data = [];

    public function __construct(
        protected TenantContext $tenantContext,
    ) {}

    public function isVisibleInActiveTenant(string $naturalKey): bool
    {
        $tenant = $this->tenantContext->tenant();

        if ($tenant->code === 'SY') {
            return true;
        }

        return in_array($naturalKey, $this->keysFor($tenant->code), true);
    }

    /**
     * @return list<string>
     */
    private function keysFor(string $tenantCode): array
    {
        if (array_key_exists($tenantCode, $this->data)) {
            return $this->data[$tenantCode];
        }

        $path = rtrim((string) config('master_data.donor_visibility_fixture_path'), '/')."/{$tenantCode}.php";

        if (! is_file($path)) {
            throw new RuntimeException(
                "Fixture visibilitas donatur untuk tenant [{$tenantCode}] tidak ditemukan di [{$path}]. "
                .'Setiap tenant yang dibatasi BR-151 wajib punya berkas fixture sendiri (ADR-0004).'
            );
        }

        /** @var list<string> $loaded */
        $loaded = require $path;

        return $this->data[$tenantCode] = $loaded;
    }
}
