<?php

namespace App\Support\Assets;

use App\Contracts\Assets\AssetTransactionConditions;
use App\Exceptions\AssetLoanException;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\Borrower;
use App\Models\User;
use App\Support\Transfers\InterTenantTransferLedger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya pembuat baris peminjaman `asset_loans` dan penyala
 * `assets.is_on_loan` (BR-19, BR-131, BR-132, BR-148, G-85..G-87, DD-33),
 * checkpoint 5.4a. Pasangannya, {@see AssetLoanReturner}, menutup peminjaman dan
 * mematikan penanda. Perubahan `is_on_loan` di luar keduanya ditolak penjaga di
 * {@see Asset::booted()}.
 *
 * Yang TIDAK disentuh: status aset, lokasi (BR-132), Divisi Pengelola, nomor
 * aset, dan komponen Tipe B. `is_on_loan` penanda terpisah dari status (DD-33).
 * Peminjam "Internal" (`internal_tenant_id` terisi) menulis satu baris Buku Perpindahan Antar Tenant lewat InterTenantTransferLedger (5.5a, G-161).
 * Peminjaman mundur yang tumpang-tindih dan periode Stock Opname berjalan tidak
 * diperiksa (keputusan pemilik 11 Oktober 2026).
 *
 * Dalam satu transaksi tanpa retry dan dengan urutan kunci baku (G-70):
 * aset (eksklusif) -> baris status aset (bersama) -> Peminjam (bersama). Langkah:
 *
 *  1. Tanggal dari isian diperiksa SEBELUM mengunci: bentuk `Y-m-d` ketat dan tanggal
 *     kalender nyata, rentang 2000-01-01 sampai 2099-12-31 ({@see FiscalCalendar}),
 *     tanggal pinjam tidak melewati hari ini WIB, rencana kembali tidak sebelum
 *     tanggal pinjam (sama boleh).
 *  2. Baris aset dikunci (`lockForUpdate`); semua pembacaan sesudahnya dari baris
 *     terkunci itu, bukan dari instans pemanggil yang bisa basi.
 *  3. Larangan, urutan `already_on_loan` -> `status_locked` -> `in_active_purchase_order`
 *     ({@see self::blockingReason()}). Penanda `mengunci_transaksi` dibaca langsung
 *     ({@see TransactionLockingStatus}), termasuk status buatan Admin.
 *  4. Peminjam: aktif, belum dibuang, di tenant aset; dibaca dengan kunci bersama.
 *     Tidak ada / tenant lain / nonaktif / dibuang menghasilkan pesan yang sama. Peminjam
 *     Internal yang tenant sasarannya nonaktif/terhapus lunak ditolak dengan alasan
 *     tersendiri `internal_tenant_inactive` (G-168 butir 1, 5.5b).
 *  5. INSERT. UNIQUE `open_asset_id` adalah lapis terakhir bila kunci aset terlewat;
 *     pelanggarannya dipetakan ke `already_on_loan`, pelanggaran unik lain dilempar ulang.
 *  6. `is_on_loan` dinyalakan di dalam {@see Asset::unlocking()}; `updated_at` aset naik,
 *     jadi form Edit yang terbuka menjadi basi (sama seperti pemindahan).
 *
 * Celah yang diketahui (G-66): Peminjam yang dibuang sesudah dikunci bersama tetap
 * berlomba dengan `isInUse` lalu `discard`; tidak diperlebar di sini.
 */
class AssetLoanRecorder
{
    public function __construct(
        protected AssetTransactionConditions $conditions,
        protected InterTenantTransferLedger $ledger,
    ) {}

    /**
     * Catat peminjaman aset (SCR-F04).
     *
     * SYARAT PEMANGGIL (sama dengan G-123): jangan dipanggil di dalam transaksi luar yang
     * sudah membaca sebelum kunci aset (snapshot REPEATABLE READ terbentuk pada pembacaan
     * pertama, sehingga bacaan sesudah kunci aset bisa basi).
     *
     * @param  string  $loanDate  `Y-m-d`; klien mengisi bawaan hari ini WIB
     * @param  string  $plannedReturnDate  `Y-m-d`
     *
     * @throws AssetLoanException
     */
    public function record(
        Asset $asset,
        string $borrowerId,
        string $loanDate,
        string $plannedReturnDate,
        ?string $note,
        User $by,
    ): AssetLoan {
        $this->assertDates($asset, $loanDate, $plannedReturnDate);

        // Baris penghitung nomor Buku disiapkan DI LUAR transaksi, tanpa syarat (G-161, G-67).
        $this->ledger->prepare();

        // Catatan dipangkas dan kosong menjadi null, sama dengan catatan kondisi pengembalian.
        $note = $note === null ? null : trim($note);
        $note = $note === '' ? null : $note;

        $loan = DB::transaction(function () use ($asset, $borrowerId, $loanDate, $plannedReturnDate, $note, $by): AssetLoan {
            /** @var Asset $locked */
            $locked = Asset::query()->lockForUpdate()->findOrFail($asset->getKey());

            $blocking = $this->blockingReason($locked, lockStatus: true);

            if ($blocking !== null) {
                throw AssetLoanException::forBlockingReason($blocking, $locked->id);
            }

            $borrower = $this->assertBorrowerUsable($locked, $borrowerId);

            $loan = new AssetLoan([
                'asset_id' => $locked->id,
                'borrower_id' => $borrowerId,
                'loan_date' => $loanDate,
                'planned_return_date' => $plannedReturnDate,
                'note' => $note,
                'created_by' => $by->id,
            ]);
            // Tenant peminjaman selalu tenant asetnya (ADR-0001), bukan tebakan konteks.
            $loan->tenant_id = $locked->tenant_id;

            try {
                $loan->save();
            } catch (UniqueConstraintViolationException $e) {
                if (! self::isOpenLoanUniqueViolation($e)) {
                    throw $e;
                }

                throw AssetLoanException::alreadyOnLoan($locked->id);
            }

            // Peminjam Internal: satu panggilan Buku di transaksi yang sama (ADR-0012 butir 8, G-161).
            $this->ledger->recordLoanOpened($locked, $loan, $borrower, $by);

            Asset::unlocking(['is_on_loan'], function () use ($locked, $by): void {
                $locked->is_on_loan = true;
                $locked->updated_by = $by->id;
                $locked->save();
            });

            return $loan;
        }, 1);

        $asset->refresh();
        $asset->unsetRelation('openLoan');
        $asset->unsetRelation('loans');

        return $loan;
    }

