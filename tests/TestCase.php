<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /**
     * SSR Inertia dimatikan di seluruh suite: bila Vite dev server menyala (public/hot), render halaman di test ikut
     * memanggil server dev dan badan HTML respons dapat berasal dari render lain (terbukti pada 5.8a). Test memeriksa
     * objek halaman (`viewData('page')`, `assertInertia`). Utang SSR produksi: docs/ROADMAP.md G-186 butir 2b.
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
