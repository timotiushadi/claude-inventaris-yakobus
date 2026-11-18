<?php

namespace App\Http\Controllers\Maintenance;

use App\Http\Controllers\Controller;
use App\Models\FollowUpItem;
use App\Models\PurchaseOrder;
use App\Policies\FollowUpItemPolicy;
use App\Support\Assets\FiscalCalendar;
use App\Support\Authorization\AbilityResolver;
use App\Support\Concurrency\ConcurrencyFailure;
use App\Support\FollowUps\FollowUpCloser;
use App\Support\FollowUps\FollowUpListQuery;
use App\Support\FollowUps\FollowUpRowPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tutup Tindak Lanjut untuk petugas (checkpoint 6.10a, BR-45, FR-15). Wewenang lewat `can:close,followUpItem`
 * ({@see FollowUpItemPolicy}); seluruh penulisan lewat {@see FollowUpCloser}, yang penolakannya merender dirinya sendiri
 * (`FollowUpException::render()`: konflik toast info / JSON 409, catatan tidak sah 422 pada `errors.note`). Controller TIDAK membuka
 * transaksi, TIDAK memakai FormRequest (aturan catatan SATU sumber di `FollowUpCloser::normalizeNote()`; nilai non-string menjadi
 * `''` dan ditolak `note_required`), dan TIDAK mengunci apa pun. Hanya kegagalan proses basis data (deadlock, batas tunggu kunci)
 * ditangkap {@see ConcurrencyFailure}: larik konteks yang diteruskan HANYA id; pesan galat yang ikut tercatat memuat SQL beserta
 * binding (termasuk catatan penutupan; sama dengan utang 6.9b-2 (d), ROADMAP G-341). Daftar (`index`, SCR-G11, 6.10b) hanya MEMBACA lewat
 * {@see FollowUpListQuery} dan {@see FollowUpRowPayload}: baris dimuat tertunda (`Inertia::defer(..., rescue: true)`, SELURUH paginate dan
 * payload di dalam closure), "hari ini" WIB dan hak Tutup dibekukan SEKALI per permintaan.
 */
class FollowUpController extends Controller
{
    public function index(Request $request, FollowUpListQuery $query, AbilityResolver $abilities): Response|RedirectResponse
    {
        $user = $request->user();
        // Query string bukan formulir: nilai tak sah diabaikan, bukan galat (kelas 6.10a menyaringnya).
        $filters = FollowUpListQuery::filtersFrom($request->query());
        $page = (int) ($filters['page'] ?? 1);

        if ($page > 1) {
            $total = $query->total($filters);
            $lastPage = max(1, (int) ceil($total / FollowUpListQuery::PER_PAGE));

            if ($total > 0 && $page > $lastPage) {
                return redirect()->to($request->fullUrlWithQuery(['page' => $lastPage]));
            }
        }

        // Dibekukan SEKALI per permintaan (bukan per baris): umur dan hak Tutup memakai nilai yang sama untuk seluruh baris.
        $today = FiscalCalendar::today();
        // Policy `close` tidak membaca barisnya (DA-2): contoh model kosong cukup. Bukan `new FollowUpItem`: penjaga K14 melarang pembuatan model di luar pemutus.
        $canClose = $user->can('close', FollowUpItem::query()->getModel());

        return Inertia::render('follow-ups/index', [
            'follow_ups' => Inertia::defer(function () use ($query, $filters, $today, $canClose): array {
                // `withQueryString()` di sini (bukan di kelas 6.10a): prev_url/next_url mempertahankan filter.
                $items = $query->paginate($filters)->withQueryString();

                return [
                    'data' => $items->getCollection()->map(fn (FollowUpItem $item): array => FollowUpRowPayload::for($item, $today, $canClose))->values()->all(),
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
            // `page` dikecualikan: bukan filter.
            'filters' => array_filter(
                array_intersect_key($filters, array_flip(['status', 'origin', 'asset', 'po', 'from', 'to'])),
                fn (mixed $value): bool => filled($value),
            ),
            // Berkuery: dibungkus fn supaya permintaan parsial (hanya `follow_ups`) tidak menjalankannya lagi.
            'has_any' => fn (): bool => $query->hasAny(),
            'open_count' => fn (): int => $query->openCount(),
            'can' => [
                'view_asset' => $abilities->has($user, 'asset.view'),
                'move' => $abilities->has($user, 'asset.move'),
                'view_purchase_order' => $user->can('viewAny', PurchaseOrder::class),
                'close' => $canClose,
            ],
        ]);
    }

    public function close(Request $request, FollowUpItem $followUpItem, FollowUpCloser $closer): RedirectResponse|JsonResponse
    {
        $value = $request->input('note');
        $note = is_string($value) ? $value : '';

        $written = ConcurrencyFailure::attempt(
            'follow_up.close',
            ['follow_up_id' => (string) $followUpItem->getKey(), 'user_id' => (string) $request->user()->getKey()],
            function () use ($closer, $followUpItem, $request, $note): void {
                $closer->close($followUpItem, $request->user(), $note);
            },
        );

        $json = $request->expectsJson() && ! $request->header('X-Inertia');

        if (! $written) {
            $message = __('ui.follow_up.flash.concurrency_retry');

            if ($json) {
                return response()->json(['message' => $message, 'reason' => 'concurrency_retry'], 409);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

            return back(303, fallback: route('follow-ups.index'));
        }

        if ($json) {
            return response()->json(['result' => 'closed']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.follow_up.flash.closed')]);

        return back(303, fallback: route('follow-ups.index'));
    }
}
