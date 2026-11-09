<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Support\Portal\PortalEndedVariant;
use App\Support\Portal\PortalTokenExchange;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Masuk Portal Vendor (checkpoint 6.7b, ADR-0013 butir 8, DA-6.7b-4, DA-6.7b-6).
 *
 * `show`: Blade polos dengan skrip eksternal (BUKAN Inertia: Inertia menyimpan `#TOKEN` ke `history.state`); halaman
 * statis ini tidak membuat sesi maupun cookie, tidak memantulkan query, dan tidak menyentuh basis data.
 *
 * `store`: SEMUA hasil dijawab 303 (kirim lalu alihkan) supaya token tidak tinggal di riwayat peramban. Sukses: sesi portal
 * diganti total (`invalidate()` + token CSRF baru, anti fixation), tiga kunci disimpan, lalu ke `/portal`. Gagal: sesi portal
 * yang sudah ada TIDAK disentuh. Token dibaca dengan `post()` dan diperiksa manual (bukan `validate()`: galat validasi akan
 * memantulkan input lama).
 */
class PortalSignInController extends Controller
{
    public function show(): View
    {
        return view('portal.sign-in');
    }

    public function store(Request $request, PortalTokenExchange $exchange): RedirectResponse
    {
        $result = $exchange->exchange($request->post('token'), CarbonImmutable::now('UTC'));

        if (! $result->isSignedIn()) {
            return redirect()->to('/portal/berakhir/'.($result->variant ?? PortalEndedVariant::Invalid)->value, 303);
        }

        $session = $request->session();
        $session->invalidate();
        $session->regenerateToken();
        $session->put('portal.work_session_id', $result->workSessionId);
        $session->put('portal.tenant_id', $result->tenantId);
        $session->put('portal.token_hash', $result->tokenHash);

        return redirect()->to('/portal', 303);
    }
}
