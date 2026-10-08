<?php

namespace App\Support\Assets;

use App\Exceptions\AssetNumberException;
use App\Models\AssetNumberCounter;
use App\Models\MasterCategory;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Penerbit nomor aset `[TENANT]-[KATEGORI]-[URUT 6 digit]-[TAHUN]`, contoh
 * `SY-070-000015-2026` (FR-04, BR-12, BR-13, BR-173, DD-02, NFR-06), checkpoint 4.1.
 *
 * Aman dari tabrakan walau dua orang mencatat bersamaan: baris penghitung
 * tenant + Kategori Induk diambil dengan `SELECT ... FOR UPDATE` di dalam
 * transaksi (ADR-0007 D-06), jadi penerbit kedua menunggu sampai yang pertama
 * commit. Penguncian SELALU lebih dulu; membuat baris penghitung (INSERT IGNORE)
 * hanya jalur cadangan bila baris belum ada, karena INSERT IGNORE pada baris yang
 * sudah ada memegang kunci bersama dan membuat dua penunggu saling deadlock.
 * Baris baru sebaiknya dibuat lebih dulu di luar transaksi lewat
 * {@see prepare()} (autocommit, nilai 0, tidak menghabiskan nomor).
 * Bila pemanggil sudah di dalam transaksi (mis. finalisasi draft), penguncian
 * ikut bertahan sampai transaksi luar selesai -- dan bila transaksi luar
 * dibatalkan, penghitung ikut mundur sehingga tidak ada nomor kosong.
 * Nomor yang sudah **commit** lalu batal dipakai menjadi kosong permanen dan
 * tidak pernah diterbitkan ulang (BR-12).
 *
 * Nomor dikaitkan ke tenant aktif ({@see TenantContext}). Tahun di nomor adalah
 * tahun perolehan; bila kosong atau tidak masuk akal (di luar 1950 sampai tahun
 * ini, BR-14) jatuh ke tahun pencatatan (BR-173).
 */
class AssetNumberIssuer
{
    /**
     * Tahun perolehan paling awal yang masuk akal (BR-14).
     */
    public const EARLIEST_YEAR = 1950;

    public const MAX_SEQUENCE = 999999;

    public function __construct(protected TenantContext $context) {}

    /**
     * Terbitkan nomor aset berikutnya untuk Kategori Induk.
     *
     * @throws AssetNumberException bila kategori bukan Kategori Induk berkode atau urutannya habis
     */
    public function issue(MasterCategory $category, ?int $acquiredYear = null): string
    {
        if ($category->level !== MasterCategory::LEVEL_PARENT || $category->code === null) {
            throw AssetNumberException::notParentCategory($category->name);
        }

        $tenantCode = $this->context->tenant()->code;
        $year = $this->numberYear($acquiredYear);

        if (DB::transactionLevel() === 0) {
            $this->prepare($category);
        }

        $sequence = DB::transaction(fn (): int => $this->nextSequence($category));

        if ($sequence > self::MAX_SEQUENCE) {
            throw AssetNumberException::sequenceExhausted("{$tenantCode}-{$category->code}");
        }

        return sprintf('%s-%s-%06d-%d', $tenantCode, $category->code, $sequence, $year);
    }

    /**
     * Tahun untuk segmen [TAHUN] nomor aset (BR-173, BR-14).
     */
    public function numberYear(?int $acquiredYear): int
    {
        $recordingYear = now()->year;

        if ($acquiredYear === null || $acquiredYear < self::EARLIEST_YEAR || $acquiredYear > $recordingYear) {
            return $recordingYear;
        }

        return $acquiredYear;
    }

    /**
     * Pastikan baris penghitung tiap Kategori Induk sudah ada. Dipanggil DI
     * LUAR transaksi: baris dibuat autocommit dan kuncinya langsung lepas,
     * jadi transaksi pemanggil nanti langsung mengunci baris yang sudah ada
     * tanpa jalur INSERT IGNORE. Baris berisi 0 tidak menghabiskan nomor.
     */
    public function prepare(MasterCategory ...$parents): void
    {
        foreach ($this->uniqueSorted($parents) as $parent) {
            $exists = AssetNumberCounter::query()->where('master_category_id', $parent->id)->exists();

            if (! $exists) {
                $this->insertCounterRow($parent);
            }
        }
    }

    /**
     * Kunci baris penghitung beberapa Kategori Induk sekaligus di awal
     * transaksi, terurut menurut `master_category_id`. Urutan yang seragam
     * menutup deadlock antar dua proses yang butuh kategori yang sama dalam
     * urutan berlawanan (mis. dua impor). Wajib di dalam transaksi.
     */
    public function lockCounters(MasterCategory ...$parents): void
    {
        foreach ($this->uniqueSorted($parents) as $parent) {
            $this->lockCounter($parent);
        }
    }

    /**
     * Naikkan penghitung satu langkah dan kembalikan nilai barunya. Wajib
     * dipanggil di dalam transaksi.
     */
    protected function nextSequence(MasterCategory $category): int
    {
        $counter = $this->lockCounter($category);

        $counter->last_number++;
        $counter->save();

        return $counter->last_number;
    }

    /**
     * Ambil baris penghitung dengan `FOR UPDATE`. Kunci diambil lebih dulu;
     * hanya bila baris belum ada (jalur cadangan) baris dibuat lalu dikunci ulang.
     */
    protected function lockCounter(MasterCategory $category): AssetNumberCounter
    {
        $counter = AssetNumberCounter::query()
            ->where('master_category_id', $category->id)
            ->lockForUpdate()
            ->first();

        if ($counter !== null) {
            return $counter;
        }

        $this->insertCounterRow($category);

        return AssetNumberCounter::query()
            ->where('master_category_id', $category->id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * Buat baris penghitung baru lewat INSERT IGNORE: dua pemanggil pertama
     * yang berlomba tidak boleh saling menjatuhkan lewat pelanggaran UNIQUE.
     * Id dibuat di sini karena insert massal melewati event `creating`.
     */
    protected function insertCounterRow(MasterCategory $category): void
    {
        AssetNumberCounter::query()->withoutGlobalScopes()->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->context->id(),
            'master_category_id' => $category->id,
            'last_number' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<array-key, MasterCategory>  $parents
     * @return list<MasterCategory>
     */
    protected function uniqueSorted(array $parents): array
    {
        $byId = [];

        foreach ($parents as $parent) {
            $byId[$parent->id] = $parent;
        }

        ksort($byId, SORT_STRING);

        return array_values($byId);
    }
}
