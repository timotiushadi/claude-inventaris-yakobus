<?php

namespace App\Models\Builders;

use App\Exceptions\PurchaseOrderException;
use App\Models\PurchaseOrderItem;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builder baris Purchase Order (BR-137, G-195, checkpoint 6.5a). Seperti {@see PurchaseOrderBuilder}:
 * update massal hanya lolos bila berasal dari simpan instans model
 * ({@see PurchaseOrderItem::isPerformingUpdate()}; penjaga utamanya event `updating`), dan hapus
 * massal ditolak, juga lewat relasi `$po->items()->delete()`. Mengganti isi Draft menghapus baris
 * satu per satu lewat {@see PurchaseOrderItem::deletingForDraft()}: `delete()` instans memanggil
 * builder ini setelah event `deleting` lolos ({@see PurchaseOrderItem::isPerformingDelete()}).
 * `forceDelete` massal selalu ditolak.
 *
 * Tidak menutup `DB::table()`, `truncate`, maupun `saveQuietly`/`withoutEvents`; itu ditutup lewat review.
 *
 * @template TModel of PurchaseOrderItem
 *
 * @extends Builder<TModel>
 */
class PurchaseOrderItemBuilder extends Builder
{
    /**
     * @param  array<string, mixed>  $values
     */
    public function update(array $values): int
    {
        if (! PurchaseOrderItem::isPerformingUpdate()) {
            throw PurchaseOrderException::bulkWriteRejected();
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
        throw PurchaseOrderException::bulkWriteRejected();
    }

    /**
     * @param  string  $column
     * @param  float|int  $amount
     * @param  array<string, mixed>  $extra
     */
    public function decrement($column, $amount = 1, array $extra = []): never
    {
        throw PurchaseOrderException::bulkWriteRejected();
    }

    /**
     * @param  array<string, float|int>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function incrementEach(array $columns, array $extra = []): never
    {
        throw PurchaseOrderException::bulkWriteRejected();
    }

    /**
     * @param  array<string, float|int>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function decrementEach(array $columns, array $extra = []): never
    {
        throw PurchaseOrderException::bulkWriteRejected();
    }

    /**
     * @param  string|null  $column
     */
    public function touch($column = null): never
    {
        throw PurchaseOrderException::bulkWriteRejected();
    }

    /**
     * @param  array<int, array<string, mixed>>  $values
     * @param  array<int, string>|string  $uniqueBy
     * @param  array<int|string, mixed>|null  $update
     */
    public function upsert(array $values, $uniqueBy, $update = null): never
    {
        throw PurchaseOrderException::bulkWriteRejected();
    }

    /**
     * Hapus hanya bila berasal dari `delete()` instans model yang event `deleting`-nya sudah lolos
     * ({@see PurchaseOrderItem::isPerformingDelete()}); hapus massal ditolak.
     */
    public function delete(): int
    {
        if (! PurchaseOrderItem::isPerformingDelete()) {
            throw PurchaseOrderException::bulkWriteRejected();
        }

        return parent::delete();
    }

    public function forceDelete(): never
    {
        throw PurchaseOrderException::bulkWriteRejected();
    }
}
