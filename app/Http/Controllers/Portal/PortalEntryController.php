<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Support\Portal\PortalEntryPayload;
use App\Support\Portal\PortalInertia;
use App\Support\Portal\PortalVisit;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SCR-H01 (checkpoint 6.7b, ADR-0013 butir 8, 14): nama Mitra, nomor PO, dan tombol "Masuk ke Sesi" (aktif sejak 6.8b: `can_enter`).
 * Hanya dapat dicapai lewat `ValidatePortalSession`, yang memasang {@see PortalVisit} dan konteks tenant.
 */
class PortalEntryController extends Controller
{
    public function show(Request $request): Response
    {
        return PortalInertia::render($request, 'portal/entry', PortalEntryPayload::for(PortalVisit::fromRequest($request)));
    }
}
