<?php

namespace App\Support\Movements;

use App\Enums\AssetTransferKind;
use App\Models\AssetLoan;
use App\Models\AssetTransfer;
use App\Support\Assets\FiscalCalendar;
use App\Support\Loans\BorrowerSummary;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as BaseBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use stdClass;

/**
 * Pembacaan Riwayat Pemindahan (SCR-F01, checkpoint 5.1b; peminjaman ikut sejak 5.4b):
 * terbaru di atas (pemecah seri `id`), 25 per halaman, disaring rentang tanggal WIB.
 * Baris dibaca lewat `TenantScope` (ADR-0001), jadi riwayat tenant lain tidak pernah
 * ikut. Ruangan asal/tujuan dan Alasan yang kelak dibuang tetap terbaca (relasi
 * `withTrashed`, G-73).
 *
 * Dua jenis baris, dua tabel: pemindahan (`asset_transfers`) dan peminjaman
 * (`asset_loans`). Urutan dan paginasi dikerjakan dalam SATU kueri ringan
 * (`row_type`, `id`, `created_at`) yang digabung `UNION ALL`; setelah halaman terpilih,
 * baris di-hydrate per jenis dengan eager load masing-masing (jumlah kueri tetap),
 * lalu disusun ulang menurut urutan halaman. `toBase()` menjalankan `applyScopes()`,
 * jadi `TenantScope` ikut di KEDUA bagian union (dibuktikan test isolasi). Bila hanya
 * satu jenis yang ikut (filter Bentuk), tidak ada union tetapi jalur hydrate sama.
 * Tata bahasa union berbeda: MySQL membungkus tiap bagian dengan kurung, SQLite tidak;
 * keduanya diuji.
 *
 * Rentang tanggal adalah hari kalender WIB (`from`/`to`, Y-m-d, batas
 * termasuk), BUKAN Periode Stock Opname, dan dibandingkan dengan `created_at` (saat
 * baris dicatat) di kedua jenis. Batasnya diubah ke UTC karena `created_at` tersimpan
 * UTC: 23.30 WIB tanggal 9 masuk filter tanggal 9, sedangkan 00.30 WIB tanggal 10
 * (masih tanggal 9 UTC) tidak.
 *
 * Filter `kind` (Bentuk, checkpoint 5.3, G-117): `permanen`/`massal` menyaring kolom
 * `kind` pemindahan dan menyingkirkan peminjaman; `peminjaman` hanya peminjaman. Tidak ada
 * saringan atau tautan per `transfer_batch_id`.
 */
class MovementHistoryQuery
{
    public const PER_PAGE = 25;

    /** Nilai filter Bentuk untuk baris peminjaman (bukan nilai {@see AssetTransferKind}). */
    public const KIND_LOAN = 'peminjaman';

    private const TYPE_TRANSFER = 'transfer';

    private const TYPE_LOAN = 'loan';

    /**
     * Aturan validasi query string. Nilai tak valid diabaikan oleh pemanggil.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'kind' => ['nullable', Rule::in([...array_column(AssetTransferKind::cases(), 'value'), self::KIND_LOAN])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * Ada riwayat apa pun (pemindahan ATAU peminjaman), tanpa filter.
     */
    public function hasAny(): bool
    {
        return AssetTransfer::query()->exists() || AssetLoan::query()->exists();
    }

    /**
     * @param  array<string, mixed>  $filters  hasil validasi {@see self::rules()}
     * @return LengthAwarePaginator<int, AssetTransfer|AssetLoan>
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $page = $this->union($filters)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return $page->setCollection($this->hydrate($page->getCollection()));
    }

    /**
     * Jumlah baris (pemindahan + peminjaman) yang lolos filter: `getCountForPagination()` atas
     * union YANG SAMA dengan {@see self::paginate()} (bukan hitung per bagian lalu dijumlahkan),
     * jadi pengalihan "halaman di luar jangkauan" selalu setuju dengan `total` paginasi (G-191).
     *
     * @param  array<string, mixed>  $filters  hasil validasi {@see self::rules()}
     */
    public function total(array $filters): int
    {
        return $this->union($filters)->getCountForPagination();
    }

