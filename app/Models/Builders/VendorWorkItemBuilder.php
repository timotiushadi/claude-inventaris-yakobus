<?php

namespace App\Models\Builders;

use App\Exceptions\VendorWorkException;
use App\Models\VendorWorkItem;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builder baris kerja vendor (ADR-0013 butir 18, checkpoint 6.8a). Perubahan massal melewati event model, jadi penjaganya
 * diulang di sini (pola {@see AssetLoanBuilder}): `update` hanya lolos bila berasal dari simpan instans model
 * ({@see VendorWorkItem::isPerformingUpdate()}) dengan setiap kolom (selain `updated_at`) sedang dibuka
 * {@see VendorWorkItem::unlocking()}; `increment*`, `decrement*`, `touch`, `upsert`, `delete`, dan `forceDelete` ditolak
 * seluruhnya, juga lewat relasi. Tidak menutup `DB::table()`, `truncate`, maupun `saveQuietly`; itu ditutup lewat review dan
 * penjaga statis penulis tunggal.
 *
 * @template TModel of VendorWorkItem
 *
 * @extends Builder<TModel>
 */
class VendorWorkItemBuilder extends Builder
{
    /**
     * @param  array<string, mixed>  $values
     */
    public function update(array $values): int
    {
        if (! VendorWorkItem::isPerformingUpdate()) {
            throw VendorWorkException::bulkWriteRejected();
        }

        foreach (array_keys($values) as $column) {
            if ($column !== 'updated_at' && ! VendorWorkItem::isUnlocked((string) $column)) {
                throw VendorWorkException::bulkWriteRejected();
            }
        }

        return parent::update($values);
    }

    /**
     * @param  string  $column
     * @param  float|int  $amount
     * @param  array<string, mixed>  $extra
     */
    public function increment($column, $amount = 1, array $extra = []): never
    {
        throw VendorWorkException::bulkWriteRejected();
    }

    /**
     * @param  string  $column
     * @param  float|int  $amount
     * @param  array<string, mixed>  $extra
     */
    public function decrement($column, $amount = 1, array $extra = []): never
    {
        throw VendorWorkException::bulkWriteRejected();
    }

    /**
     * @param  array<string, float|int>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function incrementEach(array $columns, array $extra = []): never
    {
        throw VendorWorkException::bulkWriteRejected();
    }

    /**
     * @param  array<string, float|int>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function decrementEach(array $columns, array $extra = []): never
    {
        throw VendorWorkException::bulkWriteRejected();
    }

    /**
     * @param  string|null  $column
     */
    public function touch($column = null): never
    {
        throw VendorWorkException::bulkWriteRejected();
    }

    /**
     * @param  array<int, array<string, mixed>>  $values
     * @param  array<int, string>|string  $uniqueBy
     * @param  array<int|string, mixed>|null  $update
     */
    public function upsert(array $values, $uniqueBy, $update = null): never
    {
        throw VendorWorkException::bulkWriteRejected();
    }

    public function delete(): never
    {
        throw VendorWorkException::bulkWriteRejected();
    }

    public function forceDelete(): never
    {
        throw VendorWorkException::bulkWriteRejected();
    }
}
