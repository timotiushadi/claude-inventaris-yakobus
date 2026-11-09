<?php

namespace Tests\Feature\Portal;

use App\Support\Portal\PortalEndedVariant;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Penjaga statis Portal Vendor (checkpoint 6.7b, katalog K1-K4; ADR-0013 butir 2, 9, 12 dan 14).
 * Tiap penjaga disertai fixture kontrol positif: bila pemindai rusak dan tidak menemukan apa pun,
 * kontrol itu yang merah, bukan penjaga yang diam-diam lulus.
 */
class PortalStaticGuardTest extends TestCase
{
    /**
     * Pola terlarang di kode portal sisi server. `session(`, `auth(`, dan `inertia(` hanya
     * dilarang sebagai pemanggilan fungsi bantu (`$request->session()` adalah jalur sah).
     *
     * @return array<string, string> nama => regex
     */
    private function forbiddenServerPatterns(): array
    {
        return [
            'runWithout(' => '/runWithout\s*\(/',
            'withoutGlobalScope' => '/withoutGlobalScope/',
            'auth(' => '/(?<![\w$>:])auth\s*\(/',
            'Auth::' => '/\bAuth::/',
            '->user(' => '/->user\s*\(/',
            'session(' => '/(?<![\w$>:])session\s*\(/',
            'csrf_token(' => '/csrf_token\s*\(/',
            'Inertia::' => '/\bInertia::/',
            'inertia(' => '/(?<![\w$>:])inertia\s*\(/',
            'config([' => '/(?<![\w$>:])config\s*\(\s*\[/',
            'DB::table(' => '/DB::table\s*\(/',
            'ErrorPageContext' => '/ErrorPageContext/',
            'trustProxies' => '/trustProxies/',
            'Cookie::' => '/\bCookie::/',
            'cookie(' => '/(?<![\w$>:])cookie\s*\(/',
            "app('session" => '/app\s*\(\s*[\'"]session/',
            "app('auth" => '/app\s*\(\s*[\'"]auth/',
            'Session::' => '/\bSession::/',
            'back(' => '/(?<![\w$>:])back\s*\(/',
            'url()->previous' => '/url\s*\(\s*\)\s*->\s*previous/',
            'old(' => '/(?<![\w$>:])old\s*\(/',
            'validate(' => '/(?<![\w$>:])validate\s*\(|->validate\s*\(/',
        ];
    }

