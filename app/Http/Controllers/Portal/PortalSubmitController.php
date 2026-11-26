<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Support\Portal\PortalInertia;
use App\Support\Portal\PortalSubmitPayload;
use App\Support\Portal\PortalVisit;
use App\Support\Portal\PortalWriteResponder;
use App\Support\PurchaseOrders\PurchaseOrderCompletion;
use App\Support\WorkSessions\WorkSessionManager;
use App\Support\WorkSessions\WorkSessionSubmitResult;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SCR-H06 (checkpoint 6.8b, ADR-0013 butir 19): ringkasan sebelum Kirim (GET, tanpa penulis; petunjuk dari fungsi murni) dan Kirim
 * (POST). Kirim memanggil {@see WorkSessionManager::submit()} sebagai transaksi terluar lewat {@see PortalWriteResponder}: controller
 * tidak membuka transaksi dan tidak membaca apa pun sesudah middleware.
 *
 * Sejak 6.11a (Q-G1 = A) Kirim yang sukses dan lolos crosscheck memicu Selesai lewat {@see PurchaseOrderCompletion}: transaksi KEDUA,
 * SESUDAH Kirim ter-commit dan jawabannya sudah dibentuk; kegagalannya ditelan di sana (Kirim tidak pernah menjadi 500) dan badan
 * respons Kirim TIDAK berubah (daftar putih ADR-0013 butir 14: tanpa status PO).
 */
class PortalSubmitController extends Controller
{
    public function show(Request $request): Response
    {
        return PortalInertia::render($request, 'portal/submit', PortalSubmitPayload::for(PortalVisit::fromRequest($request)));
    }

    public function store(Request $request, PortalWriteResponder $responder, WorkSessionManager $sessions, PurchaseOrderCompletion $completion): JsonResponse
    {
        $visit = PortalVisit::fromRequest($request);
        $result = null;

        $response = $responder->run('portal.submit', $visit, function () use ($visit, $sessions, &$result): array {
            $result = $sessions->submit($visit->session, $visit->presentedHash, $visit->now);

            return [
                'result' => 'submitted',
                'crosscheck' => $result->crosscheck,
            ];
        });

        if ($response->getStatusCode() === 200 && $result instanceof WorkSessionSubmitResult) {
            $completion->afterSubmission($result, $visit->order);
        }

        return $response;
    }
}
