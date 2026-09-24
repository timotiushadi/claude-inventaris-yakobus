<?php

namespace App\Models;

use App\Models\Concerns\RecordsSharedMasterWrites;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jejak penulisan tabel data induk bersama, append-only (BR-180, keputusan
 * K-8, database-schema.md §9 D-05).
 *
 * Diisi otomatis oleh {@see RecordsSharedMasterWrites}; tidak ada layar atau
 * endpoint yang menulisnya langsung. Isi perubahan (sebelum/sesudah) bukan
 * urusan tabel ini -- itu riwayat isi BR-181.
 *
 * @property string $id
 * @property string $actor_id
 * @property string $tenant_id
 * @property string $table_name
 * @property string $record_id
 * @property string $action created|updated|deactivated|reactivated|discarded
 * @property Carbon $created_at
 */
#[Fillable(['actor_id', 'tenant_id', 'table_name', 'record_id', 'action'])]
class SharedMasterAuditLog extends Model
{
    use HasUuids;

    /**
     * Append-only: hanya created_at yang diisi.
     */
    public const UPDATED_AT = null;

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * Tenant aktif pelaku saat menulis -- "tenant asal" BR-180.
     *
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
