<?php

namespace Tests\Feature\Portal;

use App\Enums\WorkSessionEventType;
use App\Support\Portal\PortalInertia;
use App\Support\WorkSessions\WorkSessionManager;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Monolog\LogRecord;
use ReflectionClass;
use Tests\Concerns\BuildsPortalWorld;
use Tests\Concerns\CapturesLogRecords;
use Tests\Support\WorkSessionManagerProbe;
use Tests\TestCase;

/**
 * Kebocoran rahasia Portal Vendor (checkpoint 6.7b, katalog I1-I5; ADR-0013 butir 4, 11): rahasia token, token utuh, dan sidik
 * tidak boleh muncul di log, jejak pengecualian, cache, halaman, maupun daftar flash. `zend.exception_ignore_args` dipaksa 0
 * (CI memakai On; tanpa itu pemeriksaan jejak lulus palsu).
 */
class PortalSecretLeakTest extends TestCase
{
    use BuildsPortalWorld, CapturesLogRecords, RefreshDatabase;

    private string|false $previousIgnoreArgs = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->previousIgnoreArgs = ini_set('zend.exception_ignore_args', '0');
        $this->setUpPurchaseOrders();
        config(['app.debug' => false]);
        $this->registerPortalProbeRoutes();
    }

    protected function tearDown(): void
    {
        ini_set('zend.exception_ignore_args', (string) $this->previousIgnoreArgs);
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    /**
     * @return array{secret: string, token: string, hash: string}
     */
    private function secrets(array $world): array
    {
        return [
            'secret' => explode('.', $world['token'], 2)[1],
            'token' => $world['token'],
            'hash' => (string) DB::table('work_sessions')->where('id', $world['session']->id)->value('token_hash'),
        ];
    }

    /**
     * @param  list<LogRecord>  $records
     */
    private function dump(array $records): string
    {
        $out = '';

        foreach ($records as $record) {
            $out .= $record->message.json_encode($record->context, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);

            if (($record->context['exception'] ?? null) instanceof \Throwable) {
                $e = $record->context['exception'];
                $out .= $e->getMessage();

                // Hanya bingkai milik aplikasi/kerangka; bingkai penguji (tests/, phpunit, pest) memegang token karena test
                // sendiri yang memanggil `exchange($token)`, bukan kebocoran aplikasi.
                foreach ($e->getTrace() as $frame) {
                    $file = str_replace('\\', '/', (string) ($frame['file'] ?? ''));

                    if (str_contains($file, '/tests/') || str_contains($file, '/phpunit/') || str_contains($file, '/pestphp/') || str_contains($file, '/pest/')) {
                        continue;
                    }

                    $out .= ($frame['class'] ?? '').($frame['function'] ?? '').json_encode($frame['args'] ?? [], JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
                }
            }
        }

        return $out;
    }

    /**
     * I1/I2. Semua jalur (gagal, sukses, 429, galat tulis, 500): tidak satu pun catatan log maupun jejak pengecualian memuat
     * rahasia, token utuh, atau sidik (12 karakter awal rahasia cukup sebagai penanda).
     */
    public function test_i1_i2_no_log_record_or_exception_trace_contains_the_secret_token_or_hash(): void
    {
        $handler = $this->captureLogRecords();
        $w = $this->liveSession();
        $s = $this->secrets($w);

        $this->exchange('sy.'.$s['secret']);
        $this->exchange('SY.'.substr($s['secret'], 0, 47).'x', [], ['REMOTE_ADDR' => '10.40.0.2']);
        $this->resetBrowser();
        $this->exchange($w['token'], [], ['REMOTE_ADDR' => '10.40.0.3']);

        for ($i = 0; $i < 11; $i++) {
            $this->exchange($w['token'], [], ['REMOTE_ADDR' => '10.40.0.4']);
        }

        // Galat saat menulis event masuk (500) dengan penulis sungguhan di bawah penjaga.
        $this->resetBrowser();
        $probe = new WorkSessionManagerProbe;
        $probe->failOn = WorkSessionEventType::SignedIn;
        $this->app->instance(WorkSessionManager::class, $probe);
        $fresh = $this->liveSession();
        $freshSecrets = $this->secrets($fresh);
        $this->assertSame(500, $this->exchange($fresh['token'], [], ['REMOTE_ADDR' => '10.40.0.5'])->getStatusCode());

        $log = $this->dump($handler->getRecords());
        $this->assertNotSame('', $log);
        $this->assertStringContainsString('Kegagalan buatan', $log, 'Kontrol positif: galat 500 memang tercatat.');

        foreach ([$s, $freshSecrets] as $set) {
            $this->assertStringNotContainsString(substr($set['secret'], 0, 12), $log);
            $this->assertStringNotContainsString($set['token'], $log);
            $this->assertStringNotContainsString($set['hash'], $log);
        }
    }

    /**
     * I3. Isi cache (batas laju) tidak memuat rahasia, sidik, maupun IP mentah.
     */
    public function test_i3_the_cache_store_holds_neither_the_secret_nor_the_raw_ip(): void
    {
        $w = $this->liveSession();
        $s = $this->secrets($w);

        $this->exchange($w['token'], ['X-Forwarded-For' => '55.55.55.55'], ['REMOTE_ADDR' => '10.41.0.7']);
        $this->exchange('sy.'.$s['secret'], [], ['REMOTE_ADDR' => '10.41.0.8']);

        $store = Cache::store()->getStore();
        $storage = (new ReflectionClass($store))->getProperty('storage')->getValue($store);
        $dump = json_encode($storage);

        $this->assertNotSame('[]', $dump, 'Kontrol positif: limiter menulis ke cache.');
        foreach (['10.41.0.7', '10.41.0.8', '55.55.55.55', substr($s['secret'], 0, 12), $s['hash']] as $needle) {
            $this->assertStringNotContainsString($needle, $dump);
        }
    }

    /**
     * I4. Prop H01, JSON halaman, dan HTML tidak memuat rahasia maupun sidik.
     */
    public function test_i4_the_entry_page_never_exposes_the_secret_or_the_hash(): void
    {
        $w = $this->liveSession();
        $s = $this->secrets($w);

        $html = $this->signedInBrowser($w['token']);
        $json = $this->browseGet('/portal', ['X-Inertia' => 'true', 'X-Inertia-Version' => PortalInertia::version()]);

        $this->assertSame('true', $json->headers->get('X-Inertia'));

        foreach ([(string) $html->getContent(), (string) $json->getContent()] as $body) {
            $this->assertStringNotContainsString(substr($s['secret'], 0, 12), $body);
            $this->assertStringNotContainsString($s['hash'], $body);
        }
    }

    /**
     * I5. `token` ada di daftar `dontFlash` penangan pengecualian.
     */
    public function test_i5_the_token_field_is_never_flashed(): void
    {
        $handler = app(ExceptionHandler::class);
        $property = (new ReflectionClass($handler))->getProperty('dontFlash');

        $this->assertContains('token', $property->getValue($handler));
    }
}
