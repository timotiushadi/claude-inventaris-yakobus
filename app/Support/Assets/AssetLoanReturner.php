<?php

namespace App\Support\Assets;

use App\Exceptions\AssetLoanException;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\User;
use App\Support\Transfers\InterTenantTransferLedger;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya penutup peminjaman: mengisi kolom pengembalian `asset_loans`
 * SEKALI dan mematikan `assets.is_on_loan` (BR-19, BR-133, G-85..G-87, DD-33),
 * checkpoint 5.4a. Pasangannya, {@see AssetLoanRecorder}, membuka peminjaman.
 * Kolom pengembalian hanya berubah di dalam {@see AssetLoan::unlocking()}; satu-satunya
 * pemanggilnya ada di sini.
 *
 * Pengembalian SELALU boleh (G-86): tanpa pemeriksaan status aset, Purchase Order,
 * maupun keadaan Peminjam -- aset yang kini berstatus mengunci, atau Peminjam yang
 * sudah dinonaktifkan atau dibuang, tetap bisa dikembalikan. Status aset, lokasi
 * (BR-132), Divisi Pengelola, nomor aset, dan komponen Tipe B tidak disentuh.
 *
 * Dalam satu transaksi tanpa retry dan dengan urutan kunci baku (G-70): aset
 * (eksklusif) -> baris peminjaman (eksklusif, lewat kunci utama). Status dan
 * Peminjam tidak dikunci. Langkah:
 *
 *  1. Bentuk dan rentang tanggal kembali diperiksa SEBELUM mengunci (sama dengan
 *     {@see AssetLoanRecorder}); nama pengembali dipangkas dan wajib.
 *  2. Aset dikunci, lalu baris peminjaman dibaca ulang berkunci; semua keputusan
 *     sesudahnya dari baris terkunci itu, bukan dari instans pemanggil yang bisa basi.
 *  3. Sudah punya `actual_return_date` = `already_returned` (konflik).
 *  4. Tanggal kembali tidak melewati hari ini WIB dan tidak sebelum tanggal pinjam
 *     (sama boleh).
 *  5. Kolom pengembalian diisi, `returned_by` = pengguna, `updated_at` naik.
 *  6. `is_on_loan` dimatikan di dalam {@see Asset::unlocking()}; `updated_at` aset naik.
 *
 * SYARAT PEMANGGIL (sama dengan G-123): jangan dipanggil di dalam transaksi luar yang
 * sudah membaca sebelum kunci aset (snapshot REPEATABLE READ terbentuk pada pembacaan
 * pertama, sehingga bacaan sesudah kunci bisa basi).
 */
class AssetLoanReturner
{
    public function __construct(
        protected InterTenantTransferLedger $ledger,
    ) {}

    /**
     * Catat pengembalian (SCR-F05/F06).
     *
     * @param  string  $actualReturnDate  `Y-m-d`
     * @param  string  $returnedByName  nama orang yang mengembalikan; dipangkas, wajib
     *
     * @throws AssetLoanException
     */
    public function returnLoan(
        AssetLoan $loan,
        string $actualReturnDate,
        string $returnedByName,
        ?string $returnConditionNote,
        User $by,
    ): AssetLoan {
        if (FiscalCalendar::parseStrictDate($actualReturnDate) === null || ! FiscalCalendar::isWithinSupportedRange($actualReturnDate)) {
            throw AssetLoanException::dateOutOfRange('actual_return_date', $loan->asset_id, $loan->id);
        }

        $returnedByName = trim($returnedByName);

        if ($returnedByName === '') {
            throw AssetLoanException::emptyReturner();
        }

        $note = $returnConditionNote === null ? null : trim($returnConditionNote);
        $note = $note === '' ? null : $note;

        // Baris penghitung nomor Buku disiapkan DI LUAR transaksi, tanpa syarat (G-161, G-67).
        $this->ledger->prepare();

        DB::transaction(function () use ($loan, $actualReturnDate, $returnedByName, $note, $by): void {
            /** @var Asset $asset */
            $asset = Asset::query()->lockForUpdate()->findOrFail($loan->asset_id);

            /** @var AssetLoan $locked */
            $locked = AssetLoan::query()->whereKey($loan->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->actual_return_date !== null) {
                throw AssetLoanException::alreadyReturned($asset->id, $locked->id);
            }

            if ($actualReturnDate > FiscalCalendar::today()->toDateString()) {
                throw AssetLoanException::returnInFuture($asset->id, $locked->id);
            }

            if ($actualReturnDate < $locked->loan_date->toDateString()) {
                throw AssetLoanException::returnBeforeLoan($asset->id, $locked->id);
            }

            AssetLoan::unlocking(AssetLoan::RETURN_COLUMNS, function () use ($locked, $actualReturnDate, $returnedByName, $note, $by): void {
                $locked->forceFill([
                    'actual_return_date' => $actualReturnDate,
                    'returned_by_name' => $returnedByName,
                    'return_condition_note' => $note,
                    'returned_by' => $by->id,
                ])->save();
            });

            // Satu panggilan Buku (Dikembalikan + Selesai). Toleran: kegagalannya TIDAK
            // menggagalkan pengembalian (G-86, G-161 butir 2); ketidakcocokan tampil sebagai Tertahan.
            $this->ledger->recordLoanReturned($asset, $locked, $locked->borrower, $by);

            Asset::unlocking(['is_on_loan'], function () use ($asset, $by): void {
                $asset->is_on_loan = false;
                $asset->updated_by = $by->id;
                $asset->save();
            });
        }, 1);

        $loan->refresh();

        if ($loan->relationLoaded('asset')) {
            $loan->asset->refresh();
        }

        return $loan;
    }
}
