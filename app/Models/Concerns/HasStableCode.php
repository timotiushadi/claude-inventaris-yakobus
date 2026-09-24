<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;
use LogicException;

/**
 * Kode tetap untuk master yang namanya boleh diubah (keputusan 3.2-C1).
 *
 * Kode dibentuk dari nama saat baris dibuat (huruf besar, pemisah garis
 * bawah: "Rusak Berat" menjadi `RUSAK_BERAT`) dan tidak pernah berubah
 * sesudahnya. Bila kode itu sudah dipakai -- termasuk oleh baris yang sudah
 * dibuang -- diberi akhiran angka (`SET_2`). Kode yang diisi sendiri
 * (seeder) dipakai apa adanya.
 *
 * Kode menjadi kunci alami untuk fixture pemakaian aset dan pencarian oleh
 * alur sistem, sehingga menggantinya sama dengan memutus rujukan itu.
 *
 * @phpstan-require-extends Model
 */
trait HasStableCode
{
    public static function bootHasStableCode(): void
    {
        static::creating(function (Model $model): void {
            if (blank($model->getAttribute('code'))) {
                $model->setAttribute('code', static::uniqueCodeFor((string) $model->getAttribute('name')));
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('code')) {
                throw new LogicException("Kode tetap pada [{$model->getTable()}] tidak boleh diubah (keputusan 3.2-C1).");
            }
        });
    }

    protected static function uniqueCodeFor(string $name): string
    {
        $base = Str::upper(Str::slug(Str::ascii($name), '_'));
        $base = $base === '' ? 'KODE' : Str::limit($base, 34, '');
        $code = $base;
        $suffix = 2;

        while (static::codeIsTaken($code)) {
            $code = "{$base}_{$suffix}";
            $suffix++;
        }

        return $code;
    }

    protected static function codeIsTaken(string $code): bool
    {
        $query = static::query();

        if (in_array(SoftDeletes::class, class_uses_recursive(static::class), true)) {
            $query->withoutGlobalScope(SoftDeletingScope::class);
        }

        return $query->where('code', $code)->exists();
    }
}
