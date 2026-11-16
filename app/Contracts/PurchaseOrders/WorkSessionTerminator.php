<?php

namespace App\Contracts\PurchaseOrders;

use App\Models\PurchaseOrder;
use App\Models\User;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\WorkSessions\WorkSessionManager;

/**
 * Penutup Sesi Kerja milik PO yang sedang dibatalkan (G-200, G-288, Q7, checkpoint 6.6a). Sejak 6.7a implementasinya
 * {@see WorkSessionManager} (binding di `AppServiceProvider`; menggantikan implementasi sementara 6.6a); test penjaga
 * `WorkSessionTerminatorGuardTest` (D17) membuktikan pembatalan sungguhan menutup sesi tanpa penggantian binding.
 *
 * KONTRAK PEMANGGIL: {@see PurchaseOrderLifecycle} memanggilnya SATU kali per
 * pembatalan, DI DALAM transaksi Batal, sesudah aset terkunci eksklusif, baris PO terkunci, baris item PO terkunci, DAN (sejak
 * 6.9b-1) usulan status vendor yang menunggu ditolak otomatis ({@see PendingProposalRejector}, dipanggil SEBELUM terminator),
 * sebelum tulisan status mana pun. Implementasi wajib: berjalan di transaksi yang sama (galat = seluruh batal dibatalkan),
 * mengunci Sesi Kerja PALING AKHIR lewat KUNCI UTAMA sebagai anak PO (bukan kunci rentang `purchase_order_id` atau
 * `open_purchase_order_id`), dan tidak mengunci aset atau PO lagi. Catatan snapshot: bacaan usulan oleh penolak (sebelum terminator)
 * membentuk snapshot transaksi; pemeriksaan ulang sesudah kunci (status sesi dibaca dari baris terkunci) wajib dipertahankan.
 */
interface WorkSessionTerminator
{
    /**
     * Tutup Sesi Kerja PO ini yang masih terbuka (`closed_reason = po_dibatalkan`, `closed_by` = `$by`; sesi yang sudah
     * lewat batas ditulis `otomatis`). Dipanggil hanya untuk transisi menuju Dibatalkan.
     */
    public function terminateForCancellation(PurchaseOrder $order, User $by): void;
}
