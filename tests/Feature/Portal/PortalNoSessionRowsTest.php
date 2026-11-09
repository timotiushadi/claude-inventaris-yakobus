<?php

namespace Tests\Feature\Portal;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesPortalBrowser;
use Tests\TestCase;

/**
 * C3 (checkpoint 6.7b, ADR-0013 butir 9, DA-6.7b-1): alur portal TIDAK pernah menulis baris ke
 * tabel `sessions`. `phpunit.xml` memakai `SESSION_DRIVER=array` (F10), jadi test memaksa
 * `session.driver=database` pada aplikasi; tanpa itu hitungan nol lulus palsu.
 */
class PortalNoSessionRowsTest extends TestCase
{
    use RefreshDatabase, UsesPortalBrowser;

    public function test_c3_the_portal_flow_never_writes_a_row_to_the_sessions_table(): void
    {
        config(['session.driver' => 'database', 'app.debug' => false]);
        app('session')->forgetDrivers();
        $this->registerPortalProbeRoutes();

        // Kontrol positif: jalur aplikasi (grup web) memang menulis baris `sessions`; tanpa ini
        // hitungan nol bisa berarti driver database tidak pernah aktif.
        $this->get('/login');
        $this->assertGreaterThan(0, DB::table('sessions')->count(), 'Kontrol positif: sesi aplikasi harus menulis baris.');
        DB::table('sessions')->delete();

        $this->resetBrowser();
        $this->browseGet('/portal/masuk');
        $this->browsePost('/portal/_t/ping');
        $this->browseGet('/portal/_t/ping');
        $token = $this->browseGet('/portal/_t/token')->json('token');
        $this->browsePost('/portal/_t/ping', ['_token' => $token]);
        $this->browseGet('/portal/tidak-ada');
        $this->browseGet('/portal/_t/limited');
        $this->browseGet('/portal/_t/limited');
        $this->browseGet('/portal/_t/boom');

        $this->assertSame(0, DB::table('sessions')->count());
    }
}
