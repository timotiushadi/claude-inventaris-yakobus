<?php

namespace App\Models\Builders;

use App\Enums\PurchaseOrderStatus;
use App\Exceptions\PurchaseOrderException;
use App\Models\PurchaseOrder;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builder Purchase Order (BR-20, BR-137, checkpoint 6.5a). Perubahan massal melewati event model,
 * jadi penjaganya diulang di sini dengan cara paling sederhana (pola {@see AssetLoanBuilder}):
 * `update`, `increment*`, `decrement*`, `touch`, `upsert`, `delete`, dan `forceDelete` ditolak
 * SELURUHNYA. Satu-satunya pengecualian: `update` yang dijalankan simpan instans model
 * ({@see PurchaseOrder::isPerformingUpdate()}), karena `save()` memakai builder ini; penjaga
 * utamanya ada di event `updating` (kolom terjaga, kolom beku, status asli bukan Draft). Update
 * massal di dalam closure `unlocking()` tetap DITOLAK (penanda `performingUpdate` mati di luar
 * simpan instans). Ini juga menutup jalur relasi.
 *
 * Tidak menutup `DB::table()`, `truncate`, maupun `saveQuietly`/`withoutEvents`; itu ditutup lewat
 * review kode, bukan database. Celah yang sama seperti {@see AssetLoanBuilder}: listener
 * `updating`/`updated` yang memanggil `update([])` saat `save()` berjalan; tidak ada listener seperti itu.
 *
 * @template TModel of PurchaseOrder
 *
 * @extends Builder<TModel>
 */
class PurchaseOrderBuilder extends Builder
{
    /**
     * PO yang masih mengikat asetnya (Terbit, Dalam Pengerjaan, Selesai; G-192). Hanya-baca.
     */
    public function active(): static
    {
        // Daftar dibangun dari SATU sumber, PurchaseOrderStatus::isActive(), bukan literal kedua.
        $this->whereIn('status', array_map(
            fn (PurchaseOrderStatus $status): string => $status->value,
            array_values(array_filter(PurchaseOrderStatus::cases(), fn (PurchaseOrderStatus $status): bool => $status->isActive())),
        ));

        return $this;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function update(array $values): int
    {
        if (! PurchaseOrder::isPerformingUpdate()) {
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

    public function delete(): never
    {
        throw PurchaseOrderException::bulkWriteRejected();
    }

    public function forceDelete(): never
    {
        throw PurchaseOrderException::bulkWriteRejected();
    }
}
