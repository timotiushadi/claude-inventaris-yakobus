<?php

namespace App\Support\Help;

/**
 * Pembaca berkas tur panduan (ADR-0014): struktur dari
 * `resources/tours/intro/*.php` dan teks dari `lang/id/tours/intro/*.php`,
 * digabung menjadi satu definisi per tur. Hanya MEMBACA dan menggabung; siapa
 * boleh melihat diputuskan {@see TourGate}, bentuk yang sah dijaga
 * {@see TourSchema} lewat test.
 *
 * Teks tur sengaja tidak lewat grup `ui` (`lang/id/ui.php`) karena grup itu
 * dikirim ke SEMUA peran di setiap request; teks tur hanya dikirim oleh rute
 * `help.tours.show` setelah disaring kapabilitas. Direktori dapat diganti
 * lewat konstruktor (fixture `tests/Fixtures/Tours/`).
 *
 * Tur yang berkasnya rusak atau tidak berpasangan DILEWATI, bukan dilempar:
 * katalog dibaca di setiap halaman, dan satu berkas tur tidak boleh
 * menjatuhkan seluruh aplikasi. Kerusakannya merah di CI lewat test penjaga.
 *
 * @phpstan-type MergedStep array{id: string, capability: string|null, target: array{desktop: string|null, mobile: string|null}, title: string, body: string}
 * @phpstan-type MergedTour array{id: string, title: string, capability: string, routes: list<string>, steps: list<MergedStep>}
 */
class TourCatalog
{
    /**
     * @var array<string, MergedTour>|null
     */
    private ?array $intro = null;

    public function __construct(
        private readonly ?string $structureRoot = null,
        private readonly ?string $textRoot = null,
    ) {}

    /**
     * Id semua berkas struktur tur pengenalan, terurut.
     *
     * @return list<string>
     */
    public function structureIds(): array
    {
        return $this->idsIn($this->structureRoot().'/intro');
    }

    /**
     * Id semua berkas teks tur pengenalan, terurut.
     *
     * @return list<string>
     */
    public function textIds(): array
    {
        return $this->idsIn($this->textRoot().'/intro');
    }

    /**
     * Isi mentah berkas struktur, atau null bila tidak ada.
     *
     * @return array<mixed>|null
     */
    public function structure(string $id): ?array
    {
        return $this->load($this->structureRoot().'/intro', $id);
    }

    /**
     * Isi mentah berkas teks, atau null bila tidak ada.
     *
     * @return array<mixed>|null
     */
    public function texts(string $id): ?array
    {
        return $this->load($this->textRoot().'/intro', $id);
    }

    /**
     * Semua tur pengenalan aktif yang utuh, berkunci id.
     *
     * @return array<string, MergedTour>
     */
    public function intro(): array
    {
        if ($this->intro !== null) {
            return $this->intro;
        }

        $tours = [];

        foreach ($this->structureIds() as $id) {
            $tour = $this->merge($id);

            if ($tour !== null) {
                $tours[$id] = $tour;
            }
        }

        return $this->intro = $tours;
    }

    /**
     * @return MergedTour|null
     */
    private function merge(string $id): ?array
    {
        $structure = $this->structure($id);
        $texts = $this->texts($id);

        if ($structure === null || $texts === null || ($structure['status'] ?? null) !== 'active') {
            return null;
        }

        $capability = $structure['capability'] ?? null;
        $routes = $structure['routes'] ?? null;
        $title = $texts['title'] ?? null;
        $rawSteps = $structure['steps'] ?? null;
        $stepTexts = $texts['steps'] ?? null;

        if (! is_string($capability) || ! is_array($routes) || ! is_string($title) || ! is_array($rawSteps) || ! is_array($stepTexts)) {
            return null;
        }

        $steps = [];

        foreach ($rawSteps as $step) {
            $stepId = is_array($step) ? ($step['id'] ?? null) : null;
            $entry = is_string($stepId) ? ($stepTexts[$stepId] ?? null) : null;

            if (! is_array($step) || ! is_string($stepId) || ! is_array($entry) || ! is_string($entry['title'] ?? null) || ! is_string($entry['body'] ?? null)) {
                return null;
            }

            $target = $step['target'] ?? null;
            $desktop = is_array($target) ? ($target['desktop'] ?? null) : $target;
            $mobile = is_array($target) ? ($target['mobile'] ?? null) : $target;

            $steps[] = [
                'id' => $stepId,
                'capability' => is_string($step['capability'] ?? null) ? $step['capability'] : null,
                'target' => [
                    'desktop' => is_string($desktop) ? $desktop : null,
                    'mobile' => is_string($mobile) ? $mobile : null,
                ],
                'title' => $entry['title'],
                'body' => $entry['body'],
            ];
        }

        return [
            'id' => $id,
            'title' => $title,
            'capability' => $capability,
            'routes' => array_values(array_filter($routes, is_string(...))),
            'steps' => $steps,
        ];
    }

    /**
     * @return list<string>
     */
    private function idsIn(string $directory): array
    {
        $ids = [];

        foreach (glob($directory.'/*.php') ?: [] as $path) {
            $ids[] = basename($path, '.php');
        }

        sort($ids);

        return $ids;
    }

    /**
     * @return array<mixed>|null
     */
    private function load(string $directory, string $id): ?array
    {
        // Id dari luar tidak boleh menyusup ke jalur berkas.
        if (preg_match(TourSchema::TOUR_ID_PATTERN, $id) !== 1) {
            return null;
        }

        $path = $directory.'/'.$id.'.php';

        if (! is_file($path)) {
            return null;
        }

        // Berkas dengan galat sintaks atau yang melempar dilewati dan dilaporkan: katalog dibaca di SETIAP halaman
        // bertenant, jadi satu berkas rusak tidak boleh menjadi 500 di mana-mana (G1 tetap merah di CI).
        try {
            $content = require $path;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        return is_array($content) ? $content : null;
    }

    private function structureRoot(): string
    {
        return $this->structureRoot ?? resource_path('tours');
    }

    private function textRoot(): string
    {
        return $this->textRoot ?? lang_path('id/tours');
    }
}
