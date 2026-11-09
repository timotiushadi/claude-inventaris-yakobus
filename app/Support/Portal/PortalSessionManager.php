<?php

namespace App\Support\Portal;

use Illuminate\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Cookie\CookieJar;
use Illuminate\Session\SessionManager;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Pengelola sesi khusus Portal Vendor (checkpoint 6.7b, ADR-0013 butir 9, DA-6.7b-1).
 *
 * Memegang salinan konfigurasinya sendiri (`PortalConfig::sessionConfig()`) lewat repositori terpisah,
 * jadi `config('session')` aplikasi tidak pernah dibaca maupun ditulis: tidak ada `config([...])`
 * per request (bocor di Octane). Di-bind `scoped`; karena kernel HTTP tidak memanggil
 * `forgetScopedInstances()` (F3), `beginRequest()` WAJIB dipanggil `PortalStartSession` di awal
 * setiap permintaan: ia membuang driver (store dan handler lama), menyusun ulang konfigurasi
 * (lingkungan produksi dihitung ulang), dan menyiapkan CookieJar baru supaya antrean cookie
 * permintaan sebelumnya tidak ikut terbawa.
 */
class PortalSessionManager extends SessionManager
{
    private CookieJar $cookies;

    public function __construct(Container $container)
    {
        parent::__construct($container);

        $this->beginRequest();
    }

    /**
     * Mulai permintaan baru: sesi dan antrean cookie dari permintaan sebelumnya dibuang.
     */
    public function beginRequest(): void
    {
        $this->config = new Repository(['session' => PortalConfig::sessionConfig()]);
        $this->forgetDrivers();

        $jar = new CookieJar;
        $jar->setDefaultPathAndDomain(
            PortalConfig::COOKIE_PATH,
            null,
            PortalConfig::secureCookie(),
            'lax',
        );
        $this->cookies = $jar;
    }

    /**
     * Cookie yang diantrekan handler sesi (muatan) pada permintaan ini, untuk dipasang ke respons.
     *
     * @return list<Cookie>
     */
    public function queuedCookies(): array
    {
        return array_values($this->cookies->getQueuedCookies());
    }

    /**
     * Driver `cookie` portal: handler terikat id dan CookieJar milik portal (bukan jar aplikasi).
     */
    protected function createCookieDriver()
    {
        return $this->buildSession(new PortalCookieSessionHandler(
            $this->cookies,
            PortalConfig::lifetimeMinutes(),
            false,
        ));
    }
}
