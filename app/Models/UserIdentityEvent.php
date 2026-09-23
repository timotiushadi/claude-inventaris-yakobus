<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Riwayat perubahan nama/email akun sendiri, append-only.
 *
 * Satu baris per field yang berubah (bukan satu baris gabungan) -- field lain
 * yang tidak berubah dalam permintaan yang sama tidak menghasilkan baris.
 * Tanpa tenant_id: identitas akun berlaku di seluruh sistem, tidak bertenant
 * (docs/architecture/database-schema.md §6.9, PRD-10 § Identitas Akun Sendiri).
 *
 * @property string $id
 * @property string $user_id
 * @property string $field
 * @property string $old_value
 * @property string $new_value
 * @property string $actor_id
 * @property Carbon $created_at
 */
#[Fillable(['user_id', 'field', 'old_value', 'new_value', 'actor_id'])]
class UserIdentityEvent extends Model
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
     * Pengguna yang melakukan perubahan ini. Umum secara sengaja -- checkpoint
     * ini aksinya selalu oleh pemilik akun sendiri, tapi Admin mengubah punya
     * orang lain kelak dicatat lewat kolom yang sama.
     *
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
