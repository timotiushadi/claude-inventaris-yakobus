<?php

namespace App\Models\Builders;

use App\Enums\FollowUpStatus;
use App\Exceptions\VendorProposalException;
use App\Models\FollowUpItem;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builder Tindak Lanjut (BR-45, checkpoint 6.9a). Pola sama dengan {@see VendorStatusProposalBuilder}: `update` hanya lolos dari
 * simpan instans model di dalam {@see FollowUpItem::unlocking()}; selebihnya ditolak.
 *
 * @template TModel of FollowUpItem
 *
 * @extends Builder<TModel>
 */
class FollowUpItemBuilder extends Builder
{
    /**
     * Tindak Lanjut TERBUKA (DA-6.10-19): satu-satunya sumber filter `status` terbuka. Bacaan biasa; DILARANG digabung dengan kunci.
     */
    public function open(): static
    {
        return $this->where('status', FollowUpStatus::Terbuka->value);
    }

    /**
     * Tindak Lanjut DITUTUP (DA-6.10-19): satu-satunya sumber filter `status` ditutup. Bacaan biasa.
     */
    public function closed(): static
    {
        return $this->where('status', FollowUpStatus::Ditutup->value);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function update(array $values): int
    {
        if (! FollowUpItem::isPerformingUpdate()) {
            throw VendorProposalException::bulkWriteRejected();
        }

        foreach (array_keys($values) as $column) {
            if ($column !== 'updated_at' && ! FollowUpItem::isUnlocked((string) $column)) {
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
