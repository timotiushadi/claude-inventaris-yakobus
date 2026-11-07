<?php

namespace App\Http\Controllers\PurchaseOrders;

use App\Http\Controllers\Controller;
use App\Http\Requests\PurchaseOrders\OpenWorkSessionRequest;
use App\Models\PurchaseOrder;
use App\Models\WorkSession;
use App\Policies\PurchaseOrderPolicy;
use App\Support\Concurrency\ConcurrencyFailure;
use App\Support\WorkSessions\IssuedWorkSessionLink;
use App\Support\WorkSessions\WorkSessionManager;
use App\Support\WorkSessions\WorkSessionPayload;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Rute tulis Sesi Kerja Vendor untuk petugas (checkpoint 6.7a, ADR-0013): Buka, Tutup, Terbitkan Ulang Tautan. Jawaban
 * JSON untuk permintaan `Accept: application/json` (klien 6.7c WAJIB mengirimnya); jawaban sukses selalu JSON (layar SCR-G09 baru lahir di 6.7c). Wewenang lewat `can:openWorkSession|closeWorkSession|reissueWorkSessionLink`
 * ({@see PurchaseOrderPolicy}); seluruh penulisan lewat {@see WorkSessionManager}, yang penolakannya merender dirinya sendiri
 * (409 `{message, reason}` untuk konflik, 422 untuk larangan). Hanya kegagalan proses basis data (deadlock, batas tunggu kunci)
 * ditangkap {@see ConcurrencyFailure}: JSON 409 "coba lagi", satu WARNING.
 *
 * TOKEN (ADR-0013 butir 4, DA-13-12): hanya ada di badan JSON Buka dan Terbitkan Ulang, dengan `Cache-Control: no-store, private`.
 * TIDAK PERNAH lewat `Inertia::flash()`, session, prop halaman, log, atau konteks `ConcurrencyFailure::attempt()` (konteksnya
 * hanya id). `$now` dibekukan SEKALI per permintaan dan diteruskan ke penulis dan payload.
 */
class WorkSessionController extends Controller
{
    public function store(OpenWorkSessionRequest $request, PurchaseOrder $purchaseOrder, WorkSessionManager $manager): JsonResponse
    {
        $now = CarbonImmutable::now('UTC');
        $link = null;
        $data = $request->validated();

        $written = ConcurrencyFailure::attempt(
            'work_session.open',
            ['purchase_order_id' => $purchaseOrder->id, 'user_id' => $request->user()->id],
            function () use ($manager, $purchaseOrder, $data, $request, $now, &$link): void {
                $link = $manager->open($purchaseOrder, (string) $data['spk_number'], $data['session_date'] ?? null, $request->user(), $now);
            },
        );

        return $this->tokenResponse($written, $link, $now, 201);
    }

    public function close(Request $request, PurchaseOrder $purchaseOrder, WorkSession $workSession, WorkSessionManager $manager): JsonResponse
    {
        $now = CarbonImmutable::now('UTC');
        $closed = null;

        $written = ConcurrencyFailure::attempt(
            'work_session.close',
            ['purchase_order_id' => $purchaseOrder->id, 'work_session_id' => $workSession->id, 'user_id' => $request->user()->id],
            function () use ($manager, $workSession, $request, $now, &$closed): void {
                $closed = $manager->close($workSession, $request->user(), $now);
            },
        );

        if (! $written || $closed === null) {
            return $this->retry();
        }

        return response()->json(['work_session' => WorkSessionPayload::for($closed, $now)]);
    }

    public function reissue(Request $request, PurchaseOrder $purchaseOrder, WorkSession $workSession, WorkSessionManager $manager): JsonResponse
    {
        $now = CarbonImmutable::now('UTC');
        $link = null;

        $written = ConcurrencyFailure::attempt(
            'work_session.reissue',
            ['purchase_order_id' => $purchaseOrder->id, 'work_session_id' => $workSession->id, 'user_id' => $request->user()->id],
            function () use ($manager, $workSession, $request, $now, &$link): void {
                $link = $manager->reissueLink($workSession, $request->user(), $now);
            },
        );

        return $this->tokenResponse($written, $link, $now, 200);
    }

    /**
     * Jawaban ber-token: `{work_session, token, link}`, tidak boleh disimpan perantara.
     */
    protected function tokenResponse(bool $written, ?IssuedWorkSessionLink $link, CarbonImmutable $now, int $status): JsonResponse
    {
        if (! $written || $link === null) {
            return $this->retry();
        }

        $token = $link->reveal();

        return response()->json([
            'work_session' => WorkSessionPayload::for($link->session, $now),
            'token' => $token,
            'link' => url('portal/masuk').'#'.$token,
        ], $status, ['Cache-Control' => 'no-store, private', 'Pragma' => 'no-cache']);
    }

    /**
     * Korban deadlock / batas tunggu kunci: InnoDB sudah membatalkan seluruh transaksi.
     */
    protected function retry(): JsonResponse
    {
        return response()->json(['message' => __('ui.work_session.retry'), 'reason' => 'concurrency_retry'], 409);
    }
}
