<?php

namespace App\Support\Transfers;

use App\Models\Asset;
use App\Models\InterTenantTransfer;
use App\Models\User;
use App\Support\Assets\AssetLoanPayload;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Collection;

/**
 * Kondisi "Dalam Proses Hibah Antar Tenant" dan "Tertahan" untuk Daftar Aset, Detail Aset, dan
 * kartu scan (checkpoint 5.6a, BR-170, G-171 butir 3 dan 6), sepola {@see AssetLoanPayload}.
 *
 * SATU kueri per halaman ({@see self::openGrants()}: `inGrantProcess()` untuk semua id aset di
 * halaman, hanya hibah tenant aktif sebagai ASAL), tanpa rumus kedua: penanda memakai
 * {@see TransferLedgerState}. Aset tanpa hibah aktif mendapat kedua penanda `false`.
 *
 * Hanya sisi asal yang punya penanda ini (aset tenant tujuan baru lahir saat diterima, PR-2). `transfer_id`
 * dan tautan F12 hanya dikirim ke pemegang kapabilitas Policy; selain itu null (BA tidak untuk semua peran).
 */
class AssetGrantPayload
{
    public function __construct(protected TenantContext $context) {}

    /**
     * @param  array<int, string>  $assetIds
     * @return Collection<string, InterTenantTransfer> hibah aktif, kunci = id aset asal
     */
    public function openGrants(array $assetIds, bool $withTarget = false): Collection
    {
        if ($assetIds === []) {
            return new Collection;
        }

        return InterTenantTransfer::query()
            ->inGrantProcess()
            ->where('from_tenant_id', $this->context->id())
            ->whereIn('from_asset_id', $assetIds)
            ->when($withTarget, fn ($query) => $query->with(['toTenant' => fn ($tenant) => $tenant->withTrashed()->select('id', 'code')]))
            ->get()
            ->keyBy('from_asset_id');
    }

    /**
     * @return array{grant_in_process: bool, held: bool}
     */
    public function conditions(?InterTenantTransfer $grant): array
    {
        return [
            'grant_in_process' => $grant !== null,
            'held' => $grant !== null && TransferLedgerState::isRowHeld($grant),
        ];
    }

    /**
     * Blok `grant` Detail Aset; null bila tidak ada hibah aktif.
     *
     * @return array{status: string, ba_status: string|null, to_tenant_code: string|null, transfer_id: string|null, href: string|null}|null
     */
    public function detail(User $user, ?InterTenantTransfer $grant): ?array
    {
        if ($grant === null) {
            return null;
        }

        $canOpen = $user->can('viewGrantDocument', $grant);

        return [
            'status' => $grant->status->value,
            'ba_status' => $grant->ba_status?->value,
            'to_tenant_code' => $grant->relationLoaded('toTenant') ? $grant->toTenant->code : null,
            'transfer_id' => $canOpen ? $grant->id : null,
            'href' => $canOpen ? route('grants.show', $grant, absolute: false) : null,
        ];
    }

    /**
     * Hibah aktif satu aset beserta tenant tujuannya (Detail Aset dan kartu scan): dua kueri tetap.
     */
    public function forAsset(Asset $asset): ?InterTenantTransfer
    {
        return $this->openGrants([$asset->id], withTarget: true)->get($asset->id);
    }
}
