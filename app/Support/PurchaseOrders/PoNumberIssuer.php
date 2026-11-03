<?php

namespace App\Support\PurchaseOrders;

use App\Enums\PurchaseOrderType;
use App\Exceptions\PurchaseOrderException;
use App\Models\PoNumberCounter;
use App\Support\Assets\AssetNumberIssuer;
use App\Support\Assets\FiscalCalendar;
use App\Support\Tenancy\TenantContext;
use App\Support\Transfers\InterTenantTransferLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * SATU-SATUNYA penulis `po_number_counters` dan penerbit nomor PO (FR-04 PRD-01, DD-48, ADR-0007 bagian 3,
 * G-194), checkpoint 6.5a. Format `{KODE TENANT}/PO/{R|I}/{urut 4 digit}/{tahun}`, mis. `SY/PO/R/0001/2026`;
 * penghitung per tenant + jenis + tahun. Tahun = tahun hari ini menurut kalender WIB saat Draft dibuat
 * (bukan UTC), dihitung SEKALI oleh penulis lewat {@see self::yearNow()} dan diteruskan ke `prepare()` dan `issue()`. Nomor terbit saat Draft DISIMPAN: rollback transaksi pemanggil mengembalikan penghitung
 * (tidak ada lubang), lubang hanya dari Draft yang kemudian dibatalkan. Lewat 9999:
 * {@see PurchaseOrderException::sequenceExhausted()} dan penghitung tidak bergerak.
 *
 * Pola kunci (sama dengan {@see AssetNumberIssuer} dan {@see InterTenantTransferLedger}, G-67):
 * pemanggil WAJIB memanggil {@see self::prepare()} DI LUAR transaksi lebih dulu, supaya baris penghitung
 * sudah ada dan dua pembuat tidak berlomba menyisipnya di dalam transaksi (gap lock, deadlock). Di dalam
 * transaksi {@see self::issue()} hanya mengunci SATU baris penghitung (EKSKLUSIF), jadi tidak perlu
 * penguncian jamak. Dalam urutan kunci pembuatan Draft, penghitung dikunci SESUDAH aset dan Mitra (analisis
 * 6.5a); penulis Draft dilarang memegang baris penghitung lalu menunggu aset.
 */
class PoNumberIssuer
{
    /** Urutan terbesar yang muat di nomor (4 digit). */
    public const MAX_SEQUENCE = 9999;

    public function __construct(protected TenantContext $context) {}

    /**
     * Pastikan baris penghitung tenant aktif untuk jenis dan tahun itu sudah ada. Dipanggil DI LUAR transaksi
     * (autocommit, nilai 0, tidak menghabiskan nomor); murah dan boleh dipanggil tanpa syarat. `$year` dihitung SEKALI oleh pemanggil
     * (penulis Draft; {@see self::yearNow()}) dan dipakai sama untuk `prepare()` dan `issue()`, supaya pergantian tahun
     * di antara keduanya tidak memisahkan baris yang disiapkan dari baris yang dikunci.
     */
    public function prepare(PurchaseOrderType $type, int $year): void
    {
        $exists = PoNumberCounter::query()->where('po_type', $type->value)->where('year', $year)->exists();

        if (! $exists) {
            $this->insertCounterRow($type, $year);
        }
    }

    /**
     * Terbitkan nomor berikutnya milik tenant aktif untuk jenis dan `$year` itu (tahun yang SAMA dengan `prepare()`).
     * WAJIB di dalam transaksi. Bila baris untuk `$year` belum ada (pergantian tahun setelah `prepare()`), jalur
     * cadangan menyisipnya lewat INSERT IGNORE lalu mengunci ulang.
     *
     * @throws PurchaseOrderException `sequence_exhausted` bila urutan sudah 9999
     */
    public function issue(PurchaseOrderType $type, int $year): IssuedPoNumber
    {
        if (DB::transactionLevel() === 0) {
            throw PurchaseOrderException::numberOutsideTransaction();
        }

        $counter = $this->lockCounter($type, $year);

        if ($counter->last_number >= self::MAX_SEQUENCE) {
            throw PurchaseOrderException::sequenceExhausted($type->value, $year);
        }

        $counter->last_number++;
        $counter->save();

        return new IssuedPoNumber(
            sprintf('%s/PO/%s/%04d/%d', $this->context->tenant()->code, $type->numberLetter(), $counter->last_number, $year),
            $year,
            $counter->last_number,
        );
    }

    /**
     * Tahun pencatatan = tahun hari ini menurut kalender WIB (G-194), bukan `now()->year` UTC.
     */
    public static function yearNow(): int
    {
        return FiscalCalendar::now()->year;
    }

    /**
     * Ambil baris penghitung dengan `FOR UPDATE`, difilter tenant eksplisit selain `TenantScope`. Kunci diambil
     * lebih dulu; hanya bila baris belum ada (jalur cadangan) baris dibuat lalu dikunci ulang.
     */
    protected function lockCounter(PurchaseOrderType $type, int $year): PoNumberCounter
    {
        $query = fn () => PoNumberCounter::query()
            ->where('tenant_id', $this->context->id())
            ->where('po_type', $type->value)
            ->where('year', $year)
            ->lockForUpdate();

        $counter = $query()->first();

        if ($counter !== null) {
            return $counter;
        }

        $this->insertCounterRow($type, $year);

        return $query()->firstOrFail();
    }

    /**
     * Buat baris penghitung lewat INSERT IGNORE: dua pemanggil pertama yang berlomba tidak boleh saling
     * menjatuhkan lewat pelanggaran UNIQUE. Id dibuat di sini karena insert massal melewati event `creating`.
     */
    protected function insertCounterRow(PurchaseOrderType $type, int $year): void
    {
        PoNumberCounter::query()->withoutGlobalScopes()->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->context->id(),
            'po_type' => $type->value,
            'year' => $year,
            'last_number' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
