<?php

namespace App\Support\Assets;

use App\Enums\ChildItemType;
use App\Models\Asset;
use App\Models\AssetChildItem;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Collection;

/**
 * Hitungan statistik aset "per set" dan "per biji" (FR-08, BR-73, BR-74,
 * BR-75), checkpoint 4.5b. Tidak disimpan: selalu dihitung saat dibaca, jadi
 * tidak ada angka basi. Belum disambungkan ke Dashboard (masih fixture sampai
 * Fase 10, ADR-0004); disiapkan dan diuji di sini.
 *
 * Rumus (penanda `dihitung_aset_aktif` dibaca dari status, termasuk status yang
 * sudah dibuang, BR-165):
 * - per set = jumlah baris `assets` (selalu aset final; draft ada di tabel lain)
 *   yang status induknya dihitung;
 * - per biji, untuk tiap aset induk yang ikut dihitung: (Benda Sendiri ? 1 : 0)
 *   + jumlah (`quantity`) komponen Tipe B yang statusnya dihitung. Komponen TIDAK
 *   dihitung bila induknya tidak ikut dihitung (keputusan 4.5b). Wadah/Set tanpa
 *   komponen = 0. Tipe A tidak pernah dihitung.
 *
 * Contoh PRD-06: Mobil (Benda Sendiri) + 1 Ban Serep = 2; Set Meja Makan
 * (Wadah/Set) + 2 Kursi Bar + 1 Meja = 3.
 */
class PieceCounter
{
    public function __construct(protected TenantContext $tenant) {}

    /**
     * Per biji satu aset dari komponen yang sudah dimuat; tanpa kueri tambahan
     * bila `status` aset dan tiap komponen sudah dimuat.
     *
     * @param  Collection<int, AssetChildItem>  $componentsB  komponen Tipe B aset ini
     */
    public function forAsset(Asset $asset, Collection $componentsB): int
    {
        if (! $asset->status->dihitung_aset_aktif) {
            return 0;
        }

        $own = $asset->unit_type === Asset::UNIT_BENDA_SENDIRI ? 1 : 0;

        return $own + (int) $componentsB
            ->filter(fn (AssetChildItem $item): bool => $item->type === ChildItemType::B && $item->status?->dihitung_aset_aktif === true)
            ->sum('quantity');
    }

    /**
     * Angka untuk tenant aktif, dalam satu kueri agregat. Kedua sisi join
     * disaring tenant aktif (TenantScope ditambah penyaring eksplisit) dan
     * disamakan lewat `tenant_id`, jadi baris komponen yang `tenant_id`-nya
     * berbeda dari aset tidak pernah ikut terhitung.
     *
     * @return array{sets: int, units: int}
     */
    public function forActiveTenant(): array
    {
        $tenantId = $this->tenant->id();

        $components = AssetChildItem::query()
            ->join('master_statuses as component_statuses', 'component_statuses.id', '=', 'asset_child_items.master_status_id')
            ->where('asset_child_items.tenant_id', $tenantId)
            ->where('asset_child_items.type', ChildItemType::B->value)
            ->where('component_statuses.dihitung_aset_aktif', true)
            ->groupBy('asset_child_items.tenant_id', 'asset_child_items.asset_id')
            ->selectRaw('asset_child_items.tenant_id as tenant_id, asset_child_items.asset_id as asset_id, sum(asset_child_items.quantity) as pieces')
            ->toBase();

        $row = Asset::query()
            ->join('master_statuses as asset_statuses', 'asset_statuses.id', '=', 'assets.master_status_id')
            ->leftJoinSub($components, 'components', fn ($join) => $join
                ->on('components.tenant_id', '=', 'assets.tenant_id')
                ->on('components.asset_id', '=', 'assets.id'))
            ->where('assets.tenant_id', $tenantId)
            ->where('asset_statuses.dihitung_aset_aktif', true)
            ->selectRaw(
                'count(*) as sets, coalesce(sum((case when assets.unit_type = ? then 1 else 0 end) + coalesce(components.pieces, 0)), 0) as units',
                [Asset::UNIT_BENDA_SENDIRI],
            )
            ->toBase()
            ->first();

        return ['sets' => (int) $row->sets, 'units' => (int) $row->units];
    }
}
