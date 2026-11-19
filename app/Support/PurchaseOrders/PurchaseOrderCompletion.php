<?php

namespace App\Support\PurchaseOrders;

use App\Models\PurchaseOrder;
use App\Support\Concurrency\ConcurrencyFailure;
use App\Support\VendorWork\VendorWorkCrosscheck;
use App\Support\WorkSessions\WorkSessionManager;
use App\Support\WorkSessions\WorkSessionSubmitResult;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pemicu Selesai otomatis sesudah vendor Kirim Hasil Sesi (checkpoint 6.11a, Q-G1 = A, ADR-0013 butir 19, C2). SATU-SATUNYA
 * pemanggil {@see PurchaseOrderLifecycle::completeAfterSubmission()} dan SATU-SATUNYA yang dipanggil `PortalSubmitController`
 * (penjaga K24).
 *
 * Kirim ({@see WorkSessionManager::submit()}) sudah ter-commit sebelum kelas ini jalan; penyelesaian adalah transaksi KEDUA yang
 * terpisah, jadi kegagalan apa pun di sini (deadlock, batas tunggu kunci, `po_changed`, galat tak terduga) TIDAK BOLEH menjadikan
 * Kirim 500: dilaporkan (`report()`, konteks log hanya id) lalu ditelan; PO tetap Dalam Pengerjaan dan tombol cadangan petugas
 * ("Nyatakan Selesai") berlaku. Prapemeriksaan {@see VendorWorkCrosscheck::passes()} hanya PETUNJUK untuk menghindari transaksi
 * sia-sia; penentu tetap inti Lifecycle atas baris terkunci.
 */
final class PurchaseOrderCompletion
{
    public function __construct(private readonly PurchaseOrderLifecycle $lifecycle) {}

    /**
     * @param  WorkSessionSubmitResult  $result  hasil Kirim yang baru ter-commit
     * @return bool true bila PO menjadi Selesai oleh panggilan ini
     */
    public function afterSubmission(WorkSessionSubmitResult $result, PurchaseOrder $order): bool
    {
        if (! VendorWorkCrosscheck::passes($result->crosscheck)) {
            return false;
        }

        $sessionId = (string) $result->session->getKey();

        $context = ['purchase_order_id' => (string) $order->getKey(), 'work_session_id' => $sessionId];
        $completed = false;

        try {
            // Deadlock / batas tunggu kunci (1213, 1205): dicatat WARNING oleh ConcurrencyFailure, transaksi sudah digulung seluruhnya.
            ConcurrencyFailure::attempt('purchase_order.complete_after_submission', $context, function () use ($order, $sessionId, &$completed): void {
                $completed = $this->lifecycle->completeAfterSubmission($order, $sessionId);
            });
        } catch (Throwable $e) {
            report($e);
            Log::error('Selesai oleh sistem sesudah Kirim gagal; PO tetap Dalam Pengerjaan.', $context);

            return false;
        }

        return $completed;
    }
}
