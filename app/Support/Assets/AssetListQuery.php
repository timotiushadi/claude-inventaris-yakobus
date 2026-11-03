<?php

namespace App\Support\Assets;

use App\Enums\AcquisitionSource;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\Division;
use App\Models\InterTenantTransfer;
use App\Models\Location;
use App\Models\MasterCategory;
use App\Models\MasterItem;
use App\Models\MasterStatus;
use App\Support\PurchaseOrders\ActivePurchaseOrderConditions;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

/**
 * Pencarian, penyaringan, urutan, dan paginasi Daftar Aset (SCR-C01,
 * FR-05/FR-08/FR-20), checkpoint 4.4a. Semuanya dijalankan di server: daftar
 * bisa berisi ribuan baris (1.635 aset lama akan masuk di Fase 11), jadi
 * tidak dimuat utuh ke peramban.
 *
 * Aset dibaca lewat `TenantScope` (ADR-0001), jadi id ruangan, divisi, atau
 * kategori milik tenant lain di filter tidak pernah menemukan baris -- hasilnya
 * daftar kosong, bukan galat dan bukan data tenant lain.
 *
 * Kondisi transaksi yang sudah punya data: Sedang Dipinjamkan
 * (`is_on_loan`), Hasil Impor -- Foto Belum Lengkap
 * (`imported_without_photo`), dan Dalam Proses Hibah Antar Tenant (5.6a,
 * rumus tunggal `inGrantProcess()`), dan Dalam PO Aktif (6.5b, BR-170, predikat
 * tunggal `ActivePurchaseOrderConditions::constrainToActive()`).
 */
class AssetListQuery
{
    public const PER_PAGE = 25;

    public const CONDITION_ON_LOAN = 'on_loan';

    /** Sedang dipinjam DAN terlambat (5.4b, BR-135); dibaca dari peminjaman terbuka, bukan dari `is_on_loan`. */
    public const CONDITION_ON_LOAN_OVERDUE = 'on_loan_overdue';

    public const CONDITION_IMPORTED_WITHOUT_PHOTO = 'imported_without_photo';

    /** Dalam Proses Hibah Antar Tenant (5.6a, BR-170): hibah aktif sisi asal, rumus tunggal `inGrantProcess()`. */
    public const CONDITION_GRANT_IN_PROCESS = 'grant_in_process';

    /** Dalam PO Aktif (6.5b, BR-170): predikat kueri tunggal `ActivePurchaseOrderConditions::constrainToActive()`. */
    public const CONDITION_IN_ACTIVE_PURCHASE_ORDER = 'in_active_purchase_order';

    /** @var list<string> */
    public const SORTS = ['created', 'number', 'name', 'status', 'year', 'value'];

    /**
     * Aturan validasi query string daftar.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:36'],
            'subcategory' => ['nullable', 'string', 'max:36'],
            'item' => ['nullable', 'string', 'max:36'],
            'room' => ['nullable', 'string', 'max:36'],
            'division' => ['nullable', 'string', 'max:36'],
            'status' => ['nullable', 'string', 'max:36'],
            'source' => ['nullable', Rule::in(AcquisitionSource::values())],
            'unit' => ['nullable', Rule::in([Asset::UNIT_BENDA_SENDIRI, Asset::UNIT_WADAH_SET])],
            'condition' => ['nullable', Rule::in([self::CONDITION_ON_LOAN, self::CONDITION_ON_LOAN_OVERDUE, self::CONDITION_IMPORTED_WITHOUT_PHOTO, self::CONDITION_GRANT_IN_PROCESS, self::CONDITION_IN_ACTIVE_PURCHASE_ORDER])],
            'year_from' => ['nullable', 'integer', 'between:1950,2100'],
            'year_to' => ['nullable', 'integer', 'between:1950,2100'],
            'sort' => ['nullable', Rule::in(self::SORTS)],
            'dir' => ['nullable', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters  hasil validasi {@see self::rules()}
     * @return LengthAwarePaginator<int, Asset>
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $query = $this->baseQuery();

        $this->applyFilters($query, $filters);
        $this->applySort($query, $filters['sort'] ?? 'created', $filters['dir'] ?? null);

        return $query->paginate(self::PER_PAGE)->withQueryString();
    }

    /**
     * Aset di SATU Ruangan untuk Halaman QR Ruangan (SCR-D02) dan tab Daftar Aset Detail Ruangan (SCR-E03),
     * checkpoint 5.7, urut nomor aset. `$counted` memisahkan aset yang masih dihitung (penanda
     * `dihitung_aset_aktif = true`, daftar utama) dari aset yang sudah keluar (penanda `false`, bagian
     * arsip: Dihibahkan, Dihapus, Nonaktif (Diganti), dan status buatan Admin berpenanda sama). Dasarnya
     * PENANDA, bukan nama status (BR-165); status yang sudah dibuang tetap terbaca (aset lama menempel padanya).
     * Dua kueri tetap per panggilan (hitung + halaman) ditambah eager-load, tidak tumbuh per baris.
     *
     * @param  int|null  $page  null = dari query string request; angka = dipaksa (E03 dan arsip: halaman pertama)
     * @return LengthAwarePaginator<int, Asset>
     */
    public function paginateForRoom(Location $room, bool $counted, int $perPage = self::PER_PAGE, ?int $page = null): LengthAwarePaginator
    {
        $query = $this->baseQuery()
            ->where('assets.location_id', $room->id)
            ->whereIn('assets.master_status_id', MasterStatus::query()->withTrashed()->where('dihitung_aset_aktif', $counted)->select('id'));

        $this->applySort($query, 'number', 'asc');

        return $query->paginate($perPage, page: $page)->withQueryString();
    }

