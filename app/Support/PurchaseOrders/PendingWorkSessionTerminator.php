<?php

namespace App\Support\PurchaseOrders;

use App\Contracts\PurchaseOrders\WorkSessionTerminator;
use App\Models\PurchaseOrder;
use App\Models\User;

/**
 * Implementasi sementara {@see WorkSessionTerminator} (G-200, Q7, checkpoint 6.6a): modul Sesi Kerja (6.7) belum
 * ada, jadi tidak ada sesi yang perlu ditutup dan method ini sengaja kosong. Begitu tabel `work_sessions` lahir,
 * kelas ini WAJIB diganti implementasi sungguhan dan binding di `AppServiceProvider` diubah; test penjaga
 * `WorkSessionTerminatorGuardTest` gagal sampai itu dilakukan.
 */
class PendingWorkSessionTerminator implements WorkSessionTerminator
{
    public function terminateForCancellation(PurchaseOrder $order, User $by): void
    {
        // Modul belum ada: tidak ada sesi yang ditutup.
    }
}
