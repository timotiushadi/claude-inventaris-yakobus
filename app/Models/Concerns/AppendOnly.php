<?php

namespace App\Models\Concerns;

use App\Exceptions\AppendOnlyRecordException;
use App\Models\Builders\AppendOnlyBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;

/**
 * Model riwayat yang hanya boleh ditambah (BR-20, S-04). Yang dilindungi:
 * event model (`updating`/`deleting` ditolak), builder khusus
 * {@see AppendOnlyBuilder} (`update()`, `delete()`, dan `forceDelete()`
 * massal ditolak, termasuk lewat relasi), dan ketiadaan rute ubah/hapus.
 *
 * Kunci asing RESTRICT bukan pelindung baris riwayat: ia hanya mencegah
 * induknya (aset, status, pengguna) terhapus. Yang tetap lolos:
 * `saveQuietly`/`deleteQuietly`/`withoutEvents`, `DB::table()`, dan
 * `truncate`. Celah itu ditutup lewat review kode, bukan oleh database.
 *
 * Model pemakai wajib menyetel `public const UPDATED_AT = null;` -- tabel
 * riwayat hanya punya `created_at`.
 *
 * @phpstan-require-extends Model
 */
trait AppendOnly
{
    public static function bootAppendOnly(): void
    {
        static::updating(function (Model $model): void {
            throw AppendOnlyRecordException::updateRejected($model::class);
        });

        static::deleting(function (Model $model): void {
            throw AppendOnlyRecordException::deleteRejected($model::class);
        });
    }

    /**
     * @param  Builder  $query
     * @return AppendOnlyBuilder<Model>
     */
    public function newEloquentBuilder($query): AppendOnlyBuilder
    {
        return new AppendOnlyBuilder($query);
    }
}
