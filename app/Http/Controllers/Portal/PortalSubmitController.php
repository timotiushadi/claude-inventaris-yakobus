<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Support\Portal\PortalInertia;
use App\Support\Portal\PortalSubmitPayload;
use App\Support\Portal\PortalVisit;
use App\Support\Portal\PortalWriteResponder;
use App\Support\WorkSessions\WorkSessionManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SCR-H06 (checkpoint 6.8b, ADR-0013 butir 19): ringkasan sebelum Kirim (GET, tanpa penulis; petunjuk dari fungsi murni) dan Kirim
 * (POST). Kirim memanggil {@see WorkSessionManager::submit()} sebagai transaksi terluar lewat {@see PortalWriteResponder}: controller
 * tidak membuka transaksi dan tidak membaca apa pun sesudah middleware.
 */
class PortalSubmitController extends Controller
{
    public function show(Request $request): Response
    {
        return PortalInertia::render($request, 'portal/submit', PortalSubmitPayload::for(PortalVisit::fromRequest($request)));
    }

    public function store(Request $request, PortalWriteResponder $responder, WorkSessionManager $sessions): JsonResponse
    {
        $visit = PortalVisit::fromRequest($request);

        return $responder->run('portal.submit', $visit, fn (): array => [
            'result' => 'submitted',
            'crosscheck' => $sessions->submit($visit->session, $visit->presentedHash, $visit->now)->crosscheck,
        ]);
    }
}
