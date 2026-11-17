<?php

namespace App\Support\FollowUps;

use App\Enums\FollowUpStatus;
use App\Exceptions\FollowUpException;
use App\Models\FollowUpItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * SATU-SATUNYA penutup baris Daftar Tindak Lanjut `follow_up_items` (BR-45, FR-15, UF-10, checkpoint 6.10a, DA-6.10-2..4). Petugas
 * Inventaris menutup baris dengan catatan penutupan WAJIB; penutupan isi-sekali (tanpa buka ulang, tanpa ubah catatan). Pembuat baris
 * tetap hanya `VendorProposalDecider` (dijaga `VendorProposalSingleWriterGuardTest`, K14). Pemindahan aset TIDAK menutup baris
 * (G-206); bila 6.11 (PO Ditutup) atau Fase 8 kelak menutup baris otomatis, WAJIB lewat kelas ini (varian baru diputuskan di sana).
 *
 * URUTAN KUNCI = SATU KUNCI (rencana 6.10 C1; DILARANG menambah bacaan atau kunci di depannya, snapshot InnoDB, M66b):
 *  1. [DI LUAR transaksi, tanpa kunci] catatan diperiksa murni ({@see self::normalizeNote()}); id baris diambil dari instans pemanggil
 *     tanpa bacaan tambahan;
 *  2. BEGIN -> baris Tindak Lanjut EKSKLUSIF lewat KUNCI UTAMA sebagai pernyataan PERTAMA (`lockForUpdate()->findOrFail($id)`;
 *     DILARANG `where(...)->lockForUpdate()`: kunci lewat kolom memasang gap lock di indeks `fui_tenant_status_idx` dan menahan
 *     sisipan Tindak Lanjut baru milik pemutus atau Batal PO). Catatan: TenantScope menambah `and tenant_id = ?` pada
 *     `lockForUpdate()->findOrFail()`; di REPEATABLE READ id milik tenant lain tetap dikunci X (baris ada) dan id yang tidak ada
 *     memasang GAP lock. Hari ini tak terjangkau: binding rute 404 lebih dulu dan baris tidak pernah dihapus. FM3 membuktikan
 *     kunci yang dipasang;
 *  3. status harus masih `terbuka` (kalau tidak `already_closed`);
 *  4. UPDATE di dalam `FollowUpItem::unlocking()` (status, pelaku, waktu, catatan sekaligus).
 * DILARANG mengunci aset, usulan, atau PO (DA-6.10-2): menutup tidak bergantung pada keadaan aset maupun PO (aset yang masih dalam PO
 * aktif atau masih di vendor tetap boleh; catatan wajib yang menjelaskannya). Analisis siklus kunci: pemutus dan Batal PO mengunci aset X
 * lalu MENYISIP baris Tindak Lanjut BARU (baris berbeda, kunci utama uuid7 per rekaman, tanpa gap lock); penutup hanya memegang satu
 * baris lama; tidak ada siklus. UPDATE memasang kunci BERSAMA pada baris `users` (`closed_by`) dan `tenants` (pemeriksaan kunci asing indeks `fui_tenant_status_idx`)
 * lewat kunci asing, terbukti FM3 (data_locks); paling buruk penutup menunggu pengedit pengguna atau tenant dan batas tunggu (1205) / deadlock (1213) diserahkan ke pemanggil lewat `ConcurrencyFailure`, semua
 * tulisan digulung.
 *
 * SYARAT PEMANGGIL: pintu publik dipanggil sebagai transaksi TERLUAR (hanya dari controller; syarat docblock, bukan penjaga kode,
 * pola G-235) dan jangan dari transaksi luar yang sudah membaca (snapshot REPEATABLE READ). TenantContext WAJIB tenant petugas
 * (baris tenant lain = `ModelNotFoundException`). Penutup TIDAK memeriksa peran: wewenang `maintenance.followup.manage` DAN
 * `maintenance.view` ada di `FollowUpItemPolicy` dan rute (`can:close,followUpItem`).
 */
class FollowUpCloser
{
    /** Batas karakter catatan penutupan (DA-6.10-3; pola catatan keputusan usulan). */
    public const NOTE_MAX = 1000;

    /**
     * Tutup satu Tindak Lanjut terbuka dengan catatan penutupan.
     *
     * @throws FollowUpException `note_required`, `note_too_long`, `already_closed`
     */
    public function close(FollowUpItem $item, User $by, string $note): FollowUpItem
    {
        // Langkah 1: tanpa kunci, di luar transaksi.
        $note = self::normalizeNote($note);
        $id = (string) $item->getKey();

        return DB::transaction(function () use ($id, $by, $note): FollowUpItem {
            // Langkah 2: satu-satunya kunci, lewat kunci utama, pernyataan pertama.
            /** @var FollowUpItem $locked */
            $locked = FollowUpItem::query()->lockForUpdate()->findOrFail($id);

            // Langkah 3: penutupan isi-sekali.
            if ($locked->status !== FollowUpStatus::Terbuka) {
                throw FollowUpException::alreadyClosed($id);
            }

            // Langkah 4: kolom penutupan hanya berubah di sini.
            FollowUpItem::unlocking(FollowUpItem::GUARDED_COLUMNS, function () use ($locked, $by, $note): void {
                $locked->forceFill([
                    'status' => FollowUpStatus::Ditutup,
                    'closed_by' => $by->getKey(),
                    'closed_at' => CarbonImmutable::now('UTC'),
                    'closed_note' => $note,
                ])->save();
            });

            return $locked;
        }, 1);
    }

    /**
     * Catatan penutupan: pemeriksaan murni (tanpa query), SEBELUM transaksi. SATU sumber aturan catatan (DA-6.10-3).
     *
     * @throws FollowUpException `note_required`, `note_too_long`
     */
    public static function normalizeNote(string $note): string
    {
        $note = trim($note);

        if ($note === '') {
            throw FollowUpException::noteRequired();
        }

        if (mb_strlen($note) > self::NOTE_MAX) {
            throw FollowUpException::noteTooLong(self::NOTE_MAX);
        }

        return $note;
    }
}
