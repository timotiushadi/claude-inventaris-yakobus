<?php

namespace App\Http\Controllers\Maintenance;

use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
use App\Models\VendorStatusProposal;
use App\Policies\VendorStatusProposalPolicy;
use App\Support\Authorization\AbilityResolver;
use App\Support\VendorProposals\PendingProposalListQuery;
use App\Support\VendorProposals\PendingProposalRowPayload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Daftar BACA-SAJA usulan status vendor yang menunggu, lintas PO di tenant aktif (IA 7.5, Q-E1 = B, checkpoint 6.10b). Wewenang di rute
 * lewat {@see VendorStatusProposalPolicy::viewAny()}. Hanya MEMBACA lewat {@see PendingProposalListQuery} dan
 * {@see PendingProposalRowPayload} (tanpa catatan vendor/keputusan dan tanpa tombol keputusan: Setujui/Tolak tetap di tab Usulan Status
 * Detail PO). Tanpa rute tulis, tanpa transaksi, tanpa kunci. Baris dimuat tertunda; pengalihan "halaman di luar jangkauan" memakai
 * `total()` hanya bila `page > 1`.
 */
class StatusProposalListController extends Controller
{
    public function index(Request $request, PendingProposalListQuery $query, AbilityResolver $abilities): Response|RedirectResponse
    {
        $user = $request->user();
        $page = (int) (Validator::make($request->query(), ['page' => ['nullable', 'integer', 'min:1']])->valid()['page'] ?? 1);

        if ($page > 1) {
            $total = $query->total();
            $lastPage = max(1, (int) ceil($total / PendingProposalListQuery::PER_PAGE));

            if ($total > 0 && $page > $lastPage) {
                return redirect()->to($request->fullUrlWithQuery(['page' => $lastPage]));
            }
        }

        return Inertia::render('status-proposals/index', [
            'pending_proposals' => Inertia::defer(function () use ($query, $page): array {
                $items = $query->paginate($page)->withQueryString();

                return [
                    'data' => $items->getCollection()->map(fn (VendorStatusProposal $proposal): array => PendingProposalRowPayload::for($proposal))->values()->all(),
                    'current_page' => $items->currentPage(),
                    'last_page' => $items->lastPage(),
                    'per_page' => $items->perPage(),
                    'total' => $items->total(),
                    'from' => $items->firstItem(),
                    'to' => $items->lastItem(),
                    'prev_url' => $items->previousPageUrl(),
                    'next_url' => $items->nextPageUrl(),
                ];
            }, rescue: true),
            'can' => [
                'view_asset' => $abilities->has($user, 'asset.view'),
                'view_purchase_order' => $user->can('viewAny', PurchaseOrder::class),
            ],
        ]);
    }
}
