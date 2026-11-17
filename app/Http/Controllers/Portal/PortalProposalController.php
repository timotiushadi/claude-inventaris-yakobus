<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Support\Portal\PortalAssetLookup;
use App\Support\Portal\PortalErrorRenderer;
use App\Support\Portal\PortalInertia;
use App\Support\Portal\PortalJsonError;
use App\Support\Portal\PortalProposalPayload;
use App\Support\Portal\PortalRequest;
use App\Support\Portal\PortalVisit;
use App\Support\Portal\PortalWriteResponder;
use App\Support\VendorWork\VendorWorkRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SCR-H05 (checkpoint 6.9b-2, ADR-0013 butir 14-19, BR-43): usulan perubahan status satu aset. GET merender payload (tanpa penulis,
 * tanpa transaksi, tanpa kunci); POST hanya memanggil {@see VendorWorkRecorder::propose()} lewat {@see PortalWriteResponder}:
 * controller TIDAK membuka transaksi, TIDAK membaca apa pun sesudah middleware, dan TIDAK memvalidasi isian (satu sumber:
 * `VendorWorkRecorder`; badan non-objek menjadi `[]` dan penulis menjawab `status_id: [required]`). Nomor aset adalah string rute
 * (tanpa binding model implisit): bukan nomor aset = 404 `not_in_po` tanpa kueri.
 */
class PortalProposalController extends Controller
{
    /** Isian usul yang diteruskan ke penulis; kunci lain dibuang. */
    private const PROPOSE_KEYS = ['status_id', 'note'];

    public function show(Request $request, string $assetNumber): Response
    {
        $payload = PortalProposalPayload::for(PortalVisit::fromRequest($request), $assetNumber);

        // Nomor fiktif, aset PO lain, aset tenant lain, dan kode yang bukan nomor aset: SATU halaman 404 yang sama (seperti H04).
        if ($payload === null) {
            return PortalInertia::render($request, PortalErrorRenderer::COMPONENT, ['status' => 404], 404);
        }

        return PortalInertia::render($request, 'portal/proposal', $payload);
    }

    public function store(Request $request, PortalWriteResponder $responder, VendorWorkRecorder $recorder, string $assetNumber): JsonResponse
    {
        $visit = PortalVisit::fromRequest($request);
        $number = PortalAssetLookup::assetNumber($assetNumber);

        if ($number === null) {
            return PortalJsonError::response('not_in_po');
        }

        $data = array_intersect_key(PortalRequest::jsonObject($request) ?? [], array_flip(self::PROPOSE_KEYS));

        return $responder->run('portal.proposal.store', $visit, function () use ($recorder, $visit, $number, $data): array {
            $recorder->propose($visit->session->id, $visit->presentedHash, $number, $data, $visit->now);

            return ['result' => 'proposed'];
        }, 201);
    }
}
