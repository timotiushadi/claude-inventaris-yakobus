<?php

namespace App\Contracts\PurchaseOrders;

use App\Exceptions\PurchaseOrderException;
use App\Models\Asset;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Support\Maintenance\VendorCompletionScheduleAdvancer;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;

/**
 * "Perbarui jadwal aset PO ini" saat PO Ditutup (checkpoint 6.11e, Q-G4 = C, Q-I1 sampai Q-I8). Implementasinya
 * {@see VendorCompletionScheduleAdvancer} (binding di `AppServiceProvider`; pola {@see PendingProposalRejector}).
 *
 * KONTRAK PEMANGGIL: {@see PurchaseOrderLifecycle} memanggil {@see self::advanceForClosedOrder()} SATU kali, hanya pada transisi
 * Ditutup dengan kotak dicentang, DI DALAM transaksi pemanggil, sesudah semua aset PO, PO, dan baris PO terkunci eksklusif dan
 * sesudah penolakan otomatis usulan status vendor. {@see self::normalizeExpected()} dipanggil SEBELUM berkas disimpan.
 */
interface ClosingScheduleAdvancer
{
    /**
     * Peta "yang dilihat dialog": id aset => `next_due_at` (`Y-m-d`) tiap aset yang akan dimajukan. MURNI (nol kueri).
     *
     * @return array<string, string> kunci UUID huruf kecil; paling banyak sebanyak baris maksimum PO
     *
     * @throws PurchaseOrderException `schedules_invalid`
     */
    public function normalizeExpected(mixed $expected): array;

    /**
     * Keadaan tiap aset PO terhadap jadwalnya, TANPA kunci (petunjuk dialog, bisa basi; penentu akhir
     * {@see self::advanceForClosedOrder()}). Jumlah kueri tetap berapa pun jumlah asetnya.
     *
     * @param  iterable<Asset>  $assets  aset baris PO dengan `master_status_id` termuat
     * @return array<string, array{next_due_at: string|null, outcome: 'advance'|'skip', skip_reason: string|null}> kunci = id aset
     */
    public function candidates(PurchaseOrder $order, iterable $assets): array;

    /**
     * Majukan jadwal aset PO yang Ditutup. Himpunan yang benar-benar dimajukan (id aset => tenggat sebelumnya, dibaca dari baris
     * terkunci) harus SAMA PERSIS dengan `$expected`; kalau tidak seluruh Ditutup ditolak (Q-I5 = A).
     *
     * @param  array<string, Asset>  $lockedAssets  aset PO yang SUDAH terkunci eksklusif, kunci = id huruf kecil
     * @param  array<string, string>  $expected  hasil {@see self::normalizeExpected()}
     *
     * @throws PurchaseOrderException `schedule_changed`
     */
    public function advanceForClosedOrder(PurchaseOrder $lockedOrder, array $lockedAssets, array $expected, User $by): void;
}
