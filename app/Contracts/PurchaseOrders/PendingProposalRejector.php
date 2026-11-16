<?php

namespace App\Contracts\PurchaseOrders;

use App\Enums\VendorProposalAutoRejection;
use App\Models\Asset;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\VendorProposals\VendorProposalDecider;

/**
 * Penolak otomatis usulan status vendor yang masih menunggu saat PO berakhir (checkpoint 6.9b-1, keputusan pemilik 15-16
 * November 2026, ADR-0013 butir 18). Implementasinya {@see VendorProposalDecider} (binding di `AppServiceProvider`; pola
 * {@see WorkSessionTerminator}); `PendingProposalRejectorGuardTest` (D18) membuktikan Batal sungguhan menolak usulan tanpa
 * penggantian binding.
 *
 * KONTRAK PEMANGGIL: {@see PurchaseOrderLifecycle::guardTransition()} memanggilnya SATU kali per pembatalan (kelak
 * penutupan, 6.11), DI DALAM transaksi pemanggil, sesudah SEMUA aset PO terkunci eksklusif, baris PO terkunci, dan baris item
 * PO terkunci, dan SEBELUM {@see WorkSessionTerminator} (Sesi Kerja tetap dikunci PALING AKHIR). Implementasi tidak mengunci
 * aset atau PO lagi; usulan dicari TANPA kunci lalu dikunci lewat KUNCI UTAMA terurut.
 */
interface PendingProposalRejector
{
    /**
     * Tolak SEMUA usulan menunggu milik `$lockedOrder`: `decided_by` = `$by`, `decision_note` = `$note`, `auto_rejection` = `$why`,
     * slot dikosongkan, dan satu Tindak Lanjut terbuka lahir per usulan (Q-B1).
     *
     * @param  array<string, Asset>  $lockedAssets  aset PO yang SUDAH terkunci eksklusif, kunci = id huruf kecil
     * @return int jumlah usulan yang ditolak
     */
    public function rejectPendingForEndedOrder(PurchaseOrder $lockedOrder, array $lockedAssets, VendorProposalAutoRejection $why, User $by, string $note): int;
}
