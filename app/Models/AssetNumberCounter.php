<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Support\Assets\AssetNumberIssuer;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Penghitung nomor urut aset per tenant + Kategori Induk (BR-12, BR-13, DD-02,
 * DD-27, ADR-0007 D-06), checkpoint 4.1.
 *
 * Tidak pernah dibuat atau diubah langsung; satu-satunya penulis adalah
 * {@see AssetNumberIssuer}, yang mengambil barisnya dengan penguncian baris di
 * dalam transaksi. Nilai `last_number` hanya naik -- nomor yang sudah terbit lalu
 * batal menjadi nomor kosong permanen (BR-12).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $master_category_id
 * @property int $last_number
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read MasterCategory $category
 */
#[Fillable(['master_category_id', 'last_number'])]
class AssetNumberCounter extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'asset_number_counters';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_number' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<MasterCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(MasterCategory::class, 'master_category_id')->withTrashed();
    }
}
