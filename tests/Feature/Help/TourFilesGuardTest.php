<?php

namespace Tests\Feature\Help;

use App\Support\Help\TourCatalog;
use App\Support\Help\TourSchema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Penjaga statis berkas tur panduan (jalur H, ADR-0014, checkpoint H.1):
 * G1 (skema berkas sungguhan), G2 (kontrol positif validator lewat fixture
 * cacat), G4 (kunci `capability` di setiap langkah, tanpa `roles`), G6
 * (kunci struktur dan lang cocok dua arah). Kerusakan berkas tur harus merah
 * di CI, bukan merusak halaman di produksi (katalog melewati berkas rusak).
 */
class TourFilesGuardTest extends TestCase
{
    private function realCatalog(): TourCatalog
    {
        return new TourCatalog;
    }

    /**
     * @return array{structure: array<string, mixed>, texts: array<string, mixed>}
     */
    private function base(): array
    {
        return require base_path('tests/Fixtures/Tours/base.php');
    }

    /**
     * Kunci teks yang dibutuhkan struktur lawan yang ada di berkas teks, dihitung
     * tersendiri (bukan lewat TourSchema) supaya G6 tidak ikut buta bila validator rusak.
     *
     * @param  array<string, mixed>  $structure
     * @param  array<string, mixed>  $texts
     * @return array{missing: list<string>, orphan: list<string>}
     */
    private function keyDiff(array $structure, array $texts): array
    {
        $needed = ['title'];

        foreach ($structure['steps'] as $step) {
            $needed[] = "steps.{$step['id']}.title";
            $needed[] = "steps.{$step['id']}.body";
        }

        $present = [];
        $walk = function (array $bag, string $prefix) use (&$walk, &$present): void {
            foreach ($bag as $key => $value) {
                if (is_array($value)) {
                    $walk($value, $prefix.$key.'.');
                } else {
                    $present[$prefix.$key] = $value;
                }
            }
        };

        $walk($texts, '');

        return [
            'missing' => array_values(array_diff($needed, array_keys($present))),
            'orphan' => array_values(array_diff(array_keys($present), $needed)),
        ];
    }

    /**
     * Pelanggaran G4 pada satu struktur: langkah tanpa kunci `capability`, atau `roles` di tur/langkah.
     *
     * @param  array<string, mixed>  $structure
     * @return list<string>
     */
    private function g4Violations(array $structure): array
    {
        $violations = [];

        if (array_key_exists('roles', $structure)) {
            $violations[] = 'tur memakai roles';
        }

        foreach ($structure['steps'] as $step) {
            if (! array_key_exists('capability', $step)) {
                $violations[] = "{$step['id']} tanpa kunci capability";
            }

            if (array_key_exists('roles', $step)) {
                $violations[] = "{$step['id']} memakai roles";
            }
        }

        return $violations;
    }

    /**
     * Isi semua `.tsx` produksi di resources/js (tanpa test, tests/, dan folder bangkitan Wayfinder).
     *
     * @return array<string, string> jalur relatif => isi
     */
    private function productionTsx(): array
    {
        $root = resource_path('js');
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            $relative = ltrim(substr($path, strlen(str_replace('\\', '/', $root))), '/');

            if (! str_ends_with($path, '.tsx') || str_ends_with($path, '.test.tsx')) {
                continue;
            }

            if (preg_match('#^(tests|actions|routes|wayfinder)/#', $relative) === 1) {
                continue;
            }

            $files[$relative] = (string) file_get_contents($path);
        }

