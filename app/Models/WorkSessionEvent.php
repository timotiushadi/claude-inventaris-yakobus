<?php

namespace App\Models;

use App\Enums\WorkSessionCloseReason;
use App\Enums\WorkSessionEventType;
use App\Exceptions\WorkSessionException;
use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToTenant;
use App\Support\WorkSessions\WorkSessionManager;
use Database\Factories\WorkSessionEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jejak Sesi Kerja Vendor, hanya-tambah (ADR-0013 butir 15, DA-13-10, BR-20, S-04), checkpoint 6.7a. Satu baris per
 * kejadian: dibuka, tautan diterbitkan ulang, masuk berhasil (6.7b), ditutup. Ditulis hanya oleh
 * {@see WorkSessionManager}. Dilindungi {@see AppendOnly}; `saveQuietly`, `DB::table()`, dan `truncate` ditutup lewat
 * review. `ip_hash` = HMAC-SHA256 kunci aplikasi, bukan IP mentah; TANPA token. `tenant_id` diisi dari konteks lalu
 * DICOCOKKAN dengan tenant sesi (tidak pernah mengadopsi, ADR-0001).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $work_session_id
 * @property WorkSessionEventType $type
 * @property WorkSessionCloseReason|null $closed_reason terisi hanya pada event `closed`
 * @property string|null $actor_user_id pengguna pelaku; null untuk otomatis dan tindakan vendor
 * @property string|null $ip_hash HMAC-SHA256 dari IP (kunci aplikasi); null bila tidak ada request
 * @property Carbon $created_at
 * @property-read WorkSession $workSession
 * @property-read User|null $actor
 */
#[Fillable(['work_session_id', 'type', 'closed_reason', 'actor_user_id', 'ip_hash'])]
class WorkSessionEvent extends Model
{
    /** @use HasFactory<WorkSessionEventFactory> */
    use AppendOnly, BelongsToTenant, HasFactory, HasUuids;

    /**
     * Tabel ini hanya-tambah: hanya created_at yang diisi.
     */
    public const UPDATED_AT = null;

    protected $table = 'work_session_events';

    protected static function booted(): void
    {
        static::creating(function (WorkSessionEvent $event): void {
            $sessionTenantId = WorkSession::query()->withoutGlobalScopes()
                ->whereKey($event->getAttribute('work_session_id'))->value('tenant_id');

            if ($sessionTenantId !== null && $event->getAttribute('tenant_id') !== $sessionTenantId) {
                throw WorkSessionException::tenantMismatch();
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => WorkSessionEventType::class,
            'closed_reason' => WorkSessionCloseReason::class,
        ];
    }

    /**
     * @return BelongsTo<WorkSession, $this>
     */
    public function workSession(): BelongsTo
    {
        return $this->belongsTo(WorkSession::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
