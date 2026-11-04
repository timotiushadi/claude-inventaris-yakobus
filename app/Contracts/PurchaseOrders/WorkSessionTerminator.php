<?php

namespace App\Contracts\PurchaseOrders;

use App\Models\PurchaseOrder;
use App\Models\User;
use App\Support\PurchaseOrders\PendingWorkSessionTerminator;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;

/**
 * Penutup Sesi Kerja milik PO yang sedang dibatalkan (G-200, Q7, checkpoint 6.6a). Sesi Kerja (6.7) belum ada,
 * jadi implementasi sementara {@see PendingWorkSessionTerminator} menjawab "modul belum ada" dan tidak melakukan
 * apa pun; test penjaga `WorkSessionTerminatorGuardTest` GAGAL begitu tabel `work_sessions` lahir sementara
 * binding masih implementasi sementara itu (pola `AssetTransactionConditionsGuardTest`).
 *
 * KONTRAK PEMANGGIL: {@see PurchaseOrderLifecycle} memanggilnya SATU kali per
 * pembatalan, DI DALAM transaksi Batal, sesudah aset terkunci eksklusif dan baris PO terkunci, sebelum tulisan
 * status mana pun. Implementasi sungguhan (6.7) wajib: berjalan di transaksi yang sama (galat = seluruh batal
 * dibatalkan), mengunci Sesi Kerja lewat KUNCI UTAMA sebagai anak PO (bukan kunci rentang `purchase_order_id`),
 * dan tidak mengunci aset atau PO lagi.
 */
interface WorkSessionTerminator
{
    /**
     * Tutup Sesi Kerja PO ini yang masih terbuka. Dipanggil hanya untuk transisi menuju Dibatalkan.
     */
    public function terminateForCancellation(PurchaseOrder $order, User $by): void;
}
