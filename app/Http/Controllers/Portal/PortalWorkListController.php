<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Support\Portal\PortalInertia;
use App\Support\Portal\PortalVisit;
use App\Support\Portal\PortalWorkListPayload;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SCR-H02 (checkpoint 6.8b, ADR-0013 butir 14): daftar aset PO sesi ini beserta keadaan pekerjaannya. Hanya dapat dicapai lewat
 * `ValidatePortalSession`; tidak memanggil penulis apa pun.
 */
class PortalWorkListController extends Controller
{
    public function show(Request $request): Response
    {
        return PortalInertia::render($request, 'portal/work-list', PortalWorkListPayload::for(PortalVisit::fromRequest($request)));
    }
}
