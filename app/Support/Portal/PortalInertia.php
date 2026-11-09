<?php

namespace App\Support\Portal;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pembangun respons Inertia untuk Portal Vendor (checkpoint 6.7b, ADR-0013 butir 12, DA-6.7b-8).
 *
 * Objek `Inertia\Response` dibangun LANGSUNG dengan prop bersama persis dua kunci (`locale`,
 * `translations` grup `portal`); tidak memanggil `Inertia::render`, `Inertia::share`, maupun
 * `Inertia::setRootView`. Alasannya (F1): `Inertia::share()` menggabungkan ke `ResponseFactory`
 * yang singleton, dan `HandleInertiaRequests` aplikasi menaruh `auth`, `shell`, `ui` di sana;
 * di test (satu app untuk banyak permintaan) dan Octane prop aplikasi akan bocor ke portal bila
 * portal memakai `Inertia::render`. Root view `portal` dipasang per objek respons, bukan pada
 * singleton.
 *
 * Prop `errors` tidak dibagikan di 6.7b (DA-6.7b-8).
 */
final class PortalInertia
{
    /** Root view Blade portal (tanpa skrip/gaya inline, ADR-0013 butir 12). */
    public const ROOT_VIEW = 'portal';

    /**
     * Respons halaman portal dengan status HTTP tertentu.
     *
     * @param  array<string, mixed>  $props
     */
    public static function render(Request $request, string $component, array $props = [], int $status = 200): Response
    {
        $page = new InertiaResponse(
            $component,
            [
                'locale' => app()->getLocale(),
                'translations' => Lang::get('portal'),
            ],
            $props,
            self::ROOT_VIEW,
            self::version(),
            false,
        );

        $response = $page->toResponse($request);
        $response->setStatusCode($status);
        $response->headers->set('Vary', 'X-Inertia');

        return $response;
    }

    /**
     * Versi aset (rumus `Inertia\Middleware::version()`): hash manifest Vite; kosong bila belum
     * ada build. Dipakai klien untuk mendeteksi bundel basi (HTTP 409).
     */
    public static function version(): string
    {
        if (config('app.asset_url')) {
            return hash('xxh128', (string) config('app.asset_url'));
        }

        $manifest = public_path('build/manifest.json');

        if (file_exists($manifest)) {
            return (string) hash_file('xxh128', $manifest);
        }

        return '';
    }
}
