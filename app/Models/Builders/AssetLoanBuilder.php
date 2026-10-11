<?php

namespace App\Models\Builders;

use App\Exceptions\AssetLoanException;
use App\Models\AssetLoan;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builder Peminjaman (BR-20, BR-133, checkpoint 5.4a). Perubahan massal melewati
 * event model, jadi penjaganya diulang di sini dengan cara paling sederhana:
 * `update`, `increment*`, `decrement*`, `touch`, `upsert`, `delete`, dan
 * `forceDelete` ditolak SELURUHNYA. Satu-satunya pengecualian: `update` yang
 * dijalankan simpan instans model ({@see AssetLoan::isPerformingUpdate()}) dengan
 * kolom pengembalian yang sedang dibuka {@see AssetLoan::unlocking()}, karena
 * `save()` memakai builder ini; penjaga utamanya ada di event `updating`.
 * `AssetLoanReturner` menyimpan lewat instans. Ini juga menutup jalur relasi, mis.
 * `$asset->loans()->update(...)`. Update massal kolom pengembalian di dalam closure
 * `unlocking()` tetap DITOLAK (penanda `performingUpdate` mati di luar simpan
 * instans). Celah yang tersisa: listener atau observer `updating`/`updated` milik
 * `AssetLoan` yang berjalan selagi `save()` berada di dalam `unlocking()` (penanda
 * menyala sejak sebelum event `updating`). Dari listener seperti itu, `update([])`
 * atau `update` yang hanya berisi `updated_at` lolos (pemeriksaan kolom melewati
 * `updated_at`) dan menyentuh `updated_at` SEMUA baris yang cocok dengan kueri.
 * Ditutup lewat review: tidak ada listener atau observer seperti itu.
 *
 * Tidak menutup `DB::table()`, `truncate`, maupun `saveQuietly`/`withoutEvents`;
 * itu ditutup lewat review kode, bukan database.
 *
 * @template TModel of AssetLoan
 *
 * @extends Builder<TModel>
 */
class AssetLoanBuilder extends Builder
{
    /**
     * Peminjaman yang masih terbuka (`actual_return_date` kosong). Hanya-baca.
     */
    public function open(): static
    {
        $this->whereNull('actual_return_date');

        return $this;
    }

    /**
     * Peminjaman terbuka yang rencana kembalinya sudah lewat (BR-135, G-85):
     * `planned_return_date` SEBELUM `$todayWib` (`Y-m-d`, hari ini menurut kalender WIB);
     * rencana sama dengan hari ini belum terlambat. Pembanding `where` biasa dan hanya
     * `<`, BUKAN `whereDate`, supaya indeks `asset_loans_open_due_index` terpakai dan
     * hasilnya sama di SQLite (nilai tersimpan `Y-m-d 00:00:00`) dan MySQL (`DATE`).
     * Kembarannya di sisi baris: `LoanTiming::evaluate()`. Hanya-baca.
     */
    public function overdue(string $todayWib): static
    {
        $this->open()->where('planned_return_date', '<', $todayWib);

        return $this;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function update(array $values): int
    {
        // Simpan instans model (event `updating` sudah memeriksa) memakai builder ini
        // untuk satu baris. Penanda `performingUpdate` masih menyala selama event
        // `updated`/observer berjalan, jadi SETIAP kolom selain `updated_at` juga harus
        // sedang dibuka oleh `unlocking()`; di luar itu update ditolak seluruhnya.
        if (! AssetLoan::isPerformingUpdate()) {
            throw AssetLoanException::bulkWriteRejected();
        }

        foreach (array_keys($values) as $column) {
            if ($column !== 'updated_at' && ! AssetLoan::isUnlocked((string) $column)) {
                throw AssetLoanException::bulkWriteRejected();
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
        throw AssetLoanException::bulkWriteRejected();
    }

    /**
     * @param  string  $column
     * @param  float|int  $amount
     * @param  array<string, mixed>  $extra
     */
    public function decrement($column, $amount = 1, array $extra = []): never
    {
        throw AssetLoanException::bulkWriteRejected();
    }

    /**
     * @param  array<string, float|int>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function incrementEach(array $columns, array $extra = []): never
    {
        throw AssetLoanException::bulkWriteRejected();
    }

    /**
     * @param  array<string, float|int>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function decrementEach(array $columns, array $extra = []): never
    {
        throw AssetLoanException::bulkWriteRejected();
    }

    /**
     * @param  string|null  $column
     */
    public function touch($column = null): never
    {
        throw AssetLoanException::bulkWriteRejected();
    }

    /**
     * @param  array<int, array<string, mixed>>  $values
     * @param  array<int, string>|string  $uniqueBy
     * @param  array<int|string, mixed>|null  $update
     */
    public function upsert(array $values, $uniqueBy, $update = null): never
    {
        throw AssetLoanException::bulkWriteRejected();
    }

    public function delete(): never
    {
        throw AssetLoanException::bulkWriteRejected();
    }

    public function forceDelete(): never
    {
        throw AssetLoanException::bulkWriteRejected();
    }
}