    /**
     * Kode PHP tanpa komentar (token_get_all), supaya catatan penjelasan boleh menyebut kata
     * terlarang.
     */
    private function stripPhpComments(string $source): string
    {
        $code = '';

        foreach (token_get_all($source) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }

                $code .= $token[1];
            } else {
                $code .= $token;
            }
        }

        return $code;
    }

    /**
     * @return list<string> nama pola yang ditemukan
     */
    private function serverHits(string $source): array
    {
        $code = $this->stripPhpComments($source);
        $hits = [];

        foreach ($this->forbiddenServerPatterns() as $name => $pattern) {
            if (preg_match($pattern, $code) === 1) {
                $hits[] = $name;
            }
        }

        return $hits;
    }

    /**
     * @return array<string, string> jalur relatif => isi
     */
    private function filesUnder(string $relativeDir, string $extension): array
    {
        $root = base_path($relativeDir);
        $files = [];

        if (! is_dir($root)) {
            return $files;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), $extension)) {
                $files[str_replace('\\', '/', substr($file->getPathname(), strlen(base_path()) + 1))] = (string) file_get_contents($file->getPathname());
            }
        }

        return $files;
    }

    /**
     * K1. Kode portal tidak memuat pola terlarang. Kontrol positif: pemindai menandai fixture.
     */
    public function test_k1_portal_server_code_contains_no_forbidden_construct(): void
    {
        // Fixture memuat SETIAP pola terlarang; temuan harus PERSIS seluruh daftar (kontrol positif per pola).
        $fixture = <<<'PHP'
<?php
$a = auth()->user();
\Auth::id();
session('x');
csrf_token();
Inertia::render('a');
inertia('a');
config(['a' => 1]);
DB::table('t');
TenantContext::runWithout(fn () => 1);
Model::withoutGlobalScope(X::class);
new ErrorPageContext;
$middleware->trustProxies(at: '*');
Cookie::queue('a', 'b');
cookie('a');
app('session')->get('a');
app('auth')->id();
Session::get('a');
return back();
$p = url()->previous();
$o = old('a');
$request->validate([]);
// auth() di komentar tidak dihitung
PHP;
        $this->assertEqualsCanonicalizing(array_keys($this->forbiddenServerPatterns()), $this->serverHits($fixture), 'Kontrol positif: pemindai harus menemukan SETIAP pola terlarang di fixture.');
        $this->assertSame([], $this->serverHits("<?php\n// auth()->user() hanya komentar\n\$request->session()->token();\nconfig('app.debug');\n"), 'Pemanggilan sah bukan temuan.');

        $scanned = array_merge(
            $this->filesUnder('app/Http/Middleware/Portal', '.php'),
            $this->filesUnder('app/Http/Controllers/Portal', '.php'),
            $this->filesUnder('app/Support/Portal', '.php'),
        );
        $this->assertNotEmpty($scanned);

        foreach ($scanned as $path => $source) {
            $this->assertSame([], $this->serverHits($source), "{$path} memuat konstruksi terlarang");
        }
    }

    /**
     * Pola terlarang pada root view dan klien portal.
     *
     * @return list<string>
     */
    private function viewHits(string $source): array
    {
        $source = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $source);
        $hits = [];

        foreach (['@csrf', 'csrf_token', '@auth', 'resources/js/app.tsx'] as $needle) {
            if (str_contains($source, $needle)) {
                $hits[] = $needle;
            }
        }

        if (preg_match('/(?<![\w$>:])session\s*\(/', $source) === 1) {
            $hits[] = 'session(';
        }

        // <script> yang bisa dieksekusi tanpa src (sisipan) dilarang; data JSON dibolehkan.
        if (preg_match('/<script\b(?![^>]*\bsrc=)(?![^>]*application\/json)[^>]*>/i', $source) === 1) {
            $hits[] = '<script> sisipan';
        }

        return $hits;
    }

    /**
     * K2. Root view portal bersih; klien portal tanpa dangerouslySetInnerHTML.
     */
    public function test_k2_portal_views_and_client_are_clean(): void
    {
        $fixture = "@csrf {{ csrf_token() }} @auth <script>alert(1)</script> {{-- @csrf di komentar --}} <script src=\"/a.js\"></script> <script type=\"application/json\">{}</script> session('x')";
        $this->assertEqualsCanonicalizing(
            ['@csrf', 'csrf_token', '@auth', 'session(', '<script> sisipan'],
            $this->viewHits($fixture),
            'Kontrol positif: pemindai view harus menemukan temuan di fixture.',
        );

        $views = ['resources/views/portal.blade.php' => (string) file_get_contents(resource_path('views/portal.blade.php'))]
            + $this->filesUnder('resources/views/portal', '.blade.php');
        $this->assertGreaterThanOrEqual(2, count($views));

        foreach ($views as $path => $source) {
            $this->assertSame([], $this->viewHits($source), "{$path} memuat konstruksi terlarang");
        }

        $client = array_merge($this->filesUnder('resources/js/portal', '.ts'), $this->filesUnder('resources/js/portal', '.tsx'));
        $this->assertNotEmpty($client);

        foreach ($client as $path => $source) {
            $this->assertStringNotContainsString('dangerouslySetInnerHTML', $source, "{$path} memakai dangerouslySetInnerHTML");
        }
    }

    /**
     * @return list<string> temuan struktural pada isi routes/portal.php
     */
    private function routeFileHits(string $source): array
    {
        $code = $this->stripPhpComments($source);
        $hits = [];

        if (preg_match('/[\'"]web[\'"]/', $code) === 1) {
            $hits[] = 'grup web';
        }

        // Setiap grup rute harus dibuka dengan salah satu dari dua grup portal.
        preg_match_all('/Route::middleware\((.*?)\)\s*->group\(/s', $code, $groups, PREG_OFFSET_CAPTURE);
        $firstGroupAt = $groups[0][0][1] ?? PHP_INT_MAX;

        foreach ($groups[1] as [$argument]) {
            if (preg_match('/^\s*\[?\s*[\'"]portal\.(bare|session)[\'"]\s*\]?\s*$/', $argument) !== 1) {
                $hits[] = 'grup bukan portal: '.trim($argument);
            }
        }

        // Tidak ada definisi rute di luar grup.
        preg_match_all('/Route::(get|post|put|patch|delete|options|any|match|resource|apiResource|fallback|redirect|view)\s*\(/', $code, $routes, PREG_OFFSET_CAPTURE);

        foreach ($routes[0] as [, $offset]) {
            if ($offset < $firstGroupAt) {
                $hits[] = 'rute di luar grup portal';
            }
        }

        if (preg_match('/Route::(prefix|name|domain|controller|group)\s*\(/', $code) === 1) {
            $hits[] = 'pembuka grup selain Route::middleware';
        }

        return $hits;
    }

    /**
     * K3. `routes/portal.php` hanya berisi grup `portal.bare` / `portal.session` dan tidak
     * menyebut grup web.
     */
    public function test_k3_the_portal_route_file_only_uses_the_two_portal_groups(): void
    {
        $this->assertNotSame([], $this->routeFileHits("<?php\nRoute::get('portal/x', fn () => 1);\nRoute::middleware('web')->group(function () {});\n"), 'Kontrol positif: rute di luar grup + grup web.');
        $this->assertNotSame([], $this->routeFileHits("<?php\nRoute::middleware(['web', 'portal.bare'])->group(function () {});\n"));
        $this->assertSame([], $this->routeFileHits("<?php\n// 'web' hanya komentar\nRoute::middleware('portal.bare')->group(function () { Route::get('portal/x', fn () => 1); });\nRoute::middleware(['portal.session'])->group(function () {});\n"));

        $source = (string) file_get_contents(base_path('routes/portal.php'));
        $this->assertStringContainsString("Route::middleware('portal.bare')", $source);
        $this->assertSame([], $this->routeFileHits($source));
    }

    /**
     * K6. Tidak ada kode aplikasi di luar portal yang merender halaman `portal/...` lewat `Inertia::render` (halaman portal
     * hanya lewat `PortalInertia`, tanpa prop bersama aplikasi).
     */
    public function test_k6_application_code_never_renders_portal_pages_through_inertia(): void
    {
        $pattern = '/Inertia::render\(\s*[\'"]portal\//';
        $this->assertSame(1, preg_match($pattern, "return Inertia::render('portal/entry', []);"), 'Kontrol positif.');

        $files = $this->filesUnder('app', '.php');
        $this->assertNotEmpty($files);

        foreach ($files as $path => $source) {
            if (str_contains($path, '/Portal/')) {
                continue;
            }

            $this->assertSame(0, preg_match($pattern, $this->stripPhpComments($source)), "{$path} merender halaman portal lewat Inertia::render");
        }
    }

    /**
     * H8. Setiap kunci teks yang dipakai klien/Blade portal ada di `lang/id/portal.php`; `ui.php` tidak memuat kunci portal;
     * tiap varian H07 dan tiap kode galat punya judul dan isi.
     */
    public function test_h8_every_portal_text_key_exists_and_ui_has_no_portal_keys(): void
    {
        $portal = require lang_path('id/portal.php');
        $has = function (string $key) use ($portal): bool {
            $node = $portal;

            foreach (explode('.', $key) as $segment) {
                if (! is_array($node) || ! array_key_exists($segment, $node)) {
                    return false;
                }

                $node = $node[$segment];
            }

            return is_string($node);
        };

        $this->assertTrue($has('entry.enter'));
        $this->assertFalse($has('entry.tidak_ada'), 'Kontrol positif pemeriksa kunci.');

        $sources = array_merge(
            $this->filesUnder('resources/js/portal', '.tsx'),
            $this->filesUnder('resources/js/portal', '.ts'),
            $this->filesUnder('resources/views/portal', '.blade.php'),
            ['resources/views/portal.blade.php' => (string) file_get_contents(resource_path('views/portal.blade.php'))],
        );
        $used = 0;

        foreach ($sources as $path => $source) {
            if (str_ends_with($path, '.test.ts') || str_ends_with($path, '.test.tsx')) {
                continue;
            }

            preg_match_all('/\bt\(\s*[\'"]([a-z0-9_.]+)[\'"]/', $source, $statics);
            preg_match_all('/__\(\s*[\'"]portal\.([a-z0-9_.]+)[\'"]/', $source, $blade);

            foreach ([...$statics[1], ...$blade[1]] as $key) {
                $used++;
                $this->assertTrue($has($key), "{$path} memakai kunci teks portal yang tidak ada: {$key}");
            }
        }

        $this->assertGreaterThan(4, $used);

        foreach (PortalEndedVariant::cases() as $variant) {
            $this->assertTrue($has('ended.'.$variant->langKey().'.title'), $variant->value);
            $this->assertTrue($has('ended.'.$variant->langKey().'.body'), $variant->value);
        }

        foreach ([400, 403, 404, 405, 413, 419, 429, 500, 503] as $status) {
            $this->assertTrue($has("error.{$status}.title") && $has("error.{$status}.body"), (string) $status);
        }

        $ui = require lang_path('id/ui.php');
        foreach (['portal', 'ended', 'sign_in', 'entry'] as $group) {
            $this->assertArrayNotHasKey($group, $ui);
        }
    }

    /**
     * K4. `bootstrap/app.php` tidak memasang `trustProxies` berbintang: topologi produksi tanpa
     * proxy, kunci limiter memakai IP klien sungguhan (ADR-0013 butir 10, DA-13-5). Salinan lokal
     * pemilik yang sedang memasang perubahan tunnel sementara akan memerah di sini, memang itulah
     * tujuannya: perubahan itu tidak boleh ikut commit.
     */
    public function test_k4_bootstrap_does_not_trust_every_proxy(): void
    {
        $pattern = '/trustProxies\s*\([^)]*[\'"]\*[\'"]/';

        $this->assertSame(1, preg_match($pattern, "\$middleware->trustProxies(at: '*');"), 'Kontrol positif.');
        $this->assertSame(1, preg_match($pattern, "\$middleware->trustProxies('*');"));
        $this->assertSame(0, preg_match($pattern, "\$middleware->trustProxies(at: ['10.0.0.1']);"));

        $this->assertSame(0, preg_match($pattern, (string) file_get_contents(base_path('bootstrap/app.php'))));
    }
}