    /**
     * @return Builder<Asset>
     */
    protected function baseQuery(): Builder
    {
        return Asset::query()->with([
            'item.category',
            'category',
            'location.parent',
            'division',
            'status',
            'photos' => fn ($photos) => $photos->where('is_primary', true),
            // Chip "Terlambat" (5.4b): satu kueri tambahan untuk seluruh halaman.
            'openLoan:id,asset_id,planned_return_date,actual_return_date',
        ]);
    }

    /**
     * Pilihan untuk kontrol filter di layar. Baris nonaktif ikut, karena aset
     * lama tetap bisa menempel pada master yang sudah dinonaktifkan (BR-08).
     *
     * @return array<string, mixed>
     */
    public function options(): array
    {
        $items = MasterItem::query()->orderBy('name')->get()->groupBy('master_category_id');

        return [
            'categories' => MasterCategory::query()
                ->whereNull('parent_id')->whereNotNull('code')
                ->with(['children' => fn ($children) => $children->orderBy('name')])
                ->orderBy('code')->get()
                ->map(fn (MasterCategory $parent): array => [
                    'id' => $parent->id,
                    'name' => $parent->name,
                    'subcategories' => $parent->children->map(fn (MasterCategory $sub): array => [
                        'id' => $sub->id,
                        'name' => $sub->name,
                        'items' => $items->get($sub->id, collect())->map(fn (MasterItem $item): array => [
                            'id' => $item->id,
                            'name' => $item->name,
                        ])->values()->all(),
                    ])->values()->all(),
                ])->values()->all(),
            'rooms' => Location::query()->where('level', Location::LEVEL_RUANGAN)->orderBy('room_number')->get()
                ->map(fn (Location $room): array => ['id' => $room->id, 'label' => "{$room->room_number} · {$room->name}"])->all(),
            'divisions' => Division::query()->orderBy('name')->get()
                ->map(fn (Division $division): array => ['id' => $division->id, 'label' => $division->name])->all(),
            'statuses' => MasterStatus::query()->orderBy('name')->get()
                ->map(fn (MasterStatus $status): array => ['id' => $status->id, 'label' => $status->name])->all(),
        ];
    }

    /**
     * @param  Builder<Asset>  $query
     * @param  array<string, mixed>  $filters
     */
    protected function applyFilters(Builder $query, array $filters): void
    {
        $search = trim((string) ($filters['q'] ?? ''));

        if ($search !== '') {
            // Escape "!" (bukan "\") supaya sama di MySQL dan SQLite.
            $like = '%'.addcslashes($search, '!%_').'%';

            $query->where(function (Builder $match) use ($like): void {
                $match->whereRaw("assets.asset_number like ? escape '!'", [$like])
                    ->orWhereRaw("assets.name_note like ? escape '!'", [$like])
                    ->orWhereHas('item', fn (Builder $item) => $item->whereRaw("master_items.name like ? escape '!'", [$like]));
            });
        }

        foreach (['category' => 'master_category_id', 'item' => 'master_item_id', 'room' => 'location_id', 'division' => 'division_id', 'status' => 'master_status_id', 'source' => 'acquisition_source', 'unit' => 'unit_type'] as $filter => $column) {
            if (filled($filters[$filter] ?? null)) {
                $query->where("assets.{$column}", $filters[$filter]);
            }
        }

        if (filled($filters['subcategory'] ?? null)) {
            $query->whereHas('item', fn (Builder $item) => $item->where('master_items.master_category_id', $filters['subcategory']));
        }

        match ($filters['condition'] ?? null) {
            self::CONDITION_ON_LOAN => $query->where('assets.is_on_loan', true),
            self::CONDITION_ON_LOAN_OVERDUE => $query->whereIn('assets.id', AssetLoan::query()->overdue(FiscalCalendar::now()->format('Y-m-d'))->select('asset_id')),
            self::CONDITION_IMPORTED_WITHOUT_PHOTO => $query->where('assets.imported_without_photo', true),
            self::CONDITION_GRANT_IN_PROCESS => $query->whereIn('assets.id', InterTenantTransfer::query()->inGrantProcess()->where('from_tenant_id', app(TenantContext::class)->id())->select('from_asset_id')),
            self::CONDITION_IN_ACTIVE_PURCHASE_ORDER => app(ActivePurchaseOrderConditions::class)->constrainToActive($query),
            default => null,
        };

        if (filled($filters['year_from'] ?? null)) {
            $query->where('assets.acquired_year', '>=', (int) $filters['year_from']);
        }

        if (filled($filters['year_to'] ?? null)) {
            $query->where('assets.acquired_year', '<=', (int) $filters['year_to']);
        }
    }

    /**
     * @param  Builder<Asset>  $query
     * @param  'asc'|'desc'|null  $direction
     */
    protected function applySort(Builder $query, string $sort, ?string $direction): void
    {
        $direction ??= $sort === 'created' ? 'desc' : 'asc';

        match ($sort) {
            'number' => $query->orderBy('assets.asset_number', $direction),
            'name' => $query->orderBy(MasterItem::query()->select('name')->whereColumn('master_items.id', 'assets.master_item_id'), $direction),
            'status' => $query->orderBy(MasterStatus::query()->select('name')->whereColumn('master_statuses.id', 'assets.master_status_id'), $direction),
            'year' => $query->orderBy('assets.acquired_year', $direction),
            'value' => $query->orderBy('assets.book_value_accounting', $direction),
            default => $query->orderBy('assets.created_at', $direction),
        };

        // Urutan pasti untuk baris berkembar, supaya halaman tidak melompat.
        $query->orderBy('assets.asset_number');
    }
}
