<?php

namespace App\Http\Controllers\PurchaseOrders;

use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderPayment;
use App\Policies\PurchaseOrderPolicy;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Unduh berkas Purchase Order (checkpoint 6.6a): penawaran final (Insidental, melunasi G-282 a/g) dan scan bertanda
 * tangan. Wewenang `can:viewDocuments` ({@see PurchaseOrderPolicy}: `maintenance.view`). Berkas disajikan HANYA dari
 * disk privat lewat controller ini; TIDAK PERNAH `temporaryUrl` atau URL publik. Jawaban 404 (bukan 403) bila jalur
 * kosong, bukan jalur milik tenant atau PO ini (kepemilikan dibaca dari bentuk jalur), atau berkasnya tidak ada; PO
 * tenant lain sudah 404 oleh binding rute (TenantScope). Pola `GrantController::file()`: selalu attachment, `nosniff`,
 * tanpa cache, dan CSP `sandbox` supaya peramban tidak menampilkan isinya sebagai halaman.
 */
class PurchaseOrderDocumentController extends Controller
{
    public function offer(PurchaseOrder $purchaseOrder): StreamedResponse
    {
        $path = $purchaseOrder->offer_path;

        abort_unless($path !== null && PurchaseOrderFiles::belongsToTenant($path, $purchaseOrder->tenant_id), 404);

        return $this->download($purchaseOrder, $path, 'penawaran');
    }

    public function signed(PurchaseOrder $purchaseOrder): StreamedResponse
    {
        $path = $purchaseOrder->signed_scan_path;

        abort_unless($path !== null && PurchaseOrderFiles::belongsToOrder($path, $purchaseOrder->tenant_id, $purchaseOrder->id), 404);

        return $this->download($purchaseOrder, $path, 'ttd');
    }

    /**
     * Scan Draft Konfirmasi bertanda tangan (6.11a): 404 bila belum ada (PO belum Ditutup), jalurnya bukan jalur Konfirmasi
     * milik PO ini, atau berkasnya hilang. Wewenang yang sama dengan unduh berkas PO lain (`viewDocuments`).
     */
    public function confirmation(PurchaseOrder $purchaseOrder): StreamedResponse
    {
        $path = $purchaseOrder->confirmation_scan_path;

        abort_unless($path !== null && PurchaseOrderFiles::belongsToOrderKind($path, $purchaseOrder->tenant_id, $purchaseOrder->id, 'confirmation'), 404);

        return $this->download($purchaseOrder, $path, 'konfirmasi');
    }

    /**
     * Invoice sebuah pembayaran (6.11c, wewenang `viewPayments`): 404 bila baris bukan baris pembayaran ber-invoice, jalurnya bukan
     * jalur invoice milik PO ini, atau berkasnya hilang. Pembayaran milik PO lain sudah 404 oleh `scopeBindings()`.
     */
    public function paymentInvoice(PurchaseOrder $purchaseOrder, PurchaseOrderPayment $payment): StreamedResponse
    {
        $path = $payment->invoice_path;

        abort_unless($path !== null && PurchaseOrderFiles::belongsToOrderKind($path, $purchaseOrder->tenant_id, $purchaseOrder->id, 'payment'), 404);

        return $this->download($purchaseOrder, $path, 'invoice-'.$payment->paid_on?->toDateString());
    }

    protected function download(PurchaseOrder $order, string $path, string $suffix): StreamedResponse
    {
        abort_unless(Storage::disk(PurchaseOrderFiles::disk())->exists($path), 404);

        $name = str_replace(['/', '\\'], '-', 'PO-'.$order->po_number).'-'.$suffix.'.'.pathinfo($path, PATHINFO_EXTENSION);

        return Storage::disk(PurchaseOrderFiles::disk())->response($path, $name, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ], 'attachment');
    }
}
