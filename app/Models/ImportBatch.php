<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Riwayat Impor Excel, append-only (SCR-C06, checkpoint 4.3b, G-16, G-18).
 * Satu baris per impor yang dikonfirmasi; tidak ada `updated_at` dan tidak
 * ada tombol ubah/hapus, sama seperti {@see AssetStickerPrint}.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $session_id sesi impor yang menjadi batch ini; unik per tenant (klaim atomik, 4.7b)
 * @property string $filename
 * @property string $executed_by
 * @property int $rows_ok
 * @property int $rows_failed
 * @property array<int, array{row: int, sheet: string, reasons: list<string>}>|null $failure_report
 * @property Carbon $created_at
 * @property-read User $executor
 */
#[Fillable(['session_id', 'filename', 'executed_by', 'rows_ok', 'rows_failed', 'failure_report'])]
class ImportBatch extends Model
{
    use BelongsToTenant, HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'import_batches';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rows_ok' => 'integer',
            'rows_failed' => 'integer',
            'failure_report' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function executor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'executed_by');
    }
}
