<?php

namespace App\Http\Controllers\PurchaseOrders;

use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
use App\Models\VendorStatusProposal;
use App\Policies\PurchaseOrderPolicy;
use App\Support\Concurrency\ConcurrencyFailure;
use App\Support\VendorProposals\VendorProposalDecider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Setujui dan Tolak usulan status vendor untuk petugas (checkpoint 6.9b-2, ADR-0013 butir 14-19, BR-43, FR-15). Wewenang lewat
 * `can:decideStatusProposal` ({@see PurchaseOrderPolicy}); seluruh penulisan lewat {@see VendorProposalDecider}, yang
 * penolakannya merender dirinya sendiri (`VendorProposalException::render()`: konflik toast info / JSON 409, catatan tidak sah 422).
 * Controller TIDAK membuka transaksi, TIDAK memakai FormRequest (aturan catatan SATU sumber di `VendorProposalDecider::normalizeNote()`;
 * nilai non-string menjadi `''` dan ditolak `note_required`), dan TIDAK mengunci apa pun. Hanya kegagalan proses basis data (deadlock,
 * batas tunggu kunci) ditangkap {@see ConcurrencyFailure}: larik konteks yang diteruskan HANYA id; pesan galat yang ikut tercatat oleh `ConcurrencyFailure` memuat SQL beserta binding (termasuk catatan petugas pada galat di INSERT riwayat; lihat M148, ROADMAP G-337 butir 5).
 */
class StatusProposalController extends Controller
{
    public function approve(Request $request, PurchaseOrder $purchaseOrder, VendorStatusProposal $statusProposal, VendorProposalDecider $decider): RedirectResponse|JsonResponse
    {
        $note = $this->note($request);

        $written = ConcurrencyFailure::attempt(
            'status_proposal.approve',
            $this->context($request, $purchaseOrder, $statusProposal),
            function () use ($decider, $statusProposal, $request, $note): void {
                $decider->approve($statusProposal, $request->user(), $note);
            },
        );

        return $this->finish($request, $purchaseOrder, $written, 'approved');
    }

    public function reject(Request $request, PurchaseOrder $purchaseOrder, VendorStatusProposal $statusProposal, VendorProposalDecider $decider): RedirectResponse|JsonResponse
    {
        $note = $this->note($request);

        $written = ConcurrencyFailure::attempt(
            'status_proposal.reject',
            $this->context($request, $purchaseOrder, $statusProposal),
            function () use ($decider, $statusProposal, $request, $note): void {
                $decider->reject($statusProposal, $request->user(), $note);
            },
        );

        return $this->finish($request, $purchaseOrder, $written, 'rejected');
    }

    /**
     * Catatan keputusan mentah; non-string = '' (pemutus menjawab `note_required`).
     */
    protected function note(Request $request): string
    {
        $value = $request->input('note');

        return is_string($value) ? $value : '';
    }

    /**
     * Konteks log kegagalan konkurensi: HANYA id.
     *
     * @return array{purchase_order_id: string, status_proposal_id: string, user_id: string}
     */
    protected function context(Request $request, PurchaseOrder $purchaseOrder, VendorStatusProposal $statusProposal): array
    {
        return [
            'purchase_order_id' => (string) $purchaseOrder->getKey(),
            'status_proposal_id' => (string) $statusProposal->getKey(),
            'user_id' => (string) $request->user()->getKey(),
        ];
    }

    protected function finish(Request $request, PurchaseOrder $purchaseOrder, bool $written, string $flashKey): RedirectResponse|JsonResponse
    {
        $json = $request->expectsJson() && ! $request->header('X-Inertia');

        if (! $written) {
            $message = __('ui.status_proposal.flash.concurrency_retry');

            if ($json) {
                return response()->json(['message' => $message, 'reason' => 'concurrency_retry'], 409);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

            return back(303, fallback: route('purchase-orders.show', $purchaseOrder));
        }

        $message = __('ui.status_proposal.flash.'.$flashKey);

        if ($json) {
            return response()->json(['message' => $message, 'result' => $flashKey]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return redirect()->route('purchase-orders.show', $purchaseOrder, 303);
    }
}
