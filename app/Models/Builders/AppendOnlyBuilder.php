<?php

namespace App\Models\Builders;

use App\Exceptions\AppendOnlyRecordException;
use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Builder untuk model hanya-tambah ({@see AppendOnly}). `update()`,
 * `delete()`, `forceDelete()`, `increment()`, `decrement()`, `incrementEach()`,
 * `decrementEach()`, `upsert()`, dan `touch()` massal melewati event model,
 * jadi ditolak di sini; ini juga
 * menutup jalur relasi seperti `$asset->statusHistories()->delete()`.
 *
 * Tidak menutup `DB::table()`, `truncate`, maupun `saveQuietly`/`deleteQuietly`
 * -- itu ditutup lewat review kode, bukan database (BR-20, S-04).
 *
 * @template TModel of Model
 *
 * @extends Builder<TModel>
 */
class AppendOnlyBuilder extends Builder
{
    /**
     * @param  array<string, mixed>  $values
     */
    public function update(array $values): never
    {
        throw AppendOnlyRecordException::updateRejected($this->getModel()::class);
    }

    public function delete(): never
    {
        throw AppendOnlyRecordException::deleteRejected($this->getModel()::class);
    }

    public function forceDelete(): never
    {
        throw AppendOnlyRecordException::deleteRejected($this->getModel()::class);
    }

    /**
     * @param  string  $column
     * @param  float|int  $amount
     * @param  array<string, mixed>  $extra
     */
    public function increment($column, $amount = 1, array $extra = []): never
    {
        throw AppendOnlyRecordException::updateRejected($this->getModel()::class);
    }

    /**
     * @param  string  $column
     * @param  float|int  $amount
     * @param  array<string, mixed>  $extra
     */
    public function decrement($column, $amount = 1, array $extra = []): never
    {
        throw AppendOnlyRecordException::updateRejected($this->getModel()::class);
    }

    /**
     * @param  array<string, float|int>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function incrementEach(array $columns, array $extra = []): never
    {
        throw AppendOnlyRecordException::updateRejected($this->getModel()::class);
    }

    /**
     * @param  array<string, float|int>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function decrementEach(array $columns, array $extra = []): never
    {
        throw AppendOnlyRecordException::updateRejected($this->getModel()::class);
    }

    /**
     * @param  array<int, array<string, mixed>>  $values
     * @param  array<int, string>|string  $uniqueBy
     * @param  array<int|string, mixed>|null  $update
     */
    public function upsert(array $values, $uniqueBy, $update = null): never
    {
        throw AppendOnlyRecordException::updateRejected($this->getModel()::class);
    }

    /**
     * @param  string|null  $column
     */
    public function touch($column = null): never
    {
        throw AppendOnlyRecordException::updateRejected($this->getModel()::class);
    }
}
