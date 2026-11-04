<?php

namespace Tests\Support;

use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Pemindai statis kode kapabilitas yang ditulis sebagai literal di kode aplikasi
 * (checkpoint 6.1, issue #202, G-214; menutup utang Gate Fase 5 butir 2).
 *
 * Tanpa dependensi baru: memakai {@see PhpToken::tokenize()}. Komentar dan docblock
 * adalah token tersendiri sehingga otomatis tidak ikut terpindai. Pemindai hanya
 * MENEMUKAN; pembandingan dengan tabel `permissions` dilakukan {@see self::violations()}.
 *
 *  - Mode Policy (`$policyMode = true`, R1 + R2): SETIAP literal string berpola kode
 *    (`a.b`, huruf besar dan garis bawah ikut, supaya salah ketik seperti `Asset.View`
 *    tertangkap) dianggap kode kapabilitas, dan setiap `->has($x, <bukan satu literal>)`
 *    atau `allows/denies/check/authorize/can/cannot(<bukan satu literal>)` dilaporkan
 *    sebagai kode tidak literal.
 *  - Mode aplikasi (`$policyMode = false`, R3): hanya argumen literal pada pemanggilan
 *    `->has($x, '<lit>')` (berdasarkan JUMLAH argumen, bukan nama variabel) dan
 *    `allows/denies/check/authorize/can/cannot('<lit bertitik>')`. Argumen dinamis diabaikan.
 *
 * @phpstan-type Finding array{file: string, line: int, code: string|null, kind: 'literal'|'dynamic'}
 * @phpstan-type MethodInfo array{file: string, line: int, method: string, public: bool, has_capability_call: bool}
 * @phpstan-type ScanResult array{files: list<string>, calls: int, findings: list<Finding>, methods: list<MethodInfo>}
 */
final class CapabilityLiteralScanner
{
    /**
     * Pola LEBAR sengaja: `Asset.View` dan `asset.loan_record` harus ikut terjaring.
     */
    public const LITERAL_PATTERN = '/^[A-Za-z0-9_-]+(\.[A-Za-z0-9_-]+)+$/';

    /**
     * Method pemeriksa Gate/Policy yang argumen pertamanya bisa berupa kode kapabilitas.
     */
    private const GATE_METHODS = ['allows', 'denies', 'check', 'authorize', 'can', 'cannot'];

    /**
     * @param  string  $directory  Folder mutlak yang dipindai (rekursif).
     * @param  string  $basePath  Akar proyek; path temuan dibuat relatif terhadapnya dengan `/`.
     * @return ScanResult
     */
    public static function scan(string $directory, string $basePath, bool $policyMode): array
    {
        $result = ['files' => [], 'calls' => 0, 'findings' => [], 'methods' => []];

        foreach (self::phpFiles($directory) as $path) {
            $relative = self::relative($path, $basePath);
            $result['files'][] = $relative;

            $analysis = self::analyze($relative, (string) file_get_contents($path), $policyMode);

            $result['calls'] += $analysis['calls'];
            array_push($result['findings'], ...$analysis['findings']);
            array_push($result['methods'], ...$analysis['methods']);
        }

        return $result;
    }

    /**
     * Temuan yang melanggar: kode literal yang tidak ada di `$permissionCodes` (dibandingkan
     * di PHP dengan kesamaan ketat, BUKAN lewat query: kolasi MySQL tidak peka huruf besar-kecil)
     * dan semua temuan tidak literal.
     *
     * @param  list<Finding>  $findings
     * @param  list<string>  $permissionCodes
     * @return list<Finding>
     */
    public static function violations(array $findings, array $permissionCodes): array
    {
        return array_values(array_filter(
            $findings,
            fn (array $finding): bool => $finding['kind'] === 'dynamic'
                || ! in_array($finding['code'], $permissionCodes, true),
        ));
    }

    /**
     * Satu pesan berisi semua pelanggaran, satu per baris.
     *
     * @param  list<Finding>  $violations
     */
    public static function message(array $violations): string
    {
        return implode("\n", array_map(
            fn (array $finding): string => $finding['kind'] === 'dynamic'
                ? "{$finding['file']}:{$finding['line']} kode kapabilitas tidak literal"
                : "{$finding['file']}:{$finding['line']} [{$finding['code']}] tidak ada di tabel permissions",
            $violations,
        ));
    }

    /**
     * @return list<string>
     */
    private static function phpFiles(string $directory): array
    {
        if (! is_dir($directory)) {
            return [];
        }

        $paths = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->isFile() && $file->getExtension() === 'php') {
                $paths[] = $file->getPathname();
            }
        }

        sort($paths);

        return $paths;
    }

    private static function relative(string $path, string $basePath): string
    {
        $path = str_replace('\\', '/', $path);
        $base = rtrim(str_replace('\\', '/', $basePath), '/').'/';

        return str_starts_with($path, $base) ? substr($path, strlen($base)) : $path;
    }

    /**
     * @return array{calls: int, findings: list<Finding>, methods: list<MethodInfo>}
     */
    private static function analyze(string $file, string $source, bool $policyMode): array
    {
        /** @var list<PhpToken> $sig */
        $sig = array_values(array_filter(
            PhpToken::tokenize($source),
            fn (PhpToken $token): bool => ! $token->isIgnorable(),
        ));

        /** @var array<int, Finding> $found Dikunci indeks token supaya literal yang sama tidak ganda. */
        $found = [];
        /** @var list<int> $callIndexes */
        $callIndexes = [];
        $calls = 0;

        foreach ($sig as $i => $token) {
            if ($policyMode && $token->id === T_CONSTANT_ENCAPSED_STRING) {
                $code = self::unquote($token);

                if (preg_match(self::LITERAL_PATTERN, $code) === 1) {
                    $found[$i] = ['file' => $file, 'line' => $token->line, 'code' => $code, 'kind' => 'literal'];
                }

                continue;
            }

            if ($token->id !== T_STRING || ! isset($sig[$i + 1]) || ! $sig[$i + 1]->is('(') || $i === 0) {
                continue;
            }

            $previous = $sig[$i - 1];
            $name = $token->text;
            $arrow = $previous->id === T_OBJECT_OPERATOR || $previous->id === T_NULLSAFE_OBJECT_OPERATOR;
            $isHas = $name === 'has' && $arrow;
            $isGate = in_array($name, self::GATE_METHODS, true) && ($arrow || $previous->id === T_DOUBLE_COLON);

            if (! $isHas && ! $isGate) {
                continue;
            }

            $arguments = self::arguments($sig, $i + 1);

            if ($isHas) {
                // Hanya has($pengguna, $kode) yang kapabilitas; has() / has($x) bukan.
                if (count($arguments) !== 2) {
                    continue;
                }

                $callIndexes[] = $i;
                $target = $arguments[1];
            } else {
                if ($arguments === []) {
                    continue;
                }

                $callIndexes[] = $i;
                $target = $arguments[0];
            }

            if (! self::isSingleLiteral($target)) {
                // Argumen dinamis hanya dilaporkan di Policy (R2); di luar Policy diabaikan (R3).
                if ($policyMode) {
                    $found[$i] = ['file' => $file, 'line' => $token->line, 'code' => null, 'kind' => 'dynamic'];
                }

                continue;
            }

            $code = self::unquote($target[0]);

            // Bentuk non-kapabilitas pada Gate (`authorize('view', $x)`, tanpa titik) diabaikan;
            // pada has() literal apa pun adalah kode kapabilitas.
            if ($isGate && preg_match(self::LITERAL_PATTERN, $code) !== 1) {
                continue;
            }

            $calls++;
            $found[self::indexOf($sig, $target[0])] = [
                'file' => $file, 'line' => $target[0]->line, 'code' => $code, 'kind' => 'literal',
            ];
        }

        ksort($found);

        return [
            'calls' => $calls,
            'findings' => array_values($found),
            'methods' => self::methods($file, $sig, $callIndexes),
        ];
    }

    /**
     * @param  list<PhpToken>  $sig
     */
    private static function indexOf(array $sig, PhpToken $needle): int
    {
        foreach ($sig as $i => $token) {
            if ($token->pos === $needle->pos) {
                return $i;
            }
        }

        return -1;
    }

    /**
     * Argumen pemanggilan yang `(`-nya di indeks $open, dipisah pada koma kedalaman nol.
     *
     * @param  list<PhpToken>  $sig
     * @return list<list<PhpToken>>
     */
    private static function arguments(array $sig, int $open): array
    {
        $arguments = [[]];
        $depth = 0;

        for ($k = $open + 1, $max = count($sig); $k < $max; $k++) {
            $token = $sig[$k];

            if ($token->is('(') || $token->is('[') || $token->is('{') || $token->id === T_CURLY_OPEN || $token->id === T_DOLLAR_OPEN_CURLY_BRACES) {
                $depth++;
            } elseif ($token->is(')') || $token->is(']') || $token->is('}')) {
                if ($depth === 0) {
                    break;
                }

                $depth--;
            } elseif ($token->is(',') && $depth === 0) {
                $arguments[] = [];

                continue;
            }

            $arguments[count($arguments) - 1][] = $token;
        }

        if ($arguments[count($arguments) - 1] === []) {
            array_pop($arguments);
        }

        return $arguments;
    }

    /**
     * @param  list<PhpToken>  $argument
     */
    private static function isSingleLiteral(array $argument): bool
    {
        return count($argument) === 1 && $argument[0]->id === T_CONSTANT_ENCAPSED_STRING;
    }

    private static function unquote(PhpToken $token): string
    {
        return substr($token->text, 1, -1);
    }

    /**
     * Method kelas beserta keterangan apakah badannya memuat pemanggilan kapabilitas (aturan T6).
     *
     * @param  list<PhpToken>  $sig
     * @param  list<int>  $callIndexes
     * @return list<MethodInfo>
     */
    private static function methods(string $file, array $sig, array $callIndexes): array
    {
        $methods = [];
        $modifiers = [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_FINAL, T_ABSTRACT, T_READONLY];

        foreach ($sig as $i => $token) {
            if ($token->id !== T_FUNCTION) {
                continue;
            }

            $nameIndex = $i + 1;

            if (isset($sig[$nameIndex]) && $sig[$nameIndex]->is('&')) {
                $nameIndex++;
            }

            // Closure dan arrow function tidak bernama. Nama method boleh kata kunci semi-cadangan (`print`, `list`, `clone`,
            // ...) yang dipindai PHP sebagai token khusus, bukan T_STRING: dikenali dari bentuk teksnya (6.6a).
            if (! isset($sig[$nameIndex]) || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $sig[$nameIndex]->text) !== 1) {
                continue;
            }

            $public = true;
            for ($j = $i - 1; $j >= 0 && in_array($sig[$j]->id, $modifiers, true); $j--) {
                if ($sig[$j]->id === T_PROTECTED || $sig[$j]->id === T_PRIVATE) {
                    $public = false;
                }
            }

            // Lewati daftar parameter, lalu cari `{` (badan) atau `;` (abstrak/antarmuka).
            $k = $nameIndex + 1;
            $depth = 0;
            for ($max = count($sig); $k < $max; $k++) {
                if ($sig[$k]->is('(')) {
                    $depth++;
                } elseif ($sig[$k]->is(')')) {
                    $depth--;
                } elseif ($depth === 0 && ($sig[$k]->is('{') || $sig[$k]->is(';'))) {
                    break;
                }
            }

            if (! isset($sig[$k]) || $sig[$k]->is(';')) {
                continue;
            }

            $end = $k;
            $braces = 0;
            for ($max = count($sig); $end < $max; $end++) {
                if ($sig[$end]->is('{') || $sig[$end]->id === T_CURLY_OPEN || $sig[$end]->id === T_DOLLAR_OPEN_CURLY_BRACES) {
                    $braces++;
                } elseif ($sig[$end]->is('}')) {
                    $braces--;

                    if ($braces === 0) {
                        break;
                    }
                }
            }

            $has = false;
            foreach ($callIndexes as $callIndex) {
                if ($callIndex > $k && $callIndex < $end) {
                    $has = true;

                    break;
                }
            }

            $methods[] = [
                'file' => $file,
                'line' => $sig[$nameIndex]->line,
                'method' => $sig[$nameIndex]->text,
                'public' => $public,
                'has_capability_call' => $has,
            ];
        }

        return $methods;
    }
}
