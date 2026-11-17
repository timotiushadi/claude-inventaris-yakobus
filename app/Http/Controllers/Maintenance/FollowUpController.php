<?php

namespace App\Http\Controllers\Maintenance;

use App\Http\Controllers\Controller;
use App\Models\FollowUpItem;
use App\Policies\FollowUpItemPolicy;
use App\Support\Concurrency\ConcurrencyFailure;
use App\Support\FollowUps\FollowUpCloser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Tutup Tindak Lanjut untuk petugas (checkpoint 6.10a, BR-45, FR-15). Wewenang lewat `can:close,followUpItem`
 * ({@see FollowUpItemPolicy}); seluruh penulisan lewat {@see FollowUpCloser}, yang penolakannya merender dirinya sendiri
 * (`FollowUpException::render()`: konflik toast info / JSON 409, catatan tidak sah 422 pada `errors.note`). Controller TIDAK membuka
 * transaksi, TIDAK memakai FormRequest (aturan catatan SATU sumber di `FollowUpCloser::normalizeNote()`; nilai non-string menjadi
 * `''` dan ditolak `note_required`), dan TIDAK mengunci apa pun. Hanya kegagalan proses basis data (deadlock, batas tunggu kunci)
 * ditangkap {@see ConcurrencyFailure}: larik konteks yang diteruskan HANYA id; pesan galat yang ikut tercatat memuat SQL beserta
 * binding (termasuk catatan penutupan; sama dengan utang 6.9b-2 (d), ROADMAP G-341). Rute daftar (`follow-ups.index`) lahir di 6.10b.
 */
class FollowUpController extends Controller
{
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

            return back(303, fallback: route('dashboard'));
        }

        if ($json) {
            return response()->json(['result' => 'closed']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.follow_up.flash.closed')]);

        // Fallback `dashboard` di 6.10a; diganti `follow-ups.index` di 6.10b (daftar belum ada).
        return back(303, fallback: route('dashboard'));
    }
}
