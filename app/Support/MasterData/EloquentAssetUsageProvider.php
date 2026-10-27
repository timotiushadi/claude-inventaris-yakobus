<?php

namespace App\Support\MasterData;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Models\Asset;
use App\Models\AssetChildItem;
use App\Models\AssetCustomFieldValue;
use App\Models\AssetLoan;
use App\Models\AssetMaintenance;
use App\Models\AssetNumberCounter;
use App\Models\MasterCategory;
use App\Models\PurchaseOrder;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Implementasi domain {@see AssetUsageProvider} (checkpoint 4.5c, ADR-0004):
 * membaca kunci asing sungguhan di tabel aset, menggantikan fixture Fase 3.
 *
 * Daftar pemakai tiap master ditulis EKSPLISIT di {@see sources()}: model
 * pemakai, kolom kunci asing, dan tabel perantara bila tidak langsung. Master
 * yang tidak terdaftar melempar (fail closed) -- angka nol tidak pernah
 * menyamar sebagai "tidak dipakai". Master yang pemakainya memang belum ada
 * tabelnya didaftarkan dengan daftar kosong dan menjawab nol secara eksplisit.
 *
 * Arti "dipakai": aset final dan baris komponen saat ini. Riwayat status dan
 * draf aset tidak dihitung (keputusan 4.5c). Provider tanpa memo -- jawaban
 * yang menentukan boleh-buang selalu segar dari database.
 *
 * **Isolasi tenant (ADR-0001).** Angka layar selalu lewat TenantScope tenant
 * aktif, dan tanpa tenant aktif melempar. Hanya {@see isUsedInAnyTenant()}
 * yang melepas scope itu, dibatasi pada `exists()` -- jawabannya ya/tidak, dan
 * tidak ada angka tenant lain yang keluar.
 */
class EloquentAssetUsageProvider implements AssetUsageProvider
{
    public function __construct(
        protected TenantContext $tenantContext,
    ) {}

    public function countInActiveTenant(string $masterTable, string $recordId): int
    {
        return $this->usageCounts($masterTable, $recordId)[$recordId] ?? 0;
    }

    public function countsInActiveTenant(string $masterTable): array
    {
        return $this->usageCounts($masterTable, null);
    }

