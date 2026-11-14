<?php

namespace Tests\Feature\Portal;

use App\Exceptions\VendorWorkException;
use App\Http\Middleware\Portal\RequirePortalJson;
use App\Http\Middleware\Portal\ValidatePortalSession;
use App\Support\Portal\PortalEndedVariant;
use App\Support\Portal\PortalJsonError;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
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
            // 6.8b (DA-6.8b-7): validasi manual PHP murni, tanpa mesin validasi framework; berkas disajikan lewat penyaji,
            // tidak pernah URL; tidak ada antrean.
            'FormRequest' => '/\bFormRequest\b/',
            'ValidationException::' => '/\bValidationException::/',
            'new ValidationException' => '/new\s+ValidationException\b/',
            'Validator::' => '/\bValidator::/',
            'dispatch(' => '/(?<![\w$>:])dispatch(?:Sync|Now)?\s*\(/',
            'Bus::' => '/\bBus::/',
            'temporaryUrl(' => '/temporaryUrl\s*\(/',
            'Storage::url(' => '/\bStorage::url\s*\(/',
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
class A extends FormRequest {}
throw ValidationException::withMessages([]);
throw new ValidationException($v);
Validator::make([], []);
dispatch(new Job);
Bus::dispatch(new Job);
$disk->temporaryUrl('a', now());
Storage::url('a');
// auth() di komentar tidak dihitung
PHP;
        $this->assertEqualsCanonicalizing(array_keys($this->forbiddenServerPatterns()), $this->serverHits($fixture), 'Kontrol positif: pemindai harus menemukan SETIAP pola terlarang di fixture.');
        $this->assertSame([], $this->serverHits("<?php\n// auth()->user() hanya komentar\n\$request->session()->token();\nconfig('app.debug');\n"), 'Pemanggilan sah bukan temuan.');

        $scanned = array_merge(
            $this->filesUnder('app/Http/Middleware/Portal', '.php'),
            $this->filesUnder('app/Http/Controllers/Portal', '.php'),
            $this->filesUnder('app/Support/Portal', '.php'),
            $this->filesUnder('app/Support/VendorWork', '.php'),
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

        $scanned = 0;

        foreach ($client as $path => $source) {
            // Berkas test memuat fixture pola terlarang untuk kontrol positif vitest (seperti H8); kode produksi tetap dipindai.
            if (str_ends_with($path, '.test.ts') || str_ends_with($path, '.test.tsx')) {
                continue;
            }

            $scanned++;
            $this->assertStringNotContainsString('dangerouslySetInnerHTML', $source, "{$path} memakai dangerouslySetInnerHTML");
        }

        $this->assertGreaterThan(10, $scanned);
    }

    /**
     * Klien memetakan SETIAP alasan dan kode galat isian server ke teks lewat cabang `t('reason.x')` / `t('field_error.x')`
     * literal (H8 hanya memindai literal), dan setiap alasan konflik ada di STALE_REASONS (muat ulang tampilan).
     */
    public function test_h9_client_reason_tables_cover_every_server_reason(): void
    {
        $missing = fn (string $source, string $prefix, array $codes): array => array_values(array_filter(
            $codes,
            fn (string $code): bool => preg_match('/\bt\(\s*[\'"]'.preg_quote($prefix.'.'.$code, '/').'[\'"]/', $source) !== 1,
        ));
        $stale = fn (string $source): array => preg_match('/STALE_REASONS[^\[]*new Set\(\[(.*?)\]\)/s', $source, $block) === 1
            ? (preg_match_all('/\'([a-z_]+)\'/', $block[1], $found) ? $found[1] : [])
            : [];

        $this->assertSame(['b'], $missing("t('reason.a')", 'reason', ['a', 'b']), 'Kontrol positif: cabang yang hilang terdeteksi.');
        $this->assertSame(['x'], $stale("const STALE_REASONS = new Set(['x']);"), 'Kontrol positif: pembaca STALE_REASONS.');

        $messages = (string) file_get_contents(resource_path('js/portal/portal-messages.ts'));
        $this->assertSame([], $missing($messages, 'reason', PortalJsonError::reasons()));
        $this->assertSame([], $missing($messages, 'field_error', PortalJsonError::fieldErrors()));

        $actions = (string) file_get_contents(resource_path('js/portal/use-portal-action.ts'));
        $this->assertEqualsCanonicalizing(VendorWorkException::CONFLICT_REASONS, $stale($actions));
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
     * Parameter fungsi bernama `*hash*` / `*token*` / `*secret*` yang tidak ber-`#[SensitiveParameter]`. Dibaca dari token PHP
     * (bukan regex): tahan terhadap kurung bersarang (atribut berargumen, nilai bawaan `new X()`, larik bawaan).
     *
     * @return list<string>
     */
    private function unprotectedSecretParameters(string $source): array
    {
        $tokens = array_values(array_filter(
            token_get_all($source),
            fn ($token): bool => ! (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)),
        ));
        $hits = [];
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            if (! is_array($tokens[$i]) || ! in_array($tokens[$i][0], [T_FUNCTION, T_FN], true)) {
                continue;
            }

            $j = $i + 1;

            if (($tokens[$j] ?? null) === '&') {
                $j++;
            }

            if (is_array($tokens[$j] ?? null) && $tokens[$j][0] === T_STRING) {
                $j++;
            }

            if (($tokens[$j] ?? null) !== '(') {
                continue;
            }

            $depth = 0;
            $segment = [];
            $segments = [];

            for ($k = $j; $k < $count; $k++) {
                $token = $tokens[$k];
                $isOpen = $token === '(' || $token === '[' || (is_array($token) && $token[0] === T_ATTRIBUTE);
                $isClose = $token === ')' || $token === ']';

                if ($isOpen) {
                    $depth++;

                    if ($depth > 1 || $k > $j) {
                        $segment[] = [$token, $depth];
                    }

                    continue;
                }

                if ($isClose) {
                    $depth--;

                    if ($depth === 0) {
                        $segments[] = $segment;

                        break;
                    }

                    $segment[] = [$token, $depth + 1];

                    continue;
                }

                if ($token === ',' && $depth === 1) {
                    $segments[] = $segment;
                    $segment = [];

                    continue;
                }

                $segment[] = [$token, $depth];
            }

            foreach ($segments as $parts) {
                $protected = false;
                $name = null;

                foreach ($parts as [$token, $level]) {
                    if (is_array($token) && in_array($token[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true) && str_ends_with($token[1], 'SensitiveParameter')) {
                        $protected = true;
                    }

                    if ($name === null && $level === 1 && is_array($token) && $token[0] === T_VARIABLE) {
                        $name = ltrim($token[1], '$');
                    }
                }

                if ($name !== null && ! $protected && preg_match('/hash|token|secret/i', $name) === 1) {
                    $hits[] = $name;
                }
            }
        }

        return $hits;
    }

    /**
     * K13. Setiap parameter bernama `*hash*`/`*token*`/`*secret*` di kode portal (semua direktori Portal di `app`),
     * `app/Support/VendorWork`, dan `app/Support/WorkSessions` wajib `#[SensitiveParameter]`, supaya sidik/token tidak muncul di
     * jejak pengecualian.
     */
    public function test_k13_secret_named_parameters_are_marked_sensitive(): void
    {
        $this->assertSame(['presentedHash'], $this->unprotectedSecretParameters('<?php function a(string $presentedHash, int $now) {}'), 'Kontrol positif.');
        $this->assertSame(['tokenHash'], $this->unprotectedSecretParameters('<?php $f = fn (string $x, string $tokenHash) => 1;'));
        $this->assertSame(['secret'], $this->unprotectedSecretParameters('<?php class A { public function __construct(public string $secret) {} }'));
        $this->assertSame([], $this->unprotectedSecretParameters('<?php function a(#[SensitiveParameter] string $presentedHash, #[\SensitiveParameter] string $x_token) {}'));

        // Kurung bersarang: atribut berargumen dan nilai bawaan yang memuat kurung/larik tidak boleh menyembunyikan temuan.
        $this->assertSame(['token'], $this->unprotectedSecretParameters("<?php function a(#[Foo('x')] string \$token, int \$n = 1) {}"));
        $this->assertSame(['tokenHash'], $this->unprotectedSecretParameters('<?php function a(X $c = new X(), array $o = [1, 2], string $tokenHash = "") {}'));
        $this->assertSame([], $this->unprotectedSecretParameters("<?php function a(#[SensitiveParameter] #[Foo('x')] string \$token, X \$c = new X(1, 2)) {}"));
        $this->assertSame([], $this->unprotectedSecretParameters('<?php function a(X $c = new X(), string $plain = "") { return $tokenHash; }'), 'Variabel di badan bukan parameter.');
        $this->assertSame([], $this->unprotectedSecretParameters("<?php function a(#[SensitiveParameter, Foo('a', 'b')] string \$secret, array \$o = [1, 2]) {}"), 'Koma di dalam atribut bukan pemisah parameter.');

        $scanned = array_filter(
            $this->filesUnder('app', '.php'),
            fn (string $source, string $path): bool => str_contains($path, '/Portal/')
                || str_starts_with($path, 'app/Support/VendorWork/')
                || str_starts_with($path, 'app/Support/WorkSessions/'),
            ARRAY_FILTER_USE_BOTH,
        );
        $this->assertGreaterThan(15, count($scanned));

        foreach ($scanned as $path => $source) {
            $this->assertSame([], $this->unprotectedSecretParameters($source), "{$path} memuat parameter rahasia tanpa #[SensitiveParameter]");
        }
    }

    /**
     * Masalah struktural satu rute portal: tanpa validasi sesi, tanpa batas laju (`portal-page` / `portal-photo`), atau rute tulis
     * tanpa `portal.json`.
     *
     * @return list<string>
     */
    private function portalRouteProblems(RoutingRoute $route): array
    {
        $stack = app('router')->gatherRouteMiddleware($route);
        $problems = [];

        if (! in_array(ValidatePortalSession::class, $stack, true)) {
            $problems[] = 'tanpa validasi sesi';
        }

        if (! in_array(ThrottleRequests::class.':portal-page', $stack, true) && ! in_array(ThrottleRequests::class.':portal-photo', $stack, true)) {
            $problems[] = 'tanpa batas laju';
        }

        if (in_array('POST', $route->methods(), true) && ! in_array(RequirePortalJson::class, $stack, true)) {
            $problems[] = 'POST tanpa portal.json';
        }

        return $problems;
    }

    /**
     * K12. Setiap rute `portal/*` selain `portal/masuk` dan `portal/berakhir/*` berada di grup `portal.session` (validasi sesi),
     * punya batas laju, dan setiap POST memakai `portal.json`. Kontrol positif: rute uji tanpa batas laju dan POST tanpa JSON tertangkap.
     */
    public function test_k12_every_session_route_has_validation_a_throttle_and_json_for_writes(): void
    {
        app(Kernel::class);
        Route::middleware('portal.session')->group(function (): void {
            Route::get('portal/_t/tanpa-batas', fn () => 'x');
            Route::post('portal/_t/tanpa-json', fn () => 'x')->middleware('throttle:portal-page');
        });

        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn (RoutingRoute $r): bool => str_starts_with($r->uri(), 'portal'));
        $byUri = $routes->keyBy(fn (RoutingRoute $r): string => $r->methods()[0].' '.$r->uri());

        $this->assertSame(['tanpa batas laju'], $this->portalRouteProblems($byUri['GET portal/_t/tanpa-batas']), 'Kontrol positif 1.');
        $this->assertSame(['POST tanpa portal.json'], $this->portalRouteProblems($byUri['POST portal/_t/tanpa-json']), 'Kontrol positif 2.');

        $checked = 0;

        foreach ($routes as $route) {
            if (in_array($route->uri(), ['portal/masuk', 'portal/berakhir/{variant}'], true) || str_contains($route->uri(), '_t/')) {
                continue;
            }

            $checked++;
            $this->assertSame([], $this->portalRouteProblems($route), $route->methods()[0].' '.$route->uri());
        }

        $this->assertSame(11, $checked);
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
