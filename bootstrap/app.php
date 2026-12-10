<?php

use App\Http\Controllers\ReleaseMarkerController;
use App\Http\Controllers\RobotsController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\NoIndexOutsideProduction;
use App\Http\Middleware\Portal\HandlePortalInertiaRequests;
use App\Http\Middleware\Portal\PortalEncryptCookies;
use App\Http\Middleware\Portal\PortalResponseHeaders;
use App\Http\Middleware\Portal\PortalStartSession;
use App\Http\Middleware\Portal\RequirePortalJson;
use App\Http\Middleware\Portal\ValidatePortalSession;
use App\Http\Middleware\Portal\VerifyPortalCsrfToken;
use App\Http\Middleware\RequireTenantContext;
use App\Http\Middleware\ResolveTenantContext;
use App\Support\ErrorPageContext;
use App\Support\Portal\PortalErrorRenderer;
use App\Support\Portal\PortalPaths;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Portal Vendor (6.7b, ADR-0013 butir 9 dan 12): berkas rute SENDIRI di luar grup `web`.
        then: function (): void {
            Route::group([], base_path('routes/portal.php'));

            // `/robots.txt` dinamis (jalur D, D.3, G-357 Q9): tanpa grup middleware (tanpa sesi dan cookie),
            // dan berupa kontroler agar `route:cache` pada deploy tidak gagal. `public/robots.txt` sengaja tidak ada.
            Route::get('robots.txt', RobotsController::class)->name('robots');

            // Penanda rilis (D.4a, G-362): nonce acak per deploy yang ditulis `remote.sh prepare`; runner memastikan jawaban
            // `/up` datang dari rilis BARU, bukan rilis lama yang masih di cache jalur PHP. Tanpa grup middleware (tanpa sesi
            // dan cookie) dan berupa kontroler agar `route:cache` jalan.
            Route::get('up/release', ReleaseMarkerController::class)->name('up.release');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // Portal Vendor (6.7b): header keamanan dipasang middleware GLOBAL paling luar yang hanya
        // bertindak untuk jalur `portal`/`portal/*`, supaya galat, OPTIONS, 404 tanpa rute, dan mode
        // perawatan ikut kena (F11). Dua grup di bawah TIDAK memuat satu pun middleware grup `web`:
        // petugas yang sedang login dan membuka tautan vendor di peramban yang sama tidak boleh
        // membawa data penggunanya ke halaman portal (ADR-0013 butir 12).
        $middleware->prepend(PortalResponseHeaders::class);

        // `noindex` di semua respons selama `SearchIndexing::allowed()` salah (D.3, G-357 Q9; D.4b). Dipasang
        // `append` (di dalam PortalResponseHeaders), tidak menimpa header yang sudah ada.
        $middleware->append(NoIndexOutsideProduction::class);
        $middleware->group('portal.bare', [
            HandlePortalInertiaRequests::class,
        ]);
        $middleware->group('portal.session', [
            PortalEncryptCookies::class,
            PortalStartSession::class,
            VerifyPortalCsrfToken::class,
            ValidatePortalSession::class,
            HandlePortalInertiaRequests::class,
        ]);
        // Batas laju halaman (kunci = id sesi portal) harus berjalan SESUDAH validasi sesi kerja.
        $middleware->prependToPriorityList(before: ThrottleRequests::class, prepend: ValidatePortalSession::class);

        // EnsureAccountIsActive dipasang sebelum ResolveTenantContext supaya
        // konteks tenant tidak pernah dihitung untuk akun yang sudah mati, dan
        // ResolveTenantContext sebelum HandleInertiaRequests supaya tenant aktif
        // sudah pasti saat props Inertia disusun. EnsurePasswordChanged
        // (checkpoint 3.8, K-4) menyusul EnsureAccountIsActive dan mendahului
        // ResolveTenantContext -- akun yang wajib ganti kata sandi tidak perlu
        // tenant aktif dihitung sama sekali sebelum itu selesai.
        $middleware->web(append: [
            HandleAppearance::class,
            EnsureAccountIsActive::class,
            EnsurePasswordChanged::class,
            ResolveTenantContext::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Binding model rute (SubstituteBindings) berjalan sebelum middleware
        // yang ditambahkan lewat web(append:), padahal model bertenant --
        // Jenis Barang sejak 3.3b -- hanya dapat di-resolve bila tenant aktif
        // sudah terpasang. Kedua middleware itu didahulukan dari
        // SubstituteBindings, tetap sesudah Authenticate; jadi Jenis Barang
        // milik tenant lain menghasilkan 404, bukan galat konteks.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureAccountIsActive::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ResolveTenantContext::class);

        // Alias, bukan bagian grup web: route yang sah tanpa tenant aktif
        // (pemilihan tenant, profil, halaman galat) tidak boleh ikut dipaksa.
        $middleware->alias([
            'tenant' => RequireTenantContext::class,
            'portal.json' => RequirePortalJson::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Token vendor tidak pernah di-flash ke sesi sebagai input lama (ADR-0013 butir 11).
        $exceptions->dontFlash(['token']);

        // Galat Portal Vendor (6.7b, ADR-0013 butir 12): callback ini WAJIB terdaftar SEBELUM
        // penangan SCR-A06/A07 di bawah, yang memanggil ErrorPageContext (tenant, peran, tautan
        // kembali) dan tidak boleh menyentuh jalur `portal/*`.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! PortalPaths::matches($request)) {
                return null;
            }

            return app(PortalErrorRenderer::class)->render($request, $e);
        });

        // SCR-A06 (403) / SCR-A07 (404), checkpoint 2.8 -- halaman Inertia
        // kustom, bukan fallback Laravel default. Laravel sudah mengubah
        // ModelNotFoundException/AuthorizationException menjadi
        // NotFoundHttpException/AccessDeniedHttpException sebelum callback
        // ini dipanggil, jadi HttpExceptionInterface + getStatusCode() cukup
        // menangkap keduanya tanpa daftar tipe exception yang panjang.
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return null;
            }

            $status = $e->getStatusCode();

            if (! in_array($status, [403, 404], true)) {
                return null;
            }

            $page = $status === 403 ? 'errors/403' : 'errors/404';

            return Inertia::render($page, app(ErrorPageContext::class)->forRequest($request))
                ->toResponse($request)
                ->setStatusCode($status);
        });
    })->create();
