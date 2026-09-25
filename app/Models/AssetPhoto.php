<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Foto aset (NFR-03, DD-06), checkpoint 4.2a. `path` relatif pada disk
 * `public` (AD-09). Satu foto per aset ditandai `is_primary`.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $asset_id
 * @property string $path
 * @property bool $is_primary
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Asset $asset
 */
#[Fillable(['asset_id', 'path', 'is_primary'])]
class AssetPhoto extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'asset_photos';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }
}
