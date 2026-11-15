<?php

namespace App\Models\Builders;

use App\Exceptions\VendorProposalException;
use App\Models\VendorStatusProposal;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builder usulan status vendor (ADR-0013 butir 18, checkpoint 6.9a). Perubahan massal melewati event model, jadi penjaganya
 * diulang di sini (pola {@see VendorWorkItemBuilder}): `update` hanya lolos bila berasal dari simpan instans model
 * ({@see VendorStatusProposal::isPerformingUpdate()}) dengan setiap kolom (selain `updated_at`) sedang dibuka
 * {@see VendorStatusProposal::unlocking()}; `increment*`, `decrement*`, `touch`, `upsert`, `delete`, dan `forceDelete` ditolak
 * seluruhnya, juga lewat relasi. Tidak menutup `DB::table()`, `truncate`, maupun `saveQuietly`; itu ditutup lewat review dan
 * penjaga statis penulis tunggal.
 *
 * @template TModel of VendorStatusProposal
 *
 * @extends Builder<TModel>
 */
class VendorStatusProposalBuilder extends Builder
{
    /**
     * @param  array<string, mixed>  $values
     */
    public function update(array $values): int
    {
        if (! VendorStatusProposal::isPerformingUpdate()) {
            throw VendorProposalException::bulkWriteRejected();
        }

        foreach (array_keys($values) as $column) {
            if ($column !== 'updated_at' && ! VendorStatusProposal::isUnlocked((string) $column)) {
                throw VendorProposalException::bulkWriteRejected();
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
        throw VendorProposalException::bulkWriteRejected();
    }

    /**
     * @param  string  $column
     * @param  float|int  $amount
     * @param  array<string, mixed>  $extra
     */
    public function decrement($column, $amount = 1, array $extra = []): never
    {
        throw VendorProposalException::bulkWriteRejected();
    }

    /**
     * @param  array<string, float|int>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function incrementEach(array $columns, array $extra = []): never
    {
        throw VendorProposalException::bulkWriteRejected();
    }

    /**
     * @param  array<string, float|int>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function decrementEach(array $columns, array $extra = []): never
    {
        throw VendorProposalException::bulkWriteRejected();
    }

    /**
     * @param  string|null  $column
     */
    public function touch($column = null): never
    {
        throw VendorProposalException::bulkWriteRejected();
    }

    /**
     * @param  array<int, array<string, mixed>>  $values
     * @param  array<int, string>|string  $uniqueBy
     * @param  array<int|string, mixed>|null  $update
     */
    public function upsert(array $values, $uniqueBy, $update = null): never
    {
        throw VendorProposalException::bulkWriteRejected();
    }

    public function delete(): never
    {
        throw VendorProposalException::bulkWriteRejected();
    }

    public function forceDelete(): never
    {
        throw VendorProposalException::bulkWriteRejected();
    }
}
