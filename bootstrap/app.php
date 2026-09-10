<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireTenantContext;
use App\Http\Middleware\ResolveTenantContext;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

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
        // sudah pasti saat props Inertia disusun.
        $middleware->web(append: [
            HandleAppearance::class,
            EnsureAccountIsActive::class,
            ResolveTenantContext::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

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
    })->create();
