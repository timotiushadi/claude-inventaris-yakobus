<?php

namespace App\Models\Builders;

use App\Exceptions\AppendOnlyRecordException;
use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Builder untuk model hanya-tambah ({@see AppendOnly}). `update()` dan
 * `delete()` massal melewati event model, jadi ditolak di sini; ini juga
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
}
