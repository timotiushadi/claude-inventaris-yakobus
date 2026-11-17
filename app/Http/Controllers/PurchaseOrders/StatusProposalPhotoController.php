<?php

namespace App\Http\Controllers\PurchaseOrders;

use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
use App\Models\VendorWorkItem;
use App\Models\VendorWorkPhoto;
use App\Support\VendorWork\VendorPhotoFiles;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Penyaji foto vendor untuk petugas (checkpoint 6.9b-2, C6, keputusan Q8 = A): foto pekerjaan vendor ditampilkan di tab Usulan
 * Status. Wewenang `can:viewStatusProposals`. Pencarian berlapis dan SEMUA kegagalan satu jawaban 404 yang sama: foto (dalam
 * `TenantScope`) -> baris kerja dengan `purchase_order_id` = PO ini -> jalur milik baris kerja itu -> berkas ada. Header lewat
 * {@see VendorPhotoFiles::response()} (satu-satunya penyaji; `image/jpeg` inline, `nosniff`, `no-store`, CSP sandbox); tanpa
 * `temporaryUrl`, tanpa URL publik, tanpa batas laju (pola dokumen PO).
 */
class StatusProposalPhotoController extends Controller
{
    public function show(PurchaseOrder $purchaseOrder, VendorPhotoFiles $files, string $photo): StreamedResponse
    {
        $record = VendorWorkPhoto::query()->whereKey($photo)->first(['id', 'vendor_work_item_id', 'path']);
        $item = $record === null
            ? null
            : VendorWorkItem::query()->whereKey($record->vendor_work_item_id)->where('purchase_order_id', $purchaseOrder->getKey())->first(['id', 'tenant_id', 'purchase_order_id']);

        abort_unless(
            $record !== null
            && $item !== null
            && VendorPhotoFiles::belongsToItem($record->path, $item->tenant_id, $item->purchase_order_id, $item->id)
            && $files->exists($record->path),
            404,
        );

        return $files->response($record->path);
    }
}
