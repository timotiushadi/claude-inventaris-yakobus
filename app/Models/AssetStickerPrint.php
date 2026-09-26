<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Riwayat cetak stiker QR aset, append-only (SCR-C10, checkpoint 4.2c, G-15).
 * Satu baris per aset setiap tombol Cetak ditekan; tidak ada `updated_at`
 * dan tidak ada tombol ubah/hapus (S-04). Ini catatan pencetakan, bukan
 * penanda "sudah ditempel" (PRD-03 tidak menyediakannya).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $asset_id
 * @property string $printed_by
 * @property int $size_cm
 * @property Carbon $created_at
 * @property-read Asset $asset
 * @property-read User $printer
 */
#[Fillable(['asset_id', 'printed_by', 'size_cm'])]
class AssetStickerPrint extends Model
{
    use BelongsToTenant, HasUuids;

    /**
     * Tabel ini append-only: hanya created_at yang diisi.
     */
    public const UPDATED_AT = null;

    protected $table = 'asset_sticker_prints';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size_cm' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function printer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'printed_by');
    }
}
