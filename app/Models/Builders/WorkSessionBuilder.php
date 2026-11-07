<?php

namespace App\Models\Builders;

use App\Exceptions\WorkSessionException;
use App\Models\WorkSession;
use App\Support\WorkSessions\WorkSessionTiming;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builder Sesi Kerja Vendor (ADR-0013 butir 5 dan 18, checkpoint 6.7a). Dua scope kueri, kembaran
 * {@see WorkSessionTiming::evaluate()} (satu rumus batas, jangan menulis yang ketiga): {@see self::open()} dan
 * {@see self::expired()}. Keduanya menilai `closed_at` kosong DAN jangkar (`first_work_at`, atau `created_at` bila kosong, setara COALESCE) terhadap
 * instan UTC yang sama ({@see WorkSessionTiming::oldestOpenAnchor()}), dengan operator `>=` dan `<` pada string
 * `Y-m-d H:i:s` UTC (bukan `whereDate`), kolom dikualifikasi nama tabel.
 *
 * Seperti `AssetLoanBuilder`, perubahan massal ditolak: `update` hanya lolos bila berasal dari simpan instans model
 * ({@see WorkSession::isPerformingUpdate()}) dengan setiap kolom (selain `updated_at`) sedang dibuka
 * {@see WorkSession::unlocking()}; `increment*`, `decrement*`, `touch`, `upsert`, `delete`, dan `forceDelete` ditolak
 * seluruhnya, juga lewat relasi (`$order->workSessions()->update(...)`). Tidak menutup `DB::table()`, `truncate`, dan
 * `saveQuietly`; itu ditutup lewat review (dan penjaga statis penulis tunggal).
 *
 * @template TModel of WorkSession
 *
 * @extends Builder<TModel>
 */
class WorkSessionBuilder extends Builder
{
    private const FORMAT = 'Y-m-d H:i:s';

    /**
     * Sesi yang belum ditutup dan belum lewat batas pada `$now`.
     */
    public function open(CarbonInterface $now): static
    {
        $this->whereNull($this->tableColumn('closed_at'))
            ->where(fn (Builder $query) => $this->compareAnchor($query, '>=', $now));

        return $this;
    }

    /**
     * Sesi yang belum ditutup tetapi sudah lewat batas pada `$now` (penutupan `otomatis` belum ditulis).
     */
    public function expired(CarbonInterface $now): static
    {
        $this->whereNull($this->tableColumn('closed_at'))
            ->where(fn (Builder $query) => $this->compareAnchor($query, '<', $now));

        return $this;
    }

    /**
     * Kolom dikualifikasi nama tabel yang SEDANG dipakai kueri: alias (`from('work_sessions as s')`) diikuti, bukan nama model.
     */
    private function tableColumn(string $column): string
    {
        $source = $this->getQuery()->from;
        $from = is_string($source) ? $source : $this->model->getTable();
        $position = strripos($from, ' as ');
        $table = $position === false ? $from : trim(substr($from, $position + 4));

        return $table.'.'.$column;
    }

    /**
     * Bandingkan jangkar (`first_work_at`, atau `created_at` bila `first_work_at` kosong) dengan instan batas. Ditulis tanpa
     * SQL mentah (setara `COALESCE`) dan lewat {@see self::tableColumn()} (mengikuti alias tabel kueri).
     *
     * @param  Builder<TModel>  $query
     */
    private function compareAnchor(Builder $query, string $operator, CarbonInterface $now): void
    {
        $limit = WorkSessionTiming::oldestOpenAnchor($now)->format(self::FORMAT);
        $first = $this->tableColumn('first_work_at');

        $query->where(fn (Builder $q) => $q->whereNotNull($first)->where($first, $operator, $limit))
            ->orWhere(fn (Builder $q) => $q->whereNull($first)->where($this->tableColumn('created_at'), $operator, $limit));
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function update(array $values): int
    {
        if (! WorkSession::isPerformingUpdate()) {
            throw WorkSessionException::bulkWriteRejected();
        }

        foreach (array_keys($values) as $column) {
            if ($column !== 'updated_at' && ! WorkSession::isUnlocked((string) $column)) {
                throw WorkSessionException::bulkWriteRejected();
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
        throw WorkSessionException::bulkWriteRejected();
    }

    /**
     * @param  string  $column
     * @param  float|int  $amount
     * @param  array<string, mixed>  $extra
     */
    public function decrement($column, $amount = 1, array $extra = []): never
    {
        throw WorkSessionException::bulkWriteRejected();
    }

    /**
     * @param  array<string, float|int>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function incrementEach(array $columns, array $extra = []): never
    {
        throw WorkSessionException::bulkWriteRejected();
    }

    /**
     * @param  array<string, float|int>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function decrementEach(array $columns, array $extra = []): never
    {
        throw WorkSessionException::bulkWriteRejected();
    }

    /**
     * @param  string|null  $column
     */
    public function touch($column = null): never
    {
        throw WorkSessionException::bulkWriteRejected();
    }

    /**
     * @param  array<int, array<string, mixed>>  $values
     * @param  array<int, string>|string  $uniqueBy
     * @param  array<int|string, mixed>|null  $update
     */
    public function upsert(array $values, $uniqueBy, $update = null): never
    {
        throw WorkSessionException::bulkWriteRejected();
    }

    public function delete(): never
    {
        throw WorkSessionException::bulkWriteRejected();
    }

    public function forceDelete(): never
    {
        throw WorkSessionException::bulkWriteRejected();
    }
}