        return $files;
    }

    /**
     * Atribut `data-tour` literal dan yang dinamis dalam satu isi berkas.
     *
     * @return array{declared: list<string>, dynamic: int}
     */
    private function scanDataTour(string $source): array
    {
        preg_match_all('/data-tour="([^"]+)"/', $source, $matches);

        return [
            'declared' => $matches[1],
            // Kutip tunggal dan ekspresi sama-sama dilarang: sasaran wajib literal berkutip ganda (DA-10).
            'dynamic' => substr_count($source, 'data-tour={') + substr_count($source, "data-tour='"),
        ];
    }

    public function test_g1_every_real_intro_tour_is_valid_under_schema_v1(): void
    {
        $catalog = $this->realCatalog();
        $ids = $catalog->structureIds();

        $this->assertNotEmpty($ids, 'Tidak ada satu pun tur pengenalan di resources/tours/intro.');
        $this->assertContains('asset-transfer', $ids);

        foreach ($ids as $id) {
            $errors = TourSchema::validate($catalog->structure($id) ?? [], $catalog->texts($id) ?? [], $id);

            $this->assertSame([], $errors, "Tur {$id} melanggar skema.");
        }
    }

    public function test_g1_the_validator_rejects_a_route_name_that_does_not_exist(): void
    {
        $base = $this->base();
        $base['structure']['routes'] = ['assets.tidak-ada'];

        $this->assertSame(
            ['route.unknown'],
            TourSchema::codes(TourSchema::validate($base['structure'], $base['texts'], 'probe-tour')),
        );
    }

    public function test_g2_the_valid_fixture_passes_as_the_positive_control(): void
    {
        $base = $this->base();

        $this->assertSame([], TourSchema::validate($base['structure'], $base['texts'], 'probe-tour'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidFixtures(): array
    {
        $cases = [];

        foreach (glob(dirname(__DIR__, 2).'/Fixtures/Tours/invalid/*.php') ?: [] as $path) {
            $cases[basename($path, '.php')] = [$path];
        }

        return $cases;
    }

    #[DataProvider('invalidFixtures')]
    public function test_g2_each_invalid_fixture_yields_exactly_its_expected_error(string $path): void
    {
        $fixture = require $path;

        $codes = TourSchema::codes(TourSchema::validate($fixture['structure'], $fixture['texts'], 'probe-tour'));

        $this->assertSame([$fixture['expect']], $codes, basename($path).' harus menghasilkan tepat satu jenis galat.');
    }

    public function test_g2_the_invalid_fixture_set_covers_every_error_family(): void
    {
        $expected = [];

        foreach (self::invalidFixtures() as [$path]) {
            $expected[] = (require $path)['expect'];
        }

        $this->assertGreaterThanOrEqual(24, count($expected));
        $this->assertEqualsCanonicalizing([
            'schema.version', 'schema.keys', 'kind', 'status', 'id', 'route.unknown', 'capability.unknown',
            'step.capability.key', 'step.roles', 'step.id.duplicate', 'target.pattern', 'target.shape',
            'text.missing', 'text.orphan', 'text.empty', 'text.html', 'text.length',
            'routes', 'steps', 'step.shape', 'step.id', 'step.keys',
        ], array_values(array_unique($expected)));
    }

    public function test_g3_every_active_tour_target_is_a_literal_data_tour_and_no_data_tour_is_orphaned(): void
    {
        $catalog = $this->realCatalog();
        $targets = [];

        foreach ($catalog->structureIds() as $id) {
            $structure = $catalog->structure($id);

            if (($structure['status'] ?? null) === 'active') {
                $targets = [...$targets, ...TourSchema::targets($structure)];
            }
        }

        $targets = array_values(array_unique($targets));
        $declared = [];
        $dynamic = [];
        $files = $this->productionTsx();

        foreach ($files as $path => $source) {
            $scan = $this->scanDataTour($source);
            $declared = [...$declared, ...$scan['declared']];

            if ($scan['dynamic'] > 0) {
                $dynamic[] = $path;
            }
        }

        $this->assertGreaterThan(100, count($files), 'Pemindaian tsx terlalu sedikit berkas.');
        $this->assertNotEmpty($targets);
        $this->assertSame([], $dynamic, 'data-tour wajib literal (DA-10), bukan data-tour={...}.');
        $this->assertSame([], array_values(array_diff($targets, $declared)), 'Sasaran tur tanpa atribut data-tour di sumber.');
        $this->assertSame([], array_values(array_diff(array_unique($declared), $targets)), 'Atribut data-tour yatim: tidak dirujuk tur aktif mana pun.');

        foreach ($targets as $target) {
            $this->assertMatchesRegularExpression(TourSchema::TARGET_PATTERN, $target);
        }
    }

    public function test_g3_positive_control_the_scanner_flags_dynamic_and_collects_literal_attributes(): void
    {
        $scan = $this->scanDataTour('<a data-tour={`x.${y}`} /><b data-tour="area.layar.elemen" /><c data-tour="area.layar.lain" /><d data-tour=\'area.layar.kutip\' />');

        $this->assertSame(2, $scan['dynamic']);
        $this->assertSame(['area.layar.elemen', 'area.layar.lain'], $scan['declared']);
    }

    public function test_g4_every_real_step_has_a_capability_key_and_no_roles(): void
    {
        $catalog = $this->realCatalog();
        $checked = 0;

        foreach ($catalog->structureIds() as $id) {
            $structure = $catalog->structure($id);

            $this->assertSame([], $this->g4Violations($structure), "Tur {$id} melanggar G4.");
            $checked += count($structure['steps']);
        }

        $this->assertGreaterThan(0, $checked);
    }

    public function test_g4_positive_control_the_predicate_flags_the_known_bad_fixtures(): void
    {
        $withoutKey = (require base_path('tests/Fixtures/Tours/invalid/step-capability-key-missing.php'))['structure'];
        $withRoles = (require base_path('tests/Fixtures/Tours/invalid/step-roles.php'))['structure'];

        $this->assertSame(['s2 tanpa kunci capability'], $this->g4Violations($withoutKey));
        $this->assertSame(['s1 memakai roles'], $this->g4Violations($withRoles));
    }

    public function test_g6_structure_and_text_files_pair_up_and_their_keys_match_both_ways(): void
    {
        $catalog = $this->realCatalog();

        $this->assertSame($catalog->structureIds(), $catalog->textIds(), 'Setiap berkas struktur butuh berkas teks, dan sebaliknya.');

        foreach ($catalog->structureIds() as $id) {
            $diff = $this->keyDiff($catalog->structure($id), $catalog->texts($id));

            $this->assertSame(['missing' => [], 'orphan' => []], $diff, "Kunci teks tur {$id} tidak cocok dengan struktur.");
        }
    }

    public function test_g6_positive_control_the_key_diff_detects_a_missing_and_an_orphan_key(): void
    {
        $missing = require base_path('tests/Fixtures/Tours/invalid/text-missing.php');
        $orphan = require base_path('tests/Fixtures/Tours/invalid/text-orphan.php');

        $this->assertSame(
            ['missing' => ['steps.s2.body'], 'orphan' => []],
            $this->keyDiff($missing['structure'], $missing['texts']),
        );
        $this->assertSame(
            ['missing' => [], 'orphan' => ['steps.s9.title', 'steps.s9.body']],
            $this->keyDiff($orphan['structure'], $orphan['texts']),
        );
    }
}
