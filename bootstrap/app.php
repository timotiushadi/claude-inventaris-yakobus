<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireTenantContext;
use App\Http\Middleware\ResolveTenantContext;
use App\Support\ErrorPageContext;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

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
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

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
