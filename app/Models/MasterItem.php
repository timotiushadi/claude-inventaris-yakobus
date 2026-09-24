<?php

namespace App\Models;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Contracts\MasterData\MasterRecord;
use App\Exceptions\ItemStructureException;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\IsMasterData;
use Database\Factories\MasterItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jenis Barang -- level 3 pohon kategori (FR-01, BR-01, BR-10), SCR-L04,
 * checkpoint 3.3b. Milik satu tenant (`BelongsToTenant`); Sub-kategori di
 * atasnya bersama seluruh tenant.
 *
 * Hanya menempel pada Sub-kategori dan tidak dapat pindah ke Sub-kategori
 * lain -- ditolak di event model. Salah taruh: nonaktifkan atau buang lalu
 * buat ulang selama belum dipakai aset.
 *
 * Kunci alami untuk {@see AssetUsageProvider}: `{kode induk}/{nama
 * Sub-kategori}/{nama}`. Karena kuncinya memuat nama, mengganti nama membuat
 * angka fixture terbaca nol sampai Fase 4 -- keterbatasan data contoh, bukan
 * tabel aset sungguhan yang memakai `master_item_id`.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $master_category_id
 * @property string $name
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read MasterCategory $category
 */
#[Fillable(['master_category_id', 'name', 'is_active'])]
class MasterItem extends Model implements MasterRecord
{
    /** @use HasFactory<MasterItemFactory> */
    use BelongsToTenant, HasFactory, HasUuids, IsMasterData;

    protected static function booted(): void
    {
        static::creating(function (MasterItem $item): void {
            $category = MasterCategory::query()->withTrashed()->find($item->master_category_id);

            if ($category === null || $category->level !== MasterCategory::LEVEL_SUB) {
                throw ItemStructureException::subcategoryOnly($item->name);
            }
        });

        static::updating(function (MasterItem $item): void {
            if ($item->isDirty('master_category_id')) {
                throw ItemStructureException::categoryFixed($item->name);
            }
        });
    }

    /**
     * Sub-kategori tetap terbaca walau sudah dibuang (BR-08).
     *
     * @return BelongsTo<MasterCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(MasterCategory::class, 'master_category_id')->withTrashed();
    }

    public function assetUsageKey(): string
    {
        return $this->category->parent?->code.'/'.$this->category->name.'/'.$this->name;
    }
}
