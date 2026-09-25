<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\AssetDraftFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Draft aset (DD-25, BR-122, BR-123), checkpoint 4.1. Belum bernomor, tanpa QR,
 * tidak masuk statistik atau audit -- dijamin oleh strukturnya: tabel terpisah
 * dari {@see Asset}, tanpa kolom nomor.
 *
 * `payload` menyimpan isian wizard yang belum lengkap. Layar draft dan
 * finalisasi menjadi aset dibangun di checkpoint 4.2.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $master_item_id
 * @property array<string, mixed> $payload
 * @property string $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read MasterItem|null $item
 * @property-read User|null $creator
 */
#[Fillable(['master_item_id', 'payload', 'created_by'])]
class AssetDraft extends Model
{
    /** @use HasFactory<AssetDraftFactory> */
    use BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'asset_drafts';

    /**
     * Draft dianggap menggantung sesudah sekian bulan sejak dibuat (BR-123):
     * ditandai di SCR-C02 dan muncul di Tugas Saya.
     */
    public const STALE_AFTER_MONTHS = 1;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }

    /**
     * @return BelongsTo<MasterItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(MasterItem::class, 'master_item_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
