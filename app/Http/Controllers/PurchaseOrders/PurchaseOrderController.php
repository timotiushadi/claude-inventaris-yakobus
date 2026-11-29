<?php

namespace App\Http\Controllers\PurchaseOrders;

use App\Exceptions\PurchaseOrderException;
use App\Http\Controllers\Controller;
use App\Http\Requests\PurchaseOrders\CancelPurchaseOrderRequest;
use App\Http\Requests\PurchaseOrders\CloseWithConfirmationRequest;
use App\Http\Requests\PurchaseOrders\CompletePurchaseOrderRequest;
use App\Http\Requests\PurchaseOrders\IssueConfirmationRequest;
use App\Http\Requests\PurchaseOrders\IssuePurchaseOrderRequest;
use App\Http\Requests\PurchaseOrders\StorePurchaseOrderDraftRequest;
use App\Http\Requests\PurchaseOrders\UpdatePurchaseOrderDraftRequest;
use App\Models\PurchaseOrder;
use App\Policies\PurchaseOrderPolicy;
use App\Support\Concurrency\ConcurrencyFailure;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\PurchaseOrders\PurchaseOrderWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Buat dan Ubah Draft Purchase Order (checkpoint 6.5a, FR-13, BR-51). HANYA rute tulis: layar Daftar/Detail PO ada di
 * {@see PurchaseOrderScreenController} (6.5b); pintu Terbit dan Batal (6.6a) lewat {@see PurchaseOrderLifecycle}. Simpan berhasil lewat Inertia = 303 ke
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

    /**
     * Terbitkan Draft dengan scan ber-TTD (Draft -> Terbit, 6.6a). Penolakan bisnis merender dirinya sendiri; penolakan
     * bisnis Terbit (status aset, dipinjam, hibah, Mitra) dijawab pada kunci galat `issue`, berkas tidak sah pada
     * `signed_scan`. Berkas yang diunggah dibuang di dalam {@see PurchaseOrderLifecycle::issueWithUpload()} pada setiap
     * penolakan, termasuk korban konkurensi (sebelum `attempt()` menelan galatnya).
     */
    public function issue(IssuePurchaseOrderRequest $request, PurchaseOrder $purchaseOrder, PurchaseOrderLifecycle $lifecycle): RedirectResponse|JsonResponse
    {
        $order = null;

        $written = ConcurrencyFailure::attempt(
            'purchase_order.issue',
            ['purchase_order_id' => $purchaseOrder->id, 'user_id' => $request->user()->id],
            function () use ($request, $purchaseOrder, $lifecycle, &$order): void {
                $order = $lifecycle->issueWithUpload($purchaseOrder, $request->file('signed_scan'), $request->integer('expected_revision'), $request->user());
            },
        );

        return $this->finish($request, $written, $order, 'issued');
    }

    /**
     * Batalkan PO dengan alasan wajib (6.6a).
     */
    public function cancel(CancelPurchaseOrderRequest $request, PurchaseOrder $purchaseOrder, PurchaseOrderLifecycle $lifecycle): RedirectResponse|JsonResponse
    {
        $order = null;

        $written = ConcurrencyFailure::attempt(
            'purchase_order.cancel',
            ['purchase_order_id' => $purchaseOrder->id, 'user_id' => $request->user()->id],
            function () use ($request, $purchaseOrder, $lifecycle, &$order): void {
                $order = $lifecycle->cancel($purchaseOrder, $request->string('reason')->toString(), $request->integer('expected_revision'), $request->user());
            },
        );

        return $this->finish($request, $written, $order, 'cancelled');
    }

    /**
     * Nyatakan PO Selesai oleh petugas (tombol cadangan, 6.11a). Penolakan bisnis (sesi terbuka, crosscheck) dijawab pada kunci
     * galat `completion`; konflik (revisi basi, status berubah) merender dirinya sendiri (302 + toast info / JSON 409).
     */
    public function complete(CompletePurchaseOrderRequest $request, PurchaseOrder $purchaseOrder, PurchaseOrderLifecycle $lifecycle): RedirectResponse|JsonResponse
    {
        $order = null;

        $written = ConcurrencyFailure::attempt(
            'purchase_order.complete',
            ['purchase_order_id' => $purchaseOrder->id, 'user_id' => $request->user()->id],
            function () use ($request, $purchaseOrder, $lifecycle, &$order): void {
                $order = $lifecycle->complete($purchaseOrder, $request->integer('expected_revision'), $request->user());
            },
        );

        return $this->finishBack($request, $written, $order, 'completed');
    }

    /**
     * Terbitkan Draft Konfirmasi (nama petugas M&E diketik, 6.11a). Bukan transisi: revisi tetap.
     */
    public function issueConfirmation(IssueConfirmationRequest $request, PurchaseOrder $purchaseOrder, PurchaseOrderLifecycle $lifecycle): RedirectResponse|JsonResponse
    {
        $order = null;

        $written = ConcurrencyFailure::attempt(
            'purchase_order.confirmation',
            ['purchase_order_id' => $purchaseOrder->id, 'user_id' => $request->user()->id],
            function () use ($request, $purchaseOrder, $lifecycle, &$order): void {
                $order = $lifecycle->issueConfirmation($purchaseOrder, $request->integer('expected_revision'), $request->user(), $request->string('me_name')->toString());
            },
        );

        return $this->finishBack($request, $written, $order, 'confirmation_issued');
    }

    /**
     * Tutup PO dengan scan Draft Konfirmasi ber-TTD (6.11a, Q-G3 = A). Berkas yang diunggah dibuang di dalam
     * {@see PurchaseOrderLifecycle::closeWithUpload()} pada setiap penolakan, termasuk korban konkurensi. Draft Konfirmasi
     * yang belum terbit dijawab pada kunci galat `closing`, berkas tidak sah pada `confirmation_scan`. Peta jadwal (6.11e) hanya
     * diteruskan bila `update_schedules` benar; tanpa centang `expected_schedules` diabaikan. Semua galat bentuk peta (juga bukan
     * larik) ada di SATU kunci `schedules`, jadi peta tidak divalidasi di FormRequest.
     */
    public function closeWithConfirmation(CloseWithConfirmationRequest $request, PurchaseOrder $purchaseOrder, PurchaseOrderLifecycle $lifecycle): RedirectResponse|JsonResponse
    {
        $order = null;
        $expectedSchedules = null;

        if ($request->boolean('update_schedules')) {
            $expectedSchedules = $request->input('expected_schedules', []);

            if (! is_array($expectedSchedules)) {
                throw PurchaseOrderException::schedulesInvalid();
            }
        }

        $written = ConcurrencyFailure::attempt(
            'purchase_order.close',
            ['purchase_order_id' => $purchaseOrder->id, 'user_id' => $request->user()->id],
            function () use ($request, $purchaseOrder, $lifecycle, $expectedSchedules, &$order): void {
                $order = $lifecycle->closeWithUpload($purchaseOrder, $request->file('confirmation_scan'), $request->integer('expected_revision'), $request->user(), $expectedSchedules);
            },
        );

        return $this->finishBack($request, $written, $order, $expectedSchedules === null || $expectedSchedules === [] ? 'closed' : 'closed_with_schedules');
    }

    /**
     * Jawaban sukses pintu Selesai/Konfirmasi/Tutup: 303 `back()` + toast (cadangan Detail PO, 6.11a C6), atau JSON 200.
     */
    protected function finishBack(Request $request, bool $written, ?PurchaseOrder $order, string $flashKey): RedirectResponse|JsonResponse
    {
        if (! $written || $order === null) {
            return $this->concurrencyRetry($request);
        }

        if ($this->wantsJson($request)) {
            return response()->json($this->summary($order), 200);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.purchase_order.flash.'.$flashKey)]);

        return back(303, fallback: route('purchase-orders.show', $order));
    }

    protected function finish(Request $request, bool $written, ?PurchaseOrder $order, string $flashKey): RedirectResponse|JsonResponse
    {
        if (! $written || $order === null) {
            return $this->concurrencyRetry($request);
        }

        if ($this->wantsJson($request)) {
            return response()->json($this->summary($order), 200);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.purchase_order.flash.'.$flashKey)]);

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
