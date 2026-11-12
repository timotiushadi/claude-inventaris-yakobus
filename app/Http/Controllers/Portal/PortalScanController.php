<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Support\Portal\PortalInertia;
use App\Support\Portal\PortalJsonError;
use App\Support\Portal\PortalRequest;
use App\Support\Portal\PortalScanPayload;
use App\Support\Portal\PortalVisit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SCR-H03 (checkpoint 6.8b, ADR-0013 butir 3): halaman pindai dan pencarian kode. Pindai = PENCARIAN (200 dengan `result`);
 * pembacaan kamera dan penggolongan kode di server saja (klien tidak mengurai nomor aset). Tidak ada penulisan.
 */
class PortalScanController extends Controller
{
    public function show(Request $request): Response
    {
        $visit = PortalVisit::fromRequest($request);

        return PortalInertia::render($request, 'portal/scan', ['po_number' => $visit->order->po_number]);
    }

    public function resolve(Request $request): JsonResponse
    {
        $visit = PortalVisit::fromRequest($request);
        $code = (PortalRequest::jsonObject($request) ?? [])['code'] ?? null;

        if (! is_string($code)) {
            return PortalJsonError::invalid(['code' => ['required']]);
        }

        return new JsonResponse(PortalScanPayload::resolve($visit, $code));
    }
}
