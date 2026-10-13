<?php

namespace App\Support\Transfers;

use App\Enums\GiftValuationPolicy;
use App\Enums\TaxGroup;
use App\Exceptions\GiftValuationException;
use App\Models\InterTenantGrantValuation;
use App\Support\Assets\AssetFinalizer;
use App\Support\Assets\FiscalCalendar;
use Carbon\CarbonImmutable;

/**
 * SATU-SATUNYA tempat yang menghitung nilai, tanggal perolehan, dan umur ekonomis aset hasil hibah
 * antar tenant (ADR-0012 Klarifikasi butir d, G-97, G-168 butir 5), checkpoint 5.6b. Aturan uang:
 * pemanggil ({@see AssetFinalizer}, pratinjau layar) tidak boleh menulis rumus;
 * beralih kebijakan = ubah konfigurasi `GIFT_VALUATION_POLICY`, tanpa migrasi dan tanpa mengubah
 * pemanggil. Tidak berlaku surut (hanya finalisasi yang terjadi sesudah konfigurasi diubah) dan
 * kebijakan tidak dicatat per aset (pertanyaan terbuka G-168 butir 5 TETAP terbuka).
 *
 * Masukan HANYA potret nilai ({@see InterTenantGrantValuation}) yang dibawa tenant asal: tujuan tidak
 * membaca aset asal (BR-145). Nilai buku saat ini selalu sama dengan nilai perolehan (penyusutan baru
 * lahir di Fase 9).
 *
 * OPSI A `original_cost` (berlaku sementara): salin APA ADANYA harga, biaya lain-lain, nilai
 * perolehan, tanggal perolehan, umur ekonomis, kelompok pajak, dan kedua nilai buku (null tetap
 * null). Umur sisa TIDAK disimpan; penyusutan Fase 9 menurunkannya dari tanggal perolehan dan umur.
 *
 * OPSI B `book_value` (BELUM FINAL, default arsitek): nilai buku AKUNTANSI saat hibah menjadi harga
 * dan nilai perolehan baru (biaya lain-lain kosong, null); nilai buku akuntansi baru = nilai perolehan
 * baru; nilai buku PAJAK baru = nilai buku pajak asli; tanggal perolehan = `$receivedOn` (hari, bulan,
 * tahun WIB); umur ekonomis = sisa umur dibulatkan KE ATAS dalam tahun kalender, minimal 1, dihitung
 * dari tanggal perolehan asli dan umur asli sampai `$receivedOn`; kelompok pajak disalin. Umur asli
 * null memberi umur null (tidak ada yang dihitung).
 */
class GiftValuationResolver
{
    /**
     * Kebijakan yang berlaku. Kosong = bawaan `original_cost`; nilai lain yang tak dikenal melempar.
     *
     * @throws GiftValuationException
     */
    public function policy(): GiftValuationPolicy
    {
        $configured = config('inventory.gift_valuation_policy');

        if ($configured === null || (is_string($configured) && trim($configured) === '')) {
            return GiftValuationPolicy::OriginalCost;
        }

        $policy = is_string($configured) ? GiftValuationPolicy::tryFrom(trim($configured)) : null;

        return $policy ?? throw GiftValuationException::forUnknownPolicy(is_scalar($configured) ? (string) $configured : get_debug_type($configured));
    }

    /**
     * @param  CarbonImmutable  $receivedOn  tanggal finalisasi (hari kalender WIB); dipakai hanya opsi B
     *
     * @throws GiftValuationException
     */
    public function resolve(InterTenantGrantValuation $snapshot, CarbonImmutable $receivedOn): GiftValuation
    {
        return match ($this->policy()) {
            GiftValuationPolicy::OriginalCost => $this->originalCost($snapshot),
            GiftValuationPolicy::BookValue => $this->bookValue($snapshot, $receivedOn),
        };
    }

    protected function originalCost(InterTenantGrantValuation $snapshot): GiftValuation
    {
        return new GiftValuation(
            purchasePrice: $snapshot->purchase_price,
            otherCosts: $snapshot->other_costs,
            acquisitionValue: $snapshot->acquisition_value,
            acquiredDay: $snapshot->acquired_day,
            acquiredMonth: $snapshot->acquired_month,
            acquiredYear: $snapshot->acquired_year,
            usefulLifeYears: $snapshot->useful_life_years,
            taxGroup: $this->taxGroup($snapshot),
            bookValueAccounting: $snapshot->book_value_accounting,
            bookValueTax: $snapshot->book_value_tax,
            policy: GiftValuationPolicy::OriginalCost,
        );
    }

    protected function bookValue(InterTenantGrantValuation $snapshot, CarbonImmutable $receivedOn): GiftValuation
    {
        $received = $receivedOn->setTimezone(FiscalCalendar::TIMEZONE)->startOfDay();
        $book = $snapshot->book_value_accounting;

        return new GiftValuation(
            purchasePrice: $book,
            otherCosts: null,
            acquisitionValue: $book,
            acquiredDay: $received->day,
            acquiredMonth: $received->month,
            acquiredYear: $received->year,
            usefulLifeYears: $this->remainingLifeYears($snapshot, $received),
            taxGroup: $this->taxGroup($snapshot),
            bookValueAccounting: $book,
            bookValueTax: $snapshot->book_value_tax,
            policy: GiftValuationPolicy::BookValue,
        );
    }

    /**
     * Sisa umur dalam tahun kalender, dibulatkan ke atas, minimal 1: kecil-nya `n` sehingga
     * `$received + n tahun` tidak lebih awal dari akhir umur asli (tanggal perolehan asli + umur asli).
     * Berhitung dengan bilangan bulat (tanpa pecahan) supaya tepat di batas tahun.
     */
    protected function remainingLifeYears(InterTenantGrantValuation $snapshot, CarbonImmutable $received): ?int
    {
        $life = $snapshot->useful_life_years;

        if ($life === null) {
            return null;
        }

        if ($snapshot->acquired_day === null || $snapshot->acquired_month === null || $snapshot->acquired_year === null) {
            throw GiftValuationException::forIncompleteAcquisitionDate((string) $snapshot->inter_tenant_transfer_id);
        }

        $acquired = CarbonImmutable::create($snapshot->acquired_year, $snapshot->acquired_month, 1, 0, 0, 0, FiscalCalendar::TIMEZONE);
        $acquired = $acquired->setDate($snapshot->acquired_year, $snapshot->acquired_month, min($snapshot->acquired_day, $acquired->daysInMonth));
        $end = $acquired->addYearsNoOverflow($life)->startOfDay();

        $years = 1;

        while ($received->addYearsNoOverflow($years)->lt($end)) {
            $years++;
        }

        return $years;
    }

    protected function taxGroup(InterTenantGrantValuation $snapshot): ?TaxGroup
    {
        if ($snapshot->tax_group === null) {
            return null;
        }

        // Kode tak dikenal = data rusak: gagal keras, bukan diam-diam menjadi null (nilai pajak aset salah).
        return TaxGroup::tryFrom($snapshot->tax_group)
            ?? throw GiftValuationException::forUnknownTaxGroup((string) $snapshot->inter_tenant_transfer_id, $snapshot->tax_group);
    }
}
