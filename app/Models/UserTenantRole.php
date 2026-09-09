<?php

namespace App\Models;

use Database\Factories\UserTenantRoleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Satu baris per pasangan pengguna-tenant. Constraint UNIQUE(user_id, tenant_id)
 * di database menegakkan ADR-0002: satu pengguna memegang tepat satu role per
 * tenant, dan mencabutnya menghapus akses ke tenant itu saja.
 *
 * Tanpa kolom timestamp bawaan; granted_at yang mencatat kapan role diberikan
 * (docs/architecture/database-schema.md §6.6).
 *
 * @property string $id
 * @property string $user_id
 * @property string $tenant_id
 * @property string $role_id
 * @property Carbon $granted_at
 * @property string $granted_by
 */
#[Fillable(['user_id', 'tenant_id', 'role_id', 'granted_at', 'granted_by'])]
class UserTenantRole extends Model
{
    /** @use HasFactory<UserTenantRoleFactory> */
    use HasFactory, HasUuids;

    /**
     * Indicates if the model should be timestamped.
     */
    public $timestamps = false;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'granted_at' => 'datetime',
        ];
    }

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
     * Pengguna yang memberikan role ini.
     *
     * @return BelongsTo<User, $this>
     */
    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }
}
