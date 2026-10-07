<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\AssetCustomFieldValueFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Nilai Custom Field satu aset (FR-02, DD-03), checkpoint 4.2a. Nilai selalu
 * teks; tipe datanya dijaga validasi saat finalisasi, mengikuti
 * {@see CategoryCustomField::$data_type}.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $asset_id
 * @property string $category_custom_field_id
 * @property string|null $value
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Asset $asset
 * @property-read CategoryCustomField $field
 */
#[Fillable(['asset_id', 'category_custom_field_id', 'value'])]
class AssetCustomFieldValue extends Model
{
    /** @use HasFactory<AssetCustomFieldValueFactory> */
    use BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'asset_custom_field_values';

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /**
     * Definisi field tetap terbaca walau sudah dibuang (BR-08).
     *
     * @return BelongsTo<CategoryCustomField, $this>
     */
    public function field(): BelongsTo
    {
        return $this->belongsTo(CategoryCustomField::class, 'category_custom_field_id')->withTrashed();
    }
}
