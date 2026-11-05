<?php

namespace App\Http\Controllers\Help;

use App\Http\Controllers\Controller;
use App\Support\Help\TourGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Isi tur pengenalan sebagai JSON baca-saja (ADR-0014). Teks tur TIDAK ikut
 * prop bersama `translations`; klien memintanya hanya saat pengguna menekan
 * tombol Bantuan. Langkah disaring per kapabilitas di sini; id tak dikenal
 * dan tur tanpa kapabilitas sama-sama 404 supaya keberadaan tur tidak bocor.
 */
class TourController extends Controller
{
    public function show(Request $request, TourGate $gate, string $tour): JsonResponse
    {
        $user = $request->user();

        abort_if($user === null, 404);

        $payload = $gate->payload($user, $tour);

        abort_if($payload === null, 404);

        return response()->json($payload);
    }
}
