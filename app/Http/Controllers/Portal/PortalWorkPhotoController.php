<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\VendorWorkItem;
use App\Models\VendorWorkPhoto;
use App\Support\Portal\PortalAssetLookup;
use App\Support\Portal\PortalVisit;
use App\Support\VendorWork\VendorPhotoFiles;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Penyaji foto pekerjaan vendor (checkpoint 6.8b, ADR-0013 butir 14, DA-8, rencana §4.5). Pencarian berlapis di dalam kunjungan
 * ini: aset di antara baris PO sesi -> baris kerja baris PO itu -> foto milik baris kerja itu (tenant scope) -> jalur berkas
 * berbentuk jalur baris kerja itu -> berkas ada. SEMUA kegagalan = 404 yang sama. Tanpa binding model implisit, tanpa
 * `temporaryUrl`/`Storage::url`; berkas hanya lewat {@see VendorPhotoFiles::response()}.
 */
class PortalWorkPhotoController extends Controller
{
    public function show(Request $request, VendorPhotoFiles $files, string $assetNumber, string $photo): StreamedResponse
    {
        $visit = PortalVisit::fromRequest($request);
        $row = PortalAssetLookup::row($visit, $assetNumber);
        $item = $row === null ? null : VendorWorkItem::query()->where('purchase_order_item_id', $row->id)->first(['id', 'tenant_id', 'purchase_order_id']);
        $record = $item === null ? null : VendorWorkPhoto::query()->whereKey($photo)->where('vendor_work_item_id', $item->id)->first(['id', 'path']);

        abort_unless(
            $item !== null
            && $record !== null
            && VendorPhotoFiles::belongsToItem($record->path, $item->tenant_id, $item->purchase_order_id, $item->id)
            && $files->exists($record->path),
            404,
        );

        return $files->response($record->path);
    }
}
