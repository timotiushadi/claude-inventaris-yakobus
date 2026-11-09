<?php

namespace Tests\Feature\Portal;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsPortalWorld;
use Tests\TestCase;

/**
 * Batas laju Portal Vendor (checkpoint 6.7b, katalog G; ADR-0013 butir 10, DA-13-5, DA-6.7b-13): penukaran 10/menit dan 50/jam
 * per IP klien SUNGGUHAN (REMOTE_ADDR, tanpa proxy tepercaya), halaman 120/menit per sesi portal. 429 berlaku juga untuk token sah.
 */
class PortalRateLimitTest extends TestCase
{
    use BuildsPortalWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        config(['app.debug' => false]);
        $this->registerPortalProbeRoutes();
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    private function junk(string $ip): int
    {
        return $this->exchange('sy.'.Str::random(10), [], ['REMOTE_ADDR' => $ip])->getStatusCode();
    }

    /**
     * G1/G2. Sepuluh POST dari satu IP lolos (campuran cacat, tak dikenal, sah); yang ke-11 dengan token SAH = 429 halaman portal
     * ber-Retry-After tanpa event; badan 429 sama untuk token sah dan cacat; IP lain tidak terdampak.
     */
    public function test_g1_g2_the_eleventh_exchange_from_one_ip_is_429_for_valid_and_invalid_tokens_alike(): void
    {
        $w = $this->liveSession();

        for ($i = 0; $i < 9; $i++) {
            $this->assertSame(303, $this->junk('10.20.0.1'));
        }

        $this->assertSame(303, $this->exchange($w['token'], [], ['REMOTE_ADDR' => '10.20.0.1'])->getStatusCode());
        $events = $this->eventCount();

        $valid = $this->exchange($w['token'], [], ['REMOTE_ADDR' => '10.20.0.1']);
        $invalid = $this->exchange('sy.x', [], ['REMOTE_ADDR' => '10.20.0.1']);

        $this->assertSame(429, $valid->getStatusCode());
        $this->assertSame(429, $invalid->getStatusCode());
        $this->assertNotNull($valid->headers->get('Retry-After'));
        $this->assertPortalSecurityHeaders($valid);
        $this->assertSame($this->portalPage($valid)['props'], $this->portalPage($invalid)['props']);
        $this->assertSame($events, $this->eventCount(), '429 tidak boleh menulis event.');

        $this->assertSame(303, $this->junk('10.20.0.2'), 'IP lain tidak dibatasi.');
    }

    private function eventCount(): int
    {
        return DB::table('work_session_events')->count();
    }

    /**
     * G3. Kunci memakai REMOTE_ADDR sungguhan: X-Forwarded-For berganti tidak menghindari batas; REMOTE_ADDR berganti dengan
     * X-Forwarded-For tetap tidak dibatasi.
     */
    public function test_g3_the_limiter_key_is_the_real_remote_address_not_a_forwarded_header(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->exchange('sy.x', ['X-Forwarded-For' => '1.1.1.'.$i], ['REMOTE_ADDR' => '10.21.0.1']);
        }

        $this->assertSame(429, $this->exchange('sy.x', ['X-Forwarded-For' => '2.2.2.2'], ['REMOTE_ADDR' => '10.21.0.1'])->getStatusCode());

        for ($i = 0; $i < 12; $i++) {
            $status = $this->exchange('sy.x', ['X-Forwarded-For' => '3.3.3.3'], ['REMOTE_ADDR' => '10.22.0.'.$i])->getStatusCode();
            $this->assertSame(303, $status);
        }
    }

    /**
     * G4. Batas menit pulih sesudah 61 detik; batas jam (50) tetap berlaku walau menitnya baru, lalu pulih sesudah satu jam.
     */
    public function test_g4_the_minute_and_hour_windows_are_independent(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->junk('10.23.0.1');
        }

        $this->assertSame(429, $this->junk('10.23.0.1'));
        $this->travelTo(now()->addSeconds(61));
        $this->assertSame(303, $this->junk('10.23.0.1'));

        // Total jam ini: 11 (satu yang ditolak tidak dihitung ulang? ia dihitung). Lanjutkan 5 per menit sampai batas jam.
        $hits = 11;

        while ($hits < 50) {
            for ($i = 0; $i < 5 && $hits < 50; $i++, $hits++) {
                $this->junk('10.23.0.1');
            }

            $this->travelTo(now()->addSeconds(61));
        }

        $status = $this->junk('10.23.0.1');
        $this->assertSame(429, $status, 'Batas jam (50) harus menolak walau menit ini baru.');

        $this->travelTo(now()->addHour()->addMinute());
        $this->assertSame(303, $this->junk('10.23.0.1'));
    }

    /**
     * G5. Limiter `portal-exchange`: dua batas berkunci berbeda, tanpa token maupun IP mentah di kunci, sama untuk dua permintaan
     * ber-IP sama dengan token dan X-Forwarded-For berbeda.
     */
    public function test_g5_the_exchange_limiter_has_two_distinct_keys_without_token_or_raw_ip(): void
    {
        $limiter = RateLimiter::limiter('portal-exchange');
        $make = fn (string $token, string $forwarded): Request => Request::create('/portal/masuk', 'POST', ['token' => $token], [], [], ['REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => $forwarded]);

        $a = $limiter($make('SY.'.Str::random(48), '8.8.8.8'));
        $b = $limiter($make('SY.'.Str::random(48), '7.7.7.7'));

        $this->assertCount(2, $a);
        $this->assertContainsOnlyInstancesOf(Limit::class, $a);
        $this->assertNotSame($a[0]->key, $a[1]->key);
        $this->assertStringStartsWith('m|', $a[0]->key);
        $this->assertStringStartsWith('h|', $a[1]->key);
        $this->assertSame([10, 50], [$a[0]->maxAttempts, $a[1]->maxAttempts]);
        $this->assertSame([60, 3600], [$a[0]->decaySeconds, $a[1]->decaySeconds]);
        $this->assertSame([$a[0]->key, $a[1]->key], [$b[0]->key, $b[1]->key]);

        foreach ($a as $limit) {
            $this->assertStringNotContainsString('10.0.0.5', $limit->key);
            $this->assertStringNotContainsString('8.8.8.8', $limit->key);
            $this->assertStringNotContainsString('SY.', $limit->key);
        }
    }

    /**
     * G6. Halaman: 120 GET /portal per sesi portal lolos, ke-121 = 429; perangkat lain tidak terdampak; limiter penukaran
     * dan halaman independen.
     */
    public function test_g6_the_page_limiter_is_per_portal_session_and_independent_of_the_exchange_limiter(): void
    {
        $w = $this->liveSession();
        $this->signedInBrowser($w['token'], ['REMOTE_ADDR' => '10.24.0.1']);

        for ($i = 0; $i < 118; $i++) {
            $this->assertSame(200, $this->browseGet('/portal')->getStatusCode(), "permintaan ke-{$i}");
        }

        $this->assertSame(200, $this->browseGet('/portal')->getStatusCode());
        $this->assertSame(429, $this->browseGet('/portal')->getStatusCode());

        // Limiter penukaran tidak ikut habis.
        $other = $this->liveSession();
        $this->resetBrowser();
        $page = $this->signedInBrowser($other['token'], ['REMOTE_ADDR' => '10.24.0.2']);
        $this->assertSame(200, $page->getStatusCode(), 'Perangkat kedua (sesi portal lain) tidak terdampak.');
    }
}
