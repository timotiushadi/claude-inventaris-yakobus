<?php

use App\Http\Controllers\Portal\PortalEntryController;
use App\Http\Controllers\Portal\PortalSessionEndedController;
use App\Http\Controllers\Portal\PortalSignInController;
use App\Http\Middleware\Portal\ValidatePortalSession;
use App\Http\Middleware\Portal\VerifyPortalCsrfToken;
use App\Http\Middleware\Portal\VerifyPortalOrigin;
use App\Support\Portal\PortalEndedVariant;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rute Portal Vendor (checkpoint 6.7b, ADR-0013 butir 9 dan 12)
|--------------------------------------------------------------------------
|
| Dimuat dari `bootstrap/app.php` (`withRouting(then:)`), BUKAN lewat grup `web`: grup itu memasang
| middleware pengguna internal (auth, tenant, Inertia aplikasi). Dua grup milik portal sendiri
| didefinisikan di `bootstrap/app.php`:
|
| - `portal.bare`    tanpa cookie dan tanpa sesi (halaman statis; crawler dan pratinjau tautan
|                    tidak membuat sesi);
| - `portal.session` cookie, sesi, CSRF, dan validasi ulang sesi kerja portal sendiri.
|
| Wewenang portal TIDAK lewat Gate/Policy/`can:`; penjaganya `ValidatePortalSession`.
*/

Route::middleware('portal.bare')->group(function (): void {
    Route::get('portal/masuk', [PortalSignInController::class, 'show'])->name('portal.sign-in');
    Route::get('portal/berakhir/{variant}', [PortalSessionEndedController::class, 'show'])
        ->whereIn('variant', PortalEndedVariant::slugs())
        ->name('portal.ended');
});

Route::middleware('portal.session')->group(function (): void {
    // Penukaran token: belum ada sesi, jadi tanpa CSRF dan tanpa validasi ulang; penjaganya asal permintaan dan batas laju.
    Route::post('portal/masuk', [PortalSignInController::class, 'store'])
        ->withoutMiddleware([VerifyPortalCsrfToken::class, ValidatePortalSession::class])
        ->middleware([VerifyPortalOrigin::class, 'throttle:portal-exchange'])
        ->name('portal.sign-in.store');

    Route::get('portal', [PortalEntryController::class, 'show'])
        ->middleware('throttle:portal-page')
        ->name('portal.entry');
});