    /**
     * Alasan larangan pinjam yang berlaku untuk aset ini, atau null bila boleh
     * (G-86). Satu-satunya sumber aturan larangan: dipakai {@see self::record()} pada
     * baris yang SUDAH terkunci, dan dipakai layar 5.4b TANPA kunci sebagai petunjuk
     * saja (hasilnya bisa basi; yang menentukan tetap pencatatan itu sendiri). Urutan:
     * sudah dipinjam, status mengunci, PO aktif. Pemeriksaan Peminjam dan tanggal bukan
     * bagian dari aturan ini karena bergantung pada isian.
     *
     * @param  bool  $lockStatus  true hanya di jalur berkunci, lihat {@see TransactionLockingStatus::locks()}
     * @return string|null salah satu `AssetLoanException::REASON_*`
     */
    public function blockingReason(Asset $asset, bool $lockStatus = false): ?string
    {
        if ($asset->is_on_loan) {
            return AssetLoanException::REASON_ALREADY_ON_LOAN;
        }

        if (TransactionLockingStatus::locks($asset, $lockStatus)) {
            return AssetLoanException::REASON_STATUS_LOCKED;
        }

        if ($this->conditions->isInActivePurchaseOrder($asset)) {
            return AssetLoanException::REASON_IN_ACTIVE_PURCHASE_ORDER;
        }

        return null;
    }

    /**
     * Apakah pelanggaran unik ini milik UNIQUE `open_asset_id` (peminjaman terbuka
     * kedua). Pelanggaran unik lain tidak boleh disamarkan sebagai `already_on_loan`.
     * MySQL menyebut `asset_loans.asset_loans_open_asset_id_unique`; SQLite menyebut
     * `asset_loans.open_asset_id`.
     */
    public static function isOpenLoanUniqueViolation(UniqueConstraintViolationException $e): bool
    {
        $message = $e->getMessage();

        return str_contains($message, 'asset_loans.asset_loans_open_asset_id_unique')
            || str_contains($message, 'asset_loans.open_asset_id');
    }

    /**
     * Tanggal dari isian, diperiksa sebelum kunci apa pun diambil.
     *
     * @throws AssetLoanException
     */
    protected function assertDates(Asset $asset, string $loanDate, string $plannedReturnDate): void
    {
        foreach (['loan_date' => $loanDate, 'planned_return_date' => $plannedReturnDate] as $field => $value) {
            if (FiscalCalendar::parseStrictDate($value) === null || ! FiscalCalendar::isWithinSupportedRange($value)) {
                throw AssetLoanException::dateOutOfRange($field, (string) $asset->getKey());
            }
        }

        if ($loanDate > FiscalCalendar::today()->toDateString()) {
            throw AssetLoanException::loanDateInFuture((string) $asset->getKey());
        }

        if ($plannedReturnDate < $loanDate) {
            throw AssetLoanException::plannedBeforeLoan((string) $asset->getKey());
        }
    }

    /**
     * Peminjam harus ada di tenant aset, aktif, dan belum dibuang. Dibaca dengan
     * kunci BERSAMA supaya tidak dinonaktifkan di tengah pencatatan (celah buang: G-66).
     *
     * @throws AssetLoanException
     */
    protected function assertBorrowerUsable(Asset $locked, string $borrowerId): Borrower
    {
        /** @var Borrower|null $borrower */
        $borrower = Borrower::query()
            ->withTrashed()
            ->where('tenant_id', $locked->tenant_id)
            ->whereKey($borrowerId)
            ->sharedLock()
            ->first();

        if ($borrower === null || ! $borrower->is_active || $borrower->trashed()) {
            throw AssetLoanException::borrowerUnavailable($locked->id, $borrowerId);
        }

        // Peminjam Internal yang tenant sasarannya nonaktif/terhapus ditolak (G-168 butir 1).
        // Tanpa kunci pada baris tenant dan tanpa mengubah urutan kunci; pengembalian tidak memeriksanya.
        if (! $borrower->hasUsableLoanTarget()) {
            throw AssetLoanException::internalTenantInactive($locked->id, $borrowerId);
        }

        return $borrower;
    }
}
