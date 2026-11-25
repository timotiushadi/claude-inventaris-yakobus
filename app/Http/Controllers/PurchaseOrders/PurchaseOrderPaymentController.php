<?php

namespace App\Http\Controllers\PurchaseOrders;

use App\Http\Controllers\Controller;
use App\Http\Requests\PurchaseOrders\RecordPurchaseOrderPaymentRequest;
use App\Http\Requests\PurchaseOrders\VoidPurchaseOrderPaymentRequest;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderPayment;
use App\Policies\PurchaseOrderPolicy;
use App\Support\Concurrency\ConcurrencyFailure;
use App\Support\PurchaseOrders\Payments\PurchaseOrderPaymentRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Catat dan Batalkan Pembayaran PO (checkpoint 6.11c, FR-13, Q-G6, Q-G7). Wewenang lewat `can:recordPayment`
 * ({@see PurchaseOrderPolicy}); seluruh penulisan lewat {@see PurchaseOrderPaymentRecorder}, yang penolakannya merender dirinya sendiri
 * (`PurchaseOrderPaymentException::render()`: konflik toast info / JSON 409, isian tidak sah `errors.*` / JSON 422). Controller TIDAK
 * membuka transaksi dan TIDAK mengunci apa pun; FormRequest hanya memeriksa bentuk berkas dan `expected_entry_count` (aturan nominal,
 * tanggal, catatan, dan alasan satu sumber di penulis; nilai non-string menjadi kosong atau ditolak penulis). Hanya kegagalan proses basis
 * data (deadlock, batas tunggu kunci) ditangkap {@see ConcurrencyFailure}: konteks log HANYA id; pesan galat yang ikut tercatat memuat SQL
 * beserta binding (lihat utang ROADMAP 6.9b-2 (d): catatan pembayaran dapat ikut tercatat di WARNING).
 */
class PurchaseOrderPaymentController extends Controller
{
    public function store(RecordPurchaseOrderPaymentRequest $request, PurchaseOrder $purchaseOrder, PurchaseOrderPaymentRecorder $recorder): RedirectResponse|JsonResponse
    {
        $input = ['amount' => $request->input('amount'), 'paid_on' => $request->input('paid_on'), 'note' => $request->input('note')];

        $written = ConcurrencyFailure::attempt(
            'purchase_order_payment.record',
            ['purchase_order_id' => (string) $purchaseOrder->getKey(), 'user_id' => (string) $request->user()->getKey()],
            function () use ($recorder, $purchaseOrder, $input, $request): void {
                $recorder->record($purchaseOrder, $input, $request->file('invoice'), $request->integer('expected_entry_count'), $request->user());
            },
        );

        return $this->finish($request, $purchaseOrder, $written, 'recorded', 201);
    }

    public function void(VoidPurchaseOrderPaymentRequest $request, PurchaseOrder $purchaseOrder, PurchaseOrderPayment $payment, PurchaseOrderPaymentRecorder $recorder): RedirectResponse|JsonResponse
    {
        $reason = $request->input('reason');
        $reason = is_string($reason) ? $reason : '';

        $written = ConcurrencyFailure::attempt(
            'purchase_order_payment.void',
            [
                'purchase_order_id' => (string) $purchaseOrder->getKey(),
                'payment_id' => (string) $payment->getKey(),
                'user_id' => (string) $request->user()->getKey(),
            ],
            function () use ($recorder, $purchaseOrder, $payment, $reason, $request): void {
                $recorder->void($purchaseOrder, (string) $payment->getKey(), $reason, $request->integer('expected_entry_count'), $request->user());
            },
        );

        return $this->finish($request, $purchaseOrder, $written, 'voided', 200);
    }

    /**
     * Jawaban: korban deadlock / batas tunggu = toast error 303 atau JSON 409 `concurrency_retry`; sukses = toast 303 kembali (cadangan
     * Detail PO) atau JSON `{message, result}`.
     */
    protected function finish(Request $request, PurchaseOrder $purchaseOrder, bool $written, string $flashKey, int $jsonStatus): RedirectResponse|JsonResponse
    {
        $json = $request->expectsJson() && ! $request->header('X-Inertia');

        if (! $written) {
            $message = __('ui.purchase_order_payment.flash.concurrency_retry');

            if ($json) {
                return response()->json(['message' => $message, 'reason' => 'concurrency_retry'], 409);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

            return back(303, fallback: route('purchase-orders.show', $purchaseOrder));
        }

        $message = __('ui.purchase_order_payment.flash.'.$flashKey);

        if ($json) {
            return response()->json(['message' => $message, 'result' => $flashKey], $jsonStatus);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back(303, fallback: route('purchase-orders.show', $purchaseOrder));
    }
}
