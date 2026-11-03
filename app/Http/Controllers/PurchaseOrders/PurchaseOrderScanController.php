<?php

namespace App\Http\Controllers\PurchaseOrders;

use App\Enums\ScanCodeKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\PurchaseOrders\ResolvePurchaseOrderScanRequest;
use App\Support\PurchaseOrders\PurchaseOrderCandidatePayload;
use App\Support\Scan\ScanCodeResolver;
use Illuminate\Http\JsonResponse;

/**
 * Tambah aset ke Draft PO lewat scan QR (checkpoint 6.5b, S1 sampai S4). Endpoint JSON BACA-SAJA: tanpa transaksi,
 * tanpa kunci, tanpa menulis apa pun. Pembeda kode memakai {@see ScanCodeResolver} apa adanya (satu-satunya pembeda
 * kode scan, G-52); klien tidak mengurai kode. Hasil Aset = 200 dengan bentuk kandidat
 * {@see PurchaseOrderCandidatePayload} (SATU bentuk dengan `?ids[]=` dan kotak cari); selain itu 422 dengan `reason`:
 *  - `not_found`: nomor aset tidak ada ATAU milik tenant lain (jawaban identik, ADR-0001);
 *  - `room_code`: QR Ruangan, baik ruangan ada maupun tidak (S4; keduanya tidak dibedakan);
 *  - `unrecognized`: bukan nomor aset maupun URL QR Ruangan.
 * Pesan TIDAK memantulkan kode, id, atau nomor. Tanpa batas laju (default arsitek S5, sepola `/scan`). Wewenang di
 * rute (`po.create` + `maintenance.view`, `asset.scan-qr`, `asset.view`) dan {@see ResolvePurchaseOrderScanRequest}.
 */
class PurchaseOrderScanController extends Controller
{
    public function __construct(
        protected ScanCodeResolver $resolver,
        protected PurchaseOrderCandidatePayload $candidates,
    ) {}

    public function candidate(ResolvePurchaseOrderScanRequest $request): JsonResponse
    {
        $result = $this->resolver->resolve($request->validated('code'));

        if ($result->kind === ScanCodeKind::Asset && $result->asset !== null) {
            $result->asset->loadMissing(PurchaseOrderCandidatePayload::RELATIONS);

            return response()->json($this->candidates->row($result->asset));
        }

        $reason = match ($result->kind) {
            ScanCodeKind::Room, ScanCodeKind::RoomNotFound => 'room_code',
            ScanCodeKind::Unrecognized => 'unrecognized',
            default => 'not_found',
        };

        return response()->json(['message' => __("ui.purchase_order.scan.errors.{$reason}"), 'reason' => $reason], 422);
    }
}