    public function isUsedInAnyTenant(string $masterTable, string $recordId): bool
    {
        foreach ($this->sources($masterTable) as $source) {
            // Melepas TenantScope di sini disengaja dan dibatasi pada exists():
            // baris master bersama tidak boleh dibuang selama aset tenant mana
            // pun masih memakainya (BR-09), sedangkan jumlah di tenant lain
            // tidak boleh bocor (ADR-0001). Preseden:
            // MasterCategory::isUsedByOtherMasters().
            if ($source->query(anyTenant: true)->where($source->keyColumn(), $recordId)->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Hitungan tenant aktif untuk satu master, boleh dipersempit ke satu id
     * supaya pemeriksaan satu baris tidak mengelompokkan seluruh tabel aset.
     *
     * @return array<string, int>
     */
    protected function usageCounts(string $masterTable, ?string $onlyId): array
    {
        // Wajib ada tenant aktif walau master ini tidak punya pemakai: jawaban
        // "nol" tanpa tenant adalah jawaban tanpa dasar.
        $this->tenantContext->id();

        $sources = $this->sources($masterTable);

        if ($masterTable === 'master_units') {
            return $this->unitCounts();
        }

        $counts = [];

        foreach ($sources as $source) {
            if (! $source->onScreen) {
                continue;
            }

            $rows = $source->query(anyTenant: false)
                // Kolom kunci asing yang boleh kosong (mitra, donatur) tidak
                // membentuk kelompok "tanpa master".
                ->whereNotNull($source->keyColumn())
                ->when($onlyId !== null, fn (Builder $query) => $query->where($source->keyColumn(), $onlyId))
                ->select("{$source->keyColumn()} as usage_key")
                ->selectRaw('count(*) as usage_total')
                ->groupBy($source->keyColumn())
                ->pluck('usage_total', 'usage_key');

            foreach ($rows as $key => $total) {
                $counts[(string) $key] = ($counts[(string) $key] ?? 0) + (int) $total;
            }
        }

        return $counts;
    }

    /**
     * Pemakai tiap master, per nama tabel.
     *
     * @return list<UsageSource>
     *
     * @throws LogicException bila master belum terdaftar
     */
    protected function sources(string $masterTable): array
    {
        return match ($masterTable) {
            // Komponen Tipe B (BR-63). Aset yang kategorinya memakai satuan
            // dihitung terpisah di unitCounts(); penolakan buangnya sudah
            // dipegang kategori (MasterUnit::isUsedByOtherMasters()).
            'master_units' => [
                UsageSource::direct(AssetChildItem::class, 'master_unit_id', onScreen: false),
            ],

            // Angka layar = aset saja; komponen (BR-64) menahan buang tetapi
            // tidak menambah angka.
            'master_statuses' => [
                UsageSource::direct(Asset::class, 'master_status_id'),
                UsageSource::direct(AssetChildItem::class, 'master_status_id', onScreen: false),
            ],

            // Kategori Induk lewat `assets.master_category_id`; Sub-kategori
            // tidak langsung lewat Jenis Barang. Id keduanya tidak pernah
            // sama, jadi satu entri melayani kedua level. Penghitung nomor
            // (BR-12) menahan buang dan mengunci kode (BR-03), tetapi
            // bukan jumlah aset.
            'master_categories' => [
                UsageSource::direct(Asset::class, 'master_category_id'),
                UsageSource::through(Asset::class, 'master_item_id', 'master_items', 'master_category_id'),
                UsageSource::direct(AssetNumberCounter::class, 'master_category_id', onScreen: false),
            ],

            'master_items' => [
                UsageSource::direct(Asset::class, 'master_item_id'),
            ],

            // Satu baris nilai per aset per field (UNIQUE asset + field).
            'category_custom_fields' => [
                UsageSource::direct(AssetCustomFieldValue::class, 'category_custom_field_id'),
            ],

            // Ruangan langsung; Lokasi Utama lewat induk Ruangan (aset tidak
            // pernah menempel ke Lokasi Utama).
            'locations' => [
                UsageSource::direct(Asset::class, 'location_id'),
                UsageSource::through(Asset::class, 'location_id', 'locations', 'parent_id'),
            ],

            'divisions' => [UsageSource::direct(Asset::class, 'division_id')],
            // Mitra ditahan oleh SEMUA PO (K-7, checkpoint 6.5a), apa pun statusnya, tetapi PO belum punya
            // layar penghitung pemakaian di layar Mitra, jadi `onScreen: false` (hanya menahan buang).
            'partners' => [
                UsageSource::direct(Asset::class, 'mitra_id'),
                UsageSource::direct(PurchaseOrder::class, 'mitra_id', onScreen: false),
            ],
            'donors' => [UsageSource::direct(Asset::class, 'donor_id')],

            // Nol eksplisit yang sah: satu-satunya pemakai adalah riwayat
            // asset_transfers yang tidak menahan buang (G-73).
            'master_transfer_reasons' => [],

            // Peminjam (checkpoint 5.4a): hanya peminjaman yang masih terbuka
            // (`actual_return_date` kosong) menahan buang dan menambah angka layar;
            // yang sudah dikembalikan hanya riwayat (G-73). Celah G-66 tetap:
            // isInUse lalu discard bisa berlomba dengan pencatatan pinjam; kunci
            // bersama Peminjam di AssetLoanRecorder tidak menutupnya.
            'borrowers' => [
                UsageSource::direct(AssetLoan::class, 'borrower_id', whereNull: ['actual_return_date']),
            ],

            // Catatan pemeliharaan internal (`asset_maintenances`, checkpoint 6.3a, keputusan pemilik K1):
            // setiap catatan menahan buang Jenis Pekerjaan (BR-08, BR-09) dan menambah angka layar.
            // Jadwal Pemeliharaan (`asset_maintenance_schedules`, 6.2a) TIDAK memuat Jenis Pekerjaan
            // (MRD DD-47, keputusan pemilik 25 Oktober 2026), jadi bukan pemakai.
            'master_work_types' => [
                UsageSource::direct(AssetMaintenance::class, 'master_work_type_id'),
            ],

            default => throw new LogicException(
                "Pemakai aset untuk master [{$masterTable}] belum didaftarkan di EloquentAssetUsageProvider. "
                .'Daftarkan jalurnya (atau daftar kosong bila memang belum ada) -- tidak dibaca nol diam-diam.'
            ),
        };
    }

    /**
     * Jumlah aset tenant aktif per Satuan Hitung (BR-174, BR-63).
     *
     * Aset yang kategori efektifnya memakai satuan itu (nilai kategori dibaca
     * lewat {@see MasterCategory::effectiveValues()}, satu-satunya aturan
     * pewarisan), ditambah aset yang punya komponen Tipe B bersatuan itu --
     * aset unik, bukan jumlah komponen, dan aset yang masuk lewat kedua jalur
     * dihitung sekali.
     *
     * @return array<string, int>
     */
    protected function unitCounts(): array
    {
        $assetsPerSub = UsageSource::through(Asset::class, 'master_item_id', 'master_items', 'master_category_id');
        $perSub = $assetsPerSub->query(anyTenant: false)
            ->whereNotNull($assetsPerSub->keyColumn())
            ->select("{$assetsPerSub->keyColumn()} as usage_key")
            ->selectRaw('count(*) as usage_total')
            ->groupBy($assetsPerSub->keyColumn())
            ->pluck('usage_total', 'usage_key');

        // Aset unik per (satuan komponen, Sub-kategori aset).
        $components = AssetChildItem::query()
            ->toBase()
            ->join('assets', 'assets.id', '=', 'asset_child_items.asset_id')
            ->join('master_items', 'master_items.id', '=', 'assets.master_item_id')
            ->whereNotNull('asset_child_items.master_unit_id')
            ->selectRaw('asset_child_items.master_unit_id as unit_id, master_items.master_category_id as sub_id, count(distinct asset_child_items.asset_id) as usage_total')
            ->groupBy('asset_child_items.master_unit_id', 'master_items.master_category_id')
            ->get();

        $subIds = $perSub->keys()->merge($components->pluck('sub_id'))->unique()->values()->all();

        $unitOfSub = MasterCategory::query()->withTrashed()
            ->with('parent')
            ->whereKey($subIds)
            ->get()
            ->mapWithKeys(fn (MasterCategory $sub): array => [
                $sub->id => $sub->effectiveValues()['master_unit_id']['value'],
            ]);

        $counts = [];

        foreach ($perSub as $subId => $total) {
            $unitId = $unitOfSub->get($subId);

            if ($unitId !== null) {
                $counts[(string) $unitId] = ($counts[(string) $unitId] ?? 0) + (int) $total;
            }
        }

        foreach ($components as $row) {
            // Sub-kategori aset itu sudah memakai satuan yang sama: asetnya
            // sudah terhitung lewat kategori.
            if ($unitOfSub->get($row->sub_id) === $row->unit_id) {
                continue;
            }

            $counts[(string) $row->unit_id] = ($counts[(string) $row->unit_id] ?? 0) + (int) $row->usage_total;
        }

        return $counts;
    }
}
