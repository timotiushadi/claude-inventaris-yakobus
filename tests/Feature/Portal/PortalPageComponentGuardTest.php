<?php

namespace Tests\Feature\Portal;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * K19 (checkpoint 6.9c, DA-6.9c-13): setiap komponen yang dirender `PortalInertia::render` punya berkas halaman di
 * `resources/js/portal/pages/`. Celah ini membuat SCR-H05 sempat tanpa halaman di 6.9b-2: server menjawab 200 dengan
 * komponen yang tidak dapat di-resolve klien, dan tidak ada test yang merah. Yang dipindai: literal `'portal/x'` di dalam
 * pemanggilan `PortalInertia::render(...)` dan konstanta `COMPONENT = 'portal/x'` pada kode `app/` (komentar dibuang).
 * Batas: komponen yang dirakit secara dinamis tidak tertangkap (dicatat; pemindai hanya membaca literal).
 */
class PortalPageComponentGuardTest extends TestCase
{
    /**
     * @return list<string> nama komponen (mis. `portal/entry`) yang disebut sumber ini
     */
    private function componentsIn(string $source): array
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

        $found = [];

        if (preg_match_all('/PortalInertia::render\s*\(([^;]*);/s', $code, $calls) > 0) {
            foreach ($calls[1] as $arguments) {
                preg_match_all('/[\'"](portal\/[a-z0-9-]+)[\'"]/', $arguments, $names);
                array_push($found, ...$names[1]);
            }
        }

        if (preg_match_all('/\bCOMPONENT\s*=\s*[\'"](portal\/[a-z0-9-]+)[\'"]/', $code, $constants) > 0) {
            array_push($found, ...$constants[1]);
        }

        return $found;
    }

    /**
     * @param  list<string>  $components
     * @return list<string> komponen yang berkas halamannya tidak ada
     */
    private function missingPages(array $components, string $pagesDir): array
    {
        $missing = [];

        foreach (array_unique($components) as $component) {
            $file = $pagesDir.'/'.$component.'.tsx';

            if (! is_file($file)) {
                $missing[] = $component;
            }
        }

        return $missing;
    }

    /**
     * @return list<string>
     */
    private function appComponents(): array
    {
        $found = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('app'), RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.php')) {
                array_push($found, ...$this->componentsIn((string) file_get_contents($file->getPathname())));
            }
        }

        return array_values(array_unique($found));
    }

    public function test_k19_the_scanner_finds_literals_and_flags_a_missing_page_on_a_fixture(): void
    {
        $fixture = <<<'PHP'
<?php
// PortalInertia::render($request, 'portal/di-komentar', []);
final class Fixture
{
    public const COMPONENT = 'portal/konstanta';

    public function __invoke($request)
    {
        $path = 'portal/masuk';

        return PortalInertia::render($request, 'portal/tidak-ada', Payload::for(Visit::fromRequest($request)));
    }
}
PHP;

        $found = $this->componentsIn($fixture);
        sort($found);

        $this->assertSame(['portal/konstanta', 'portal/tidak-ada'], $found);
        $this->assertSame(
            ['portal/konstanta', 'portal/tidak-ada'],
            $this->missingPages($found, resource_path('js/portal/pages')),
            'Kontrol positif: komponen tanpa berkas halaman harus tertangkap.',
        );
    }

    public function test_k19_every_component_rendered_through_portal_inertia_has_a_client_page(): void
    {
        $components = $this->appComponents();

        $this->assertGreaterThanOrEqual(8, count($components), 'Pemindai tidak boleh lulus kosong.');
        $this->assertContains('portal/proposal', $components);
        $this->assertContains('portal/error', $components);
        $this->assertSame([], $this->missingPages($components, resource_path('js/portal/pages')));
    }
}
