<?php

namespace App\Http\Middleware\Portal;

use App\Support\Portal\PortalSessionManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;

/**
 * Memulai sesi portal dengan store dan cookie SENDIRI (checkpoint 6.7b, ADR-0013 butir 9).
 *
 * `PortalSessionManager::beginRequest()` dipanggil lebih dulu di setiap permintaan (F3: kernel HTTP
 * tidak mengosongkan instans scoped), lalu cookie muatan yang diantrekan handler dipasang ke respons
 * SEBELUM `PortalEncryptCookies` (lapisan luar) mengenkripsinya.
 */
class PortalStartSession extends StartSession
{
    public function __construct(private readonly PortalSessionManager $portalSessions)
    {
        parent::__construct($portalSessions);
    }

    /**
     * {@inheritdoc}
     */
    public function handle($request, Closure $next)
    {
        $this->portalSessions->beginRequest();

        $response = parent::handle($request, $next);

        foreach ($this->portalSessions->queuedCookies() as $cookie) {
            $response->headers->setCookie($cookie);
        }

        return $response;
    }

    /**
     * Portal tidak menyimpan "URL sebelumnya": isi sesi hanya tiga kunci milik portal (ADR-0013
     * butir 8), dan alamat permintaan (yang bisa memuat query) tidak perlu ikut ke cookie.
     */
    protected function storeCurrentUrl(Request $request, $session): void
    {
        //
    }
}
