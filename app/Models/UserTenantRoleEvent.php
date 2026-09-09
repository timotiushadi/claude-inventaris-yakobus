<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Riwayat pemberian dan pencabutan role, append-only.
 *
 * Tanpa tabel ini, memberi ulang role akan mengaktifkan kembali baris
 * user_tenant_roles yang sama dan riwayat lamanya hilang — padahal SCR-M04
 * membutuhkannya (ADR-0003). Karena itu tidak ada updated_at: baris yang sudah
 * tercatat tidak pernah diubah.
 *
 * @property string $id
 * @property string $user_id
 * @property string $tenant_id
 * @property string $role_id
 * @property string $event
 * @property string $actor_id
 * @property string|null $note
 * @property Carbon $created_at
 */
#[Fillable(['user_id', 'tenant_id', 'role_id', 'event', 'actor_id', 'note'])]
class UserTenantRoleEvent extends Model
{
    use HasUuids;

    /**
     * Tabel ini append-only: hanya created_at yang diisi.
     */
    public const UPDATED_AT = null;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * Pengguna yang melakukan peristiwa ini.
     *
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
