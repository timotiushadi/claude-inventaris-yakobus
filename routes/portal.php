<?php

use App\Http\Controllers\Portal\PortalEntryController;
use App\Http\Controllers\Portal\PortalProposalController;
use App\Http\Controllers\Portal\PortalScanController;
use App\Http\Controllers\Portal\PortalSessionEndedController;
use App\Http\Controllers\Portal\PortalSignInController;
use App\Http\Controllers\Portal\PortalSubmitController;
use App\Http\Controllers\Portal\PortalWorkItemController;
use App\Http\Controllers\Portal\PortalWorkListController;
use App\Http\Controllers\Portal\PortalWorkPhotoController;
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

    // Pekerjaan vendor (6.8b, ADR-0013 butir 14-19). Semua di dalam `ValidatePortalSession`; batas laju halaman/tulis `portal-page`,
    // penyaji foto `portal-photo`; rute tulis hanya melayani klien JSON (`portal.json`, 406 selain itu). Nomor aset adalah string
    // rute (tanpa binding model implisit): digolongkan `ScanCodeResolver::classify()` oleh controller.
    Route::get('portal/pekerjaan', [PortalWorkListController::class, 'show'])
        ->middleware('throttle:portal-page')
        ->name('portal.work.index');

    Route::get('portal/pindai', [PortalScanController::class, 'show'])
        ->middleware('throttle:portal-page')
        ->name('portal.scan');
    Route::post('portal/pindai', [PortalScanController::class, 'resolve'])
        ->middleware(['throttle:portal-page', 'portal.json'])
        ->name('portal.scan.resolve');

    Route::get('portal/aset/{assetNumber}', [PortalWorkItemController::class, 'show'])
        ->where('assetNumber', '[^/]{1,64}')
        ->middleware('throttle:portal-page')
        ->name('portal.work.show');
    Route::post('portal/aset/{assetNumber}/mulai', [PortalWorkItemController::class, 'start'])
        ->where('assetNumber', '[^/]{1,64}')
        ->middleware(['throttle:portal-page', 'portal.json'])
        ->name('portal.work.start');
    Route::post('portal/aset/{assetNumber}/foto', [PortalWorkItemController::class, 'photo'])
        ->where('assetNumber', '[^/]{1,64}')
        ->middleware(['throttle:portal-page', 'portal.json'])
        ->name('portal.work.photo');
    Route::post('portal/aset/{assetNumber}/selesai', [PortalWorkItemController::class, 'finish'])
        ->where('assetNumber', '[^/]{1,64}')
        ->middleware(['throttle:portal-page', 'portal.json'])
        ->name('portal.work.finish');
    // Usulan perubahan status (6.9b-2, SCR-H05, BR-43): GET payload, POST usul (tulis hanya klien JSON).
    Route::get('portal/aset/{assetNumber}/usulan', [PortalProposalController::class, 'show'])
        ->where('assetNumber', '[^/]{1,64}')
        ->middleware('throttle:portal-page')
        ->name('portal.proposal.show');
    Route::post('portal/aset/{assetNumber}/usulan', [PortalProposalController::class, 'store'])
        ->where('assetNumber', '[^/]{1,64}')
        ->middleware(['throttle:portal-page', 'portal.json'])
        ->name('portal.proposal.store');
    Route::get('portal/aset/{assetNumber}/foto/{photo}', [PortalWorkPhotoController::class, 'show'])
        ->where('assetNumber', '[^/]{1,64}')
        ->whereUuid('photo')
        ->middleware('throttle:portal-photo')
        ->name('portal.work.photo.show');

    Route::get('portal/kirim', [PortalSubmitController::class, 'show'])
        ->middleware('throttle:portal-page')
        ->name('portal.submit.show');
    Route::post('portal/kirim', [PortalSubmitController::class, 'store'])
        ->middleware(['throttle:portal-page', 'portal.json'])
        ->name('portal.submit');
});
