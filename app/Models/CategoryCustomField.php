<?php

namespace App\Models;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Contracts\MasterData\MasterRecord;
use App\Enums\CustomFieldType;
use App\Exceptions\CustomFieldException;
use App\Models\Concerns\IsMasterData;
use App\Models\Concerns\RecordsSharedMasterWrites;
use Database\Factories\CategoryCustomFieldFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Custom Field per kategori (FR-02), SCR-L05, checkpoint 3.3b. Tabel bersama
 * seluruh tenant; didefinisikan di Kategori Induk atau Sub-kategori dan
 * digabung lewat {@see MasterCategory::effectiveCustomFields()} (3.3-C1).
 *
 * Field yang sudah dipakai aset tidak dapat dibuang (BR-09) dan tipe datanya
 * terkunci (keputusan 3.3b-C); nama, urutan, dan wajib/opsional tetap boleh
 * diubah. Penguncian ditolak di event model.
 *
 * Kunci alami untuk {@see AssetUsageProvider}: `{kunci kategori}/{nama field}`
 * -- kunci kategori = kode untuk Kategori Induk, `{kode induk}/{nama Sub}`
 * untuk Sub-kategori.
 *
 * @property string $id
 * @property string $master_category_id
 * @property string $name
 * @property CustomFieldType $data_type
 * @property list<string>|null $options
 * @property bool $is_required
 * @property int $sort_order
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read MasterCategory $category
 */
#[Fillable(['master_category_id', 'name', 'data_type', 'options', 'is_required', 'sort_order', 'is_active'])]
class CategoryCustomField extends Model implements MasterRecord
{
    /** @use HasFactory<CategoryCustomFieldFactory> */
    use HasFactory, HasUuids, IsMasterData, RecordsSharedMasterWrites;

    protected static function booted(): void
    {
        static::updating(function (CategoryCustomField $field): void {
            if ($field->isDirty('data_type') && $field->typeIsLocked()) {
                throw CustomFieldException::typeLocked($field->name);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data_type' => CustomFieldType::class,
            'options' => 'array',
            'is_required' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Kategori tetap terbaca walau sudah dibuang (BR-08).
     *
     * @return BelongsTo<MasterCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(MasterCategory::class, 'master_category_id')->withTrashed();
    }

    public function assetUsageKey(): string
    {
        return $this->category->assetUsageKey().'/'.$this->name;
    }

    /**
     * Tipe data terkunci bila field sudah dipakai aset di tenant mana pun
     * (3.3b-C).
     */
    public function typeIsLocked(): bool
    {
        return $this->isUsedByAssets();
    }
}
