<?php

namespace App\Http\Controllers\PurchaseOrders;

use App\Http\Controllers\Controller;
use App\Http\Requests\PurchaseOrders\StorePurchaseOrderDraftRequest;
use App\Http\Requests\PurchaseOrders\UpdatePurchaseOrderDraftRequest;
use App\Models\PurchaseOrder;
use App\Policies\PurchaseOrderPolicy;
use App\Support\Concurrency\ConcurrencyFailure;
use App\Support\PurchaseOrders\PurchaseOrderWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Buat dan Ubah Draft Purchase Order (checkpoint 6.5a, FR-13, BR-51). HANYA rute tulis: layar Daftar/Detail PO ada di
 * {@see PurchaseOrderScreenController} (6.5b); pintu Terbit dan Batal di 6.6. Simpan berhasil lewat Inertia = 303 ke
 * Detail PO (DA-1); cadangan `back()` dan "coba lagi" = Daftar PO. Wewenang lewat
 * `can:create` / `can:updateDraft,purchaseOrder` ({@see PurchaseOrderPolicy}); seluruh penulisan lewat
 * {@see PurchaseOrderWriter}, yang penolakannya merender dirinya sendiri (`PurchaseOrderException`: 409/toast untuk
 * konflik, 422 untuk larangan dan isian salah) dan dicatat satu baris INFO. Hanya kegagalan proses basis data
 * (deadlock, batas tunggu kunci; urutan kunci aset -> Mitra -> penghitung/PO) ditangkap {@see ConcurrencyFailure}:
 * toast "coba lagi" (303) atau JSON 409, satu WARNING. PO tenant lain 404 (binding rute dengan TenantScope).
 * Jawaban: 303 + toast untuk Inertia; JSON 201 (buat) / 200 (ubah) untuk klien JSON.
 */
class PurchaseOrderController extends Controller
{
    public function store(StorePurchaseOrderDraftRequest $request, PurchaseOrderWriter $writer): RedirectResponse|JsonResponse
    {
        $order = null;

        $written = ConcurrencyFailure::attempt(
            'purchase_order.create',
            ['user_id' => $request->user()->id],
            function () use ($request, $writer, &$order): void {
                $order = $writer->create($request->safe()->except(['offer']), $request->file('offer'), $request->user());
            },
        );

        if (! $written || $order === null) {
            return $this->concurrencyRetry($request);
        }

        if ($this->wantsJson($request)) {
            return response()->json($this->summary($order), 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.purchase_order.flash.created')]);

        return redirect()->route('purchase-orders.show', $order, 303);
    }

    public function update(UpdatePurchaseOrderDraftRequest $request, PurchaseOrder $purchaseOrder, PurchaseOrderWriter $writer): RedirectResponse|JsonResponse
    {
        $order = null;

        $written = ConcurrencyFailure::attempt(
            'purchase_order.update',
            ['purchase_order_id' => $purchaseOrder->id, 'user_id' => $request->user()->id],
            function () use ($request, $purchaseOrder, $writer, &$order): void {
                $order = $writer->updateDraft(
                    $purchaseOrder,
                    $request->safe()->except(['offer', 'expected_revision']),
                    $request->file('offer'),
                    $request->integer('expected_revision'),
                    $request->user(),
                );
            },
        );

        if (! $written || $order === null) {
            return $this->concurrencyRetry($request);
        }

        if ($this->wantsJson($request)) {
            return response()->json($this->summary($order), 200);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.purchase_order.flash.updated')]);

        return redirect()->route('purchase-orders.show', $order, 303);
    }

    protected function wantsJson(Request $request): bool
    {
        return $request->expectsJson() && ! $request->header('X-Inertia');
    }

    /**
     * Korban deadlock / batas tunggu kunci: InnoDB sudah membatalkan seluruh transaksi.
     */
    protected function concurrencyRetry(Request $request): RedirectResponse|JsonResponse
    {
        $message = __('ui.purchase_order.flash.concurrency_retry');

        if ($this->wantsJson($request)) {
            return response()->json(['message' => $message, 'reason' => 'concurrency_retry'], 409);
        }

        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return back(303, fallback: route('purchase-orders.index'));
    }

    /**
     * Ringkasan jawaban JSON: daftar putih kecil (tanpa tenant, jalur berkas, atau pelaku).
     *
     * @return array{id: string, po_number: string, po_type: string, status: string, revision: int}
     */
    protected function summary(PurchaseOrder $order): array
    {
        return [
            'id' => $order->id,
            'po_number' => $order->po_number,
            'po_type' => $order->po_type->value,
            'status' => $order->status->value,
            'revision' => $order->revision,
        ];
    }
}
