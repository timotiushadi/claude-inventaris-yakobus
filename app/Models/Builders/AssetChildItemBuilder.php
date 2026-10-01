<?php

namespace App\Models\Builders;

use App\Exceptions\ChildItemException;
use App\Models\AssetChildItem;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builder Item Anak (BR-66, BR-65, checkpoint 4.5a). Perubahan massal
 * melewati event model, jadi penjaga kolom di {@see AssetChildItem::booted()}
 * diulang di sini: update/increment/decrement/touch yang menyentuh
 * `IMMUTABLE_COLUMNS` selalu ditolak, dan yang menyentuh `GUARDED_COLUMNS`
 * ditolak di luar {@see AssetChildItem::unlocking()}. Kolom bebas tetap boleh.
 * Ini juga menutup jalur relasi, mis. `$asset->childItems()->update(...)`.
 *
 * Hapus massal (`delete`, `forceDelete`) ditolak seluruhnya, dan `upsert`
 * juga, karena ia melewati event `creating` (pemeriksaan tenant).
 *
 * Tidak menutup `DB::table()`, `truncate`, maupun `saveQuietly`/
 * `withoutEvents`; itu ditutup lewat review kode, bukan database.
 *
 * @template TModel of AssetChildItem
 *
 * @extends Builder<TModel>
 */
class AssetChildItemBuilder extends Builder
{
    /**
     * @param  array<string, mixed>  $values
     */
    public function update(array $values): int
    {
        $this->assertWritable(array_keys($values));

        return parent::update($values);
    }

    /**
     * @param  string  $column
     * @param  float|int  $amount
     * @param  array<string, mixed>  $extra
     */
    public function increment($column, $amount = 1, array $extra = []): int
    {
        $this->assertWritable([$column, ...array_keys($extra)]);

        return parent::increment($column, $amount, $extra);
    }

    /**
     * @param  string  $column
     * @param  float|int  $amount
     * @param  array<string, mixed>  $extra
     */
    public function decrement($column, $amount = 1, array $extra = []): int
    {
        $this->assertWritable([$column, ...array_keys($extra)]);

        return parent::decrement($column, $amount, $extra);
    }

    /**
     * @param  array<string, float|int>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function incrementEach(array $columns, array $extra = []): int
    {
        $this->assertWritable([...array_keys($columns), ...array_keys($extra)]);

        return parent::incrementEach($columns, $extra);
    }

    /**
     * @param  array<string, float|int>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function decrementEach(array $columns, array $extra = []): int
    {
        $this->assertWritable([...array_keys($columns), ...array_keys($extra)]);

        return parent::decrementEach($columns, $extra);
    }

    /**
     * @param  string|null  $column
     */
    public function touch($column = null): int|false
    {
        if ($column !== null) {
            $this->assertWritable([$column]);
        }

        return parent::touch($column);
    }

    /**
     * @param  array<int, array<string, mixed>>  $values
     * @param  array<int, string>|string  $uniqueBy
     * @param  array<int|string, mixed>|null  $update
     */
    public function upsert(array $values, $uniqueBy, $update = null): never
    {
        throw ChildItemException::upsertRejected();
    }

    public function delete(): never
    {
        throw ChildItemException::cannotDelete();
    }

    public function forceDelete(): never
    {
        throw ChildItemException::cannotDelete();
    }

    /**
     * @param  array<int, mixed>  $columns
     */
    private function assertWritable(array $columns): void
    {
        foreach ($columns as $column) {
            $name = strtolower((string) (str_contains((string) $column, '.') ? substr((string) $column, strrpos((string) $column, '.') + 1) : $column));

            if (in_array($name, AssetChildItem::IMMUTABLE_COLUMNS, true)) {
                throw ChildItemException::immutableColumn($name);
            }

            if (in_array($name, AssetChildItem::GUARDED_COLUMNS, true) && ! AssetChildItem::isUnlocked($name)) {
                throw ChildItemException::guardedColumn($name);
            }
        }
    }
}
