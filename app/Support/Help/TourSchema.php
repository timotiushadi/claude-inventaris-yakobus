<?php

namespace App\Support\Help;

use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\Route;

/**
 * Validator berkas tur panduan skema versi 1 (ADR-0014, checkpoint H.1).
 *
 * Satu tur = dua berkas: STRUKTUR (`resources/tours/{kind}/{id}.php`: rute,
 * kapabilitas, id langkah, sasaran `data-tour`) dan TEKS
 * (`lang/id/tours/{kind}/{id}.php`: judul dan isi, dirujuk lewat kunci
 * turunan id). Kelas ini hanya memeriksa; tidak membaca berkas (itu
 * {@see TourCatalog}) dan tidak memutuskan siapa boleh melihat (itu
 * {@see TourGate}). Dipakai test penjaga G1, G2, G4, dan G6 supaya tur yang
 * rusak merah di CI, bukan merusak halaman di produksi.
 *
 * Kunci teks turunan id: `title`, `steps.{id langkah}.title`, dan
 * `steps.{id langkah}.body`. Setiap kunci yang dibutuhkan struktur harus ada
 * di berkas teks DAN setiap kunci di berkas teks harus dirujuk struktur.
 *
 * Sejak H.1 baru tur pengenalan (`kind = intro`) yang dikenal; tur uji
 * (`kind = test`) ditambahkan di H.2.
 */
final class TourSchema
{
    public const VERSION = 1;

    /** Pola sasaran `data-tour="{area}.{layar}.{elemen}"` (DA-10). */
    public const TARGET_PATTERN = '/^[a-z0-9-]+(\.[a-z0-9-]+){1,3}$/';

    public const STEP_ID_PATTERN = '/^s\d+$/';

    public const TOUR_ID_PATTERN = '/^[a-z0-9-]+$/';

    public const TITLE_MAX_LENGTH = 80;

    public const BODY_MAX_LENGTH = 400;

    /** @var list<string> */
    private const TOUR_KEYS = ['schema', 'kind', 'id', 'status', 'routes', 'capability', 'steps'];

    /** @var list<string> */
    private const STEP_KEYS = ['id', 'capability', 'target'];

    /**
     * Periksa satu tur. Mengembalikan daftar galat; kosong berarti sah.
     *
     * @param  array<mixed>  $structure  isi berkas struktur
     * @param  array<mixed>  $texts  isi berkas teks
     * @param  string  $fileId  nama berkas tanpa ekstensi; `id` di struktur wajib sama
     * @return list<array{code: string, message: string}>
     */
    public static function validate(array $structure, array $texts, string $fileId): array
    {
        $errors = [];
        $add = function (string $code, string $message) use (&$errors): void {
            $errors[] = ['code' => $code, 'message' => $message];
        };

        if (($structure['schema'] ?? null) !== self::VERSION) {
            $add('schema.version', 'Kunci schema wajib bernilai '.self::VERSION.'.');
        }

        foreach (array_diff(array_keys($structure), self::TOUR_KEYS) as $key) {
            $add('schema.keys', "Kunci tur tidak dikenal: {$key}.");
        }

        if (($structure['kind'] ?? null) !== 'intro') {
            $add('kind', 'Kunci kind wajib bernilai intro.');
        }

        $id = $structure['id'] ?? null;

        if (! is_string($id) || preg_match(self::TOUR_ID_PATTERN, $id) !== 1 || $id !== $fileId) {
            $add('id', "Kunci id wajib sama dengan nama berkas ({$fileId}) dan berpola huruf kecil-kebab.");
        }

        if (! in_array($structure['status'] ?? null, ['active', 'archived'], true)) {
            $add('status', 'Kunci status wajib active atau archived.');
        }

        self::validateRoutes($structure['routes'] ?? null, $add);
        self::validateTourCapability($structure['capability'] ?? null, $add);
        $stepIds = self::validateSteps($structure['steps'] ?? null, $add);
        self::validateTexts($texts, $stepIds, $add);

        return $errors;
    }

    /**
     * Kode galat saja, tanpa pesan (untuk perbandingan di test).
     *
     * @param  list<array{code: string, message: string}>  $errors
     * @return list<string>
     */
    public static function codes(array $errors): array
    {
        return array_values(array_unique(array_column($errors, 'code')));
    }

    /**
     * Setiap sasaran `data-tour` yang dirujuk langkah, tanpa duplikat.
     *
     * @param  array<mixed>  $structure
     * @return list<string>
     */
    public static function targets(array $structure): array
    {
        $targets = [];

        foreach ($structure['steps'] ?? [] as $step) {
            $target = is_array($step) ? ($step['target'] ?? null) : null;

            foreach (is_array($target) ? $target : [$target] as $name) {
                if (is_string($name)) {
                    $targets[] = $name;
                }
            }
        }

        return array_values(array_unique($targets));
    }

    /**
     * @param  callable(string, string): void  $add
     */
    private static function validateRoutes(mixed $routes, callable $add): void
    {
        if (! is_array($routes) || $routes === [] || ! array_is_list($routes)) {
            $add('routes', 'Kunci routes wajib berupa daftar nama rute yang tidak kosong.');

            return;
        }

        foreach ($routes as $name) {
            if (! is_string($name) || ! Route::has($name)) {
                $add('route.unknown', 'Rute tidak terdaftar: '.(is_string($name) ? $name : gettype($name)).'.');
            }
        }
    }