    /**
     * Union ringan (`row_type`, `id`, `created_at`) bagian bersama paginate() dan total().
     * Tiap bagian `toBase()` dari model ber-TenantScope.
     *
     * @param  array<string, mixed>  $filters
     */
    protected function union(array $filters): BaseBuilder
    {
        $kind = filled($filters['kind'] ?? null) ? (string) $filters['kind'] : null;
        $parts = [];

        if ($kind !== self::KIND_LOAN) {
            $parts[] = $this->lightQuery(AssetTransfer::query()->select(['id', 'created_at']), self::TYPE_TRANSFER, $filters, $kind);
        }

        if ($kind === null || $kind === self::KIND_LOAN) {
            $parts[] = $this->lightQuery(AssetLoan::query()->select(['id', 'created_at']), self::TYPE_LOAN, $filters, null);
        }

        $union = array_shift($parts);

        foreach ($parts as $part) {
            $union->unionAll($part);
        }

        return $union;
    }

    /**
     * Kueri ringan satu jenis: kolom `row_type`, `id`, `created_at`, tenant dan filter
     * tanggal/bentuk sudah terpasang. `toBase()` menerapkan scope global (TenantScope).
     *
     * @param  EloquentBuilder<AssetTransfer>|EloquentBuilder<AssetLoan>  $query
     * @param  array<string, mixed>  $filters
     */
    protected function lightQuery(EloquentBuilder $query, string $type, array $filters, ?string $transferKind): BaseBuilder
    {
        $query->selectRaw($type === self::TYPE_LOAN ? "'loan' as row_type" : "'transfer' as row_type");

        if (filled($filters['from'] ?? null)) {
            $query->where('created_at', '>=', FiscalCalendar::parseDate($filters['from'])->startOfDay()->utc());
        }

        if (filled($filters['to'] ?? null)) {
            $query->where('created_at', '<=', FiscalCalendar::parseDate($filters['to'])->endOfDay()->utc());
        }

        if ($transferKind !== null) {
            $query->where('kind', $transferKind);
        }

        return $query->toBase();
    }

    /**
     * Mengganti baris ringan halaman ini dengan model lengkap (eager load per jenis),
     * dalam urutan halaman.
     *
     * @param  Collection<int, stdClass>  $rows
     * @return Collection<int, AssetTransfer|AssetLoan>
     */
    protected function hydrate(Collection $rows): Collection
    {
        $transferIds = $rows->where('row_type', self::TYPE_TRANSFER)->pluck('id')->all();
        $loanIds = $rows->where('row_type', self::TYPE_LOAN)->pluck('id')->all();

        $transfers = $transferIds === [] ? collect() : AssetTransfer::query()
            ->with([
                // Kolom aset dan Ruangan asal ikut dimuat untuk petunjuk koreksi
                // (`AssetMover::correctionBlockingReason()`); `asset.transfers` dibatasi satu
                // baris per aset, memakai urutan relasi yang sama dengan penulis, jadi itulah
                // pemindahan "terbaru" tanpa kueri per baris.
                // `active_purchase_order_id` WAJIB ikut: `ActivePurchaseOrderConditions` gagal keras (LogicException)
                // bila kolom penanda PO aktif tidak dimuat (BR-137, K-1, 6.5a).
                'asset:id,tenant_id,asset_number,master_item_id,master_status_id,location_id,is_on_loan,active_purchase_order_id',
                'asset.item:id,name',
                'asset.status:id,mengunci_transaksi',
                'asset.transfers' => fn ($relation) => $relation->select(['id', 'asset_id', 'created_at'])->limit(1),
                'fromLocation:id,tenant_id,parent_id,level,is_active,deleted_at,room_number,name',
                'fromLocation.parent:id,code',
                'cancellation:id,cancels_transfer_id,created_at',
                'cancelledTransfer:id,created_at',
                'toLocation:id,room_number,name',
                'reason:id,name',
                'creator:id,name',
            ])
            ->whereKey($transferIds)
            ->get()
            ->keyBy('id');

        $loans = $loanIds === [] ? collect() : AssetLoan::query()
            ->with([
                'asset:id,tenant_id,asset_number,master_item_id',
                'asset.item:id,name',
                ...BorrowerSummary::with(),
                'creator:id,name',
            ])
            ->whereKey($loanIds)
            ->get()
            ->keyBy('id');

        return $rows
            ->map(fn (stdClass $row): AssetTransfer|AssetLoan|null => $row->row_type === self::TYPE_LOAN ? $loans->get($row->id) : $transfers->get($row->id))
            ->filter()
            ->values();
    }
}
