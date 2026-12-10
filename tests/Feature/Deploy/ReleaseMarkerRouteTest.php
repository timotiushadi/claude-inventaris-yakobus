<?php

namespace Tests\Feature\Deploy;

use App\Http\Controllers\ReleaseMarkerController;
use App\Support\Deploy\ReleaseMarker;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Jalur D, checkpoint D.4a (G-362), R1-R4: rute `GET /up/release` menyajikan penanda rilis (nonce acak per deploy yang
 * ditulis `remote.sh prepare`). Berkas penanda SELALU berada di folder sementara yang disuntikkan lewat container,
 * tidak pernah di akar repo. Yang dijaga: jawaban persis penanda (tanpa baris baru), tidak boleh di-cache, tanpa sesi
 * dan cookie, dan isi berkas yang tidak sah TIDAK PERNAH dipantulkan.
 */
class ReleaseMarkerRouteTest extends TestCase
{
    private const MARKER = '0123456789abcdef0123456789abcdef';

    private string $directory = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'marker-'.bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($this->directory);

        parent::tearDown();
    }

    private function markerFile(): string
    {
        return $this->directory.DIRECTORY_SEPARATOR.'RELEASE_MARKER';
    }

    private function useMarkerFile(?string $content): void
    {
        if ($content !== null) {
            file_put_contents($this->markerFile(), $content);
        }

        $this->app->instance(ReleaseMarker::class, new ReleaseMarker($this->markerFile()));
    }

    public function test_r1_a_valid_marker_is_served_exactly_uncached_and_without_cookies(): void
    {
        $this->useMarkerFile(self::MARKER."\n");

        $response = $this->get('/up/release?nc=abc123');

        $response->assertOk();
        $this->assertSame(self::MARKER, $response->getContent(), 'badan persis penanda, tanpa baris baru');
        $this->assertStringStartsWith('text/plain', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertSame([], $response->headers->getCookies(), 'tanpa sesi: tidak ada Set-Cookie');
        $this->assertFalse($response->headers->has('Set-Cookie'));
    }

    public function test_r1b_a_marker_without_a_trailing_newline_is_served_too_and_the_query_string_is_ignored(): void
    {
        $this->useMarkerFile(self::MARKER);

        $this->get('/up/release')->assertOk()->assertSeeText(self::MARKER, false);
        $this->get('/up/release?nc=1&x=../../etc')->assertOk();
    }

    public function test_r2_a_missing_marker_file_is_a_404_without_cookies_and_never_cached(): void
    {
        $this->useMarkerFile(null);
        $this->assertFileDoesNotExist($this->markerFile());

        $response = $this->get('/up/release');

        $response->assertNotFound();
        $this->assertSame('', $response->getContent());
        $this->assertSame([], $response->headers->getCookies());
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidMarkerContents(): array
    {
        return [
            'jalur naik' => ['../x'],
            'enam puluh empat heksa' => [str_repeat('a', 64)],
            'tiga puluh tiga heksa' => [str_repeat('a', 33)],
            'tiga puluh satu heksa' => [str_repeat('a', 31)],
            'huruf besar' => [strtoupper(self::MARKER)],
            'jalur HOME' => ['/home/pengguna/apps/aset-staging'],
            'kosong' => [''],
            'hanya baris baru' => ["\n"],
            'dua baris baru' => [self::MARKER."\n\n"],
            'baris baru di awal' => ["\n".self::MARKER],
            'carriage return' => [self::MARKER."\r\n"],
            'tambahan di belakang' => [self::MARKER.' rahasia'],
            'dua baris' => [self::MARKER."\nbaris-kedua"],
            'bukan heksa' => [str_repeat('g', 32)],
            'sangat panjang' => [str_repeat('a', 5000)],
        ];
    }

    #[DataProvider('invalidMarkerContents')]
    public function test_r3_an_invalid_marker_file_is_a_404_and_its_content_is_never_reflected(string $content): void
    {
        $this->useMarkerFile($content);

        $response = $this->get('/up/release');

        $response->assertNotFound();
        $this->assertSame('', $response->getContent());

        foreach (array_filter([trim($content), substr(trim($content), 0, 12)], fn (string $part): bool => strlen($part) >= 3) as $part) {
            $response->assertDontSee($part, false);

            foreach ($response->headers->all() as $values) {
                foreach ($values as $value) {
                    $this->assertStringNotContainsString($part, (string) $value);
                }
            }
        }
    }

    public function test_r3b_a_marker_path_that_is_a_folder_is_not_served(): void
    {
        $this->app->instance(ReleaseMarker::class, new ReleaseMarker($this->directory));

        $this->get('/up/release')->assertNotFound();
    }

    public function test_r3c_a_marker_that_is_a_symbolic_link_is_not_served(): void
    {
        $target = $this->directory.DIRECTORY_SEPARATOR.'asli';
        file_put_contents($target, self::MARKER);

        if (@symlink($target, $this->markerFile()) === false) {
            $this->markTestSkipped('Tautan simbolik tidak dapat dibuat di lingkungan ini (Windows tanpa izin).');
        }

        $this->app->instance(ReleaseMarker::class, new ReleaseMarker($this->markerFile()));
        $this->get('/up/release')->assertNotFound();
    }

    public function test_r4_the_route_is_an_invokable_controller_outside_every_middleware_group(): void
    {
        $route = Route::getRoutes()->getByName('up.release');

        $this->assertNotNull($route);
        $this->assertSame('up/release', $route->uri());
        $this->assertSame(['GET', 'HEAD'], $route->methods());
        $this->assertSame(ReleaseMarkerController::class, $route->getActionName(), 'controller, bukan closure: route:cache harus jalan');
        $this->assertSame([], $route->gatherMiddleware(), 'tanpa grup web, sesi, atau middleware lain');
        $this->assertNotContains('web', $route->middleware());
    }

    public function test_r4b_the_default_marker_path_is_a_file_in_the_application_root_outside_public(): void
    {
        $path = (new ReleaseMarker)->path();

        $this->assertSame(base_path('RELEASE_MARKER'), $path);
        $this->assertStringNotContainsString(DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR, $path);
        $this->assertFileDoesNotExist($path, 'berkas penanda hanya lahir di server (remote.sh); tidak boleh ada di repo');
    }

    public function test_r4c_the_health_route_itself_stays_up(): void
    {
        $this->get('/up')->assertOk();
    }
}