    /**
     * @param  callable(string, string): void  $add
     */
    private static function validateTourCapability(mixed $capability, callable $add): void
    {
        if (! is_string($capability) || ! self::isKnownCapability($capability)) {
            $add('capability.unknown', 'Kapabilitas tur tidak ada di PermissionSeeder.');
        }
    }

    /**
     * @param  callable(string, string): void  $add
     * @return list<string> id langkah yang sah dan unik
     */
    private static function validateSteps(mixed $steps, callable $add): array
    {
        if (! is_array($steps) || $steps === [] || ! array_is_list($steps)) {
            $add('steps', 'Kunci steps wajib berupa daftar langkah yang tidak kosong.');

            return [];
        }

        $ids = [];

        foreach ($steps as $step) {
            if (! is_array($step)) {
                $add('step.shape', 'Setiap langkah wajib berupa larik.');

                continue;
            }

            $id = $step['id'] ?? null;

            if (! is_string($id) || preg_match(self::STEP_ID_PATTERN, $id) !== 1) {
                $add('step.id', 'Id langkah wajib berpola s1, s2, dan seterusnya.');
            } elseif (in_array($id, $ids, true)) {
                $add('step.id.duplicate', "Id langkah ganda: {$id}.");
            } else {
                $ids[] = $id;
            }

            if (array_key_exists('roles', $step)) {
                $add('step.roles', 'Tur pengenalan tidak boleh memakai roles; pembatasan hanya lewat kapabilitas (K-04).');
            }

            foreach (array_diff(array_keys($step), [...self::STEP_KEYS, 'roles']) as $key) {
                $add('step.keys', "Kunci langkah tidak dikenal: {$key}.");
            }

            if (! array_key_exists('capability', $step)) {
                $add('step.capability.key', 'Langkah wajib memuat kunci capability (null eksplisit bila terbuka bagi semua pemegang tur).');
            } elseif ($step['capability'] !== null && (! is_string($step['capability']) || ! self::isKnownCapability($step['capability']))) {
                $add('capability.unknown', 'Kapabilitas langkah tidak ada di PermissionSeeder.');
            }

            self::validateTarget($step['target'] ?? null, $add);
        }

        return $ids;
    }

    /**
     * @param  callable(string, string): void  $add
     */
    private static function validateTarget(mixed $target, callable $add): void
    {
        if (is_string($target)) {
            if (preg_match(self::TARGET_PATTERN, $target) !== 1) {
                $add('target.pattern', "Sasaran tidak sesuai pola data-tour: {$target}.");
            }

            return;
        }

        if (! is_array($target) || array_keys($target) !== ['desktop', 'mobile']) {
            $add('target.shape', 'Sasaran wajib berupa string atau larik dengan tepat kunci desktop dan mobile.');

            return;
        }

        if ($target['desktop'] === null && $target['mobile'] === null) {
            $add('target.shape', 'Sasaran desktop dan mobile tidak boleh sama-sama null.');
        }

        foreach ($target as $name) {
            if ($name !== null && (! is_string($name) || preg_match(self::TARGET_PATTERN, $name) !== 1)) {
                $add('target.pattern', 'Sasaran tidak sesuai pola data-tour: '.(is_string($name) ? $name : gettype($name)).'.');
            }
        }
    }

    /**
     * @param  array<mixed>  $texts
     * @param  list<string>  $stepIds
     * @param  callable(string, string): void  $add
     */
    private static function validateTexts(array $texts, array $stepIds, callable $add): void
    {
        $expected = ['title'];

        foreach ($stepIds as $stepId) {
            $expected[] = "steps.{$stepId}.title";
            $expected[] = "steps.{$stepId}.body";
        }

        $actual = self::flatten($texts);

        foreach (array_diff($expected, array_keys($actual)) as $key) {
            $add('text.missing', "Kunci teks belum ada di berkas lang: {$key}.");
        }

        foreach (array_diff(array_keys($actual), $expected) as $key) {
            $add('text.orphan', "Kunci teks tidak dirujuk struktur: {$key}.");
        }

        foreach (array_intersect_key($actual, array_flip($expected)) as $key => $text) {
            if (! is_string($text) || trim($text) === '') {
                $add('text.empty', "Teks kosong atau bukan string: {$key}.");

                continue;
            }

            if (strip_tags($text) !== $text) {
                $add('text.html', "Teks tidak boleh memuat tag HTML: {$key}.");
            }

            $max = str_ends_with((string) $key, '.body') ? self::BODY_MAX_LENGTH : self::TITLE_MAX_LENGTH;

            if (mb_strlen($text) > $max) {
                $add('text.length', "Teks melebihi {$max} karakter: {$key}.");
            }
        }
    }

    /**
     * Ratakan larik bersarang menjadi kunci bertitik. Daun yang bukan string
     * tetap dicatat supaya dilaporkan sebagai teks tidak sah.
     *
     * @param  array<mixed>  $bag
     * @return array<string, mixed>
     */
    private static function flatten(array $bag, string $prefix = ''): array
    {
        $flat = [];

        foreach ($bag as $key => $value) {
            $path = $prefix.$key;

            if (is_array($value) && $value !== []) {
                $flat += self::flatten($value, $path.'.');
            } else {
                $flat[$path] = $value;
            }
        }

        return $flat;
    }

    private static function isKnownCapability(string $code): bool
    {
        return in_array($code, array_column(PermissionSeeder::definitions(), 'code'), true);
    }
}
