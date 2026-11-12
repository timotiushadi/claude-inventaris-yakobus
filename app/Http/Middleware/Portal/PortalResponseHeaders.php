<?php

namespace App\Http\Middleware\Portal;

use App\Support\Portal\PortalErrorRenderer;
use App\Support\Portal\PortalPaths;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan Portal Vendor (checkpoint 6.7b, ADR-0013 butir 11, DA-6.7b-10, DA-6.7b-11).
 *
 * Middleware GLOBAL (dipasang paling luar lewat `prepend`) yang bertindak hanya untuk jalur
 * `portal` / `portal/*`, bukan middleware grup rute: dengan begitu galat, OPTIONS, 404 tanpa
 * rute, dan mode perawatan juga mendapat header yang sama (F11). Respons aplikasi tidak disentuh:
 * CSP ini akan mematikan skrip inline di `app.blade.php`.
 *
 * Nonce dibuat SEKALI per permintaan portal sebelum view dirender (`Vite::useCspNonce()`), dipakai
 * `@vite` dan header CSP yang sama. Produksi menolak HTTP dengan 403 untuk SEMUA metode tanpa
 * pengalihan (DA-13-6): rahasia tidak boleh pernah melintas tanpa TLS.
 */
class PortalResponseHeaders
{
    /** CSP penyaji foto vendor (6.8b): berkas JPEG tidak boleh menjalankan apa pun; satu-satunya CSP yang dipertahankan middleware ini. */
    public const PHOTO_POLICY = "sandbox; default-src 'none'";

    public function __construct(private readonly PortalErrorRenderer $errors) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! PortalPaths::matches($request)) {
            return $next($request);
        }

        $nonce = Vite::useCspNonce();

        $response = $this->rejectsInsecure($request)
            ? $this->errors->page($request, 403)
            : $next($request);

        $this->apply($response, $nonce);

        return $response;
    }

    /**
     * PRASYARAT: portal mengandalkan `isSecure()` MENTAH (topologi hosting tanpa proxy, ADR-0013
     * butir 10). Bila kelak memakai proxy TLS, daftar proxy tepercaya wajib dikonfigurasi eksplisit
     * dan pemeriksa HTTPS ini harus dipindah SESUDAH `TrustProxies`; `trustProxies('*')` dilarang.
     */
    private function rejectsInsecure(Request $request): bool
    {
        return app()->isProduction() && ! $request->isSecure();
    }

    private function apply(Response $response, string $nonce): void
    {
        $headers = $response->headers;

        $headers->set('Referrer-Policy', 'no-referrer');
        $headers->set('Cache-Control', 'no-store, private');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Robots-Tag', 'noindex');

        // Penyaji foto (6.8b, M3) memasang PERSIS {@see self::PHOTO_POLICY}: hanya nilai itu dipertahankan. CSP lain, termasuk
        // yang berawalan `sandbox` tetapi longgar (`sandbox allow-scripts ...`), selalu ditimpa kebijakan halaman.
        if ($headers->get('Content-Security-Policy') !== self::PHOTO_POLICY) {
            $headers->set('Content-Security-Policy', $this->policy($nonce));
        }
    }

    /**
     * Daftar direktif CSP. `base-uri`, `form-action`, `object-src`, dan nonce adalah pengetatan
     * di atas ADR (DA-6.7b-10); saat Vite dev server menyala di lokal, asalnya ikut diizinkan.
     */
    private function policy(string $nonce): string
    {
        $script = ["'self'", "'nonce-{$nonce}'"];
        $style = ["'self'", "'nonce-{$nonce}'"];
        $connect = ["'self'"];

        foreach ($this->devServerSources() as $source) {
            $script[] = $source;
            $style[] = $source;
            $connect[] = $source;
        }

        return implode('; ', [
            "default-src 'self'",
            'script-src '.implode(' ', $script),
            'style-src '.implode(' ', $style),
            'connect-src '.implode(' ', $connect),
            "frame-ancestors 'none'",
            "base-uri 'none'",
            "form-action 'self'",
            "object-src 'none'",
        ]);
    }

    /**
     * Asal server Vite (http dan ws) hanya saat `npm run dev` menyala dan lingkungan `local`.
     *
     * @return list<string>
     */
    private function devServerSources(): array
    {
        if (! app()->environment('local') || ! Vite::isRunningHot()) {
            return [];
        }

        $hot = trim((string) @file_get_contents(Vite::hotFile()));
        $parts = parse_url($hot);

        if ($hot === '' || ! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return [];
        }

        $authority = $parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        return [$parts['scheme'].'://'.$authority, ($parts['scheme'] === 'https' ? 'wss' : 'ws').'://'.$authority];
    }
}
