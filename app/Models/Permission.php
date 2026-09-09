<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Kapabilitas domain seperti asset.view atau audit.execute — bukan identitas
 * screen (ADR-0003).
 *
 * Tabel ini tidak punya kolom timestamp; isinya ditetapkan seeder, bukan
 * pengguna (docs/architecture/database-schema.md §6.4).
 *
 * @property string $id
 * @property string $code
 * @property string $group_name
 * @property string|null $description
 */
#[Fillable(['code', 'group_name', 'description'])]
class Permission extends Model
{
    use HasUuids;

    /**
     * Indicates if the model should be timestamped.
     */
    public $timestamps = false;

    /**
     * Role yang membawa kapabilitas ini.
     *
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_permissions');
    }
}
