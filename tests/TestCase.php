<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /**
     * SSR Inertia dimatikan di seluruh suite. Sejak 5.8c bawaan produksi sudah mati (`INERTIA_SSR_ENABLED=false`,
     * G-188), tetapi pengaman ini tetap: `.env` mesin bisa menyalakannya, dan bila Vite dev server menyala
     * (public/hot) render halaman di test ikut memanggil server dev, dengan badan HTML yang dapat berasal dari
     * render lain (`SsrState` scoped menyimpan render pertama, terbukti pada 5.8a). Test memeriksa objek halaman
     * (`viewData('page')`, `assertInertia`). Test yang butuh SSR menyalakannya sendiri: tests/Feature/Inertia/InertiaSsrTest.php.
     */
    protected function setUp(): void
    {
        parent::setUp();

        config(['inertia.ssr.enabled' => false]);
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
