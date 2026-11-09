<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Support\Portal\PortalEndedVariant;
use App\Support\Portal\PortalInertia;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SCR-H07 (checkpoint 6.7b, ADR-0013 butir 9, 10): satu halaman per varian, status 403 (DA-6.7b-14), tanpa tautan dan tanpa
 * tombol. Berada di grup `portal.bare`: tidak membaca maupun menulis cookie. Tujuan pengalihan hasil penukaran token (PRG).
 */
class PortalSessionEndedController extends Controller
{
    public function show(Request $request, string $variant): Response
    {
        $resolved = PortalEndedVariant::from($variant);

        return PortalInertia::render($request, 'portal/session-ended', ['variant' => $resolved->langKey()], 403);
    }
}
