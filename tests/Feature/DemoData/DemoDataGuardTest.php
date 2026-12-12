<?php

namespace Tests\Feature\DemoData;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Penjaga statis data contoh staging (jalur D, checkpoint D.3d, G-360; pola K24 sampai K27: kode TANPA komentar,
 * nama berkas terkunci, kontrol positif dari `tests/Fixtures/DemoGuards`; tiap pola punya setidaknya satu baris
 * fixture yang menangkapnya):
 *  - DS1: perintah `DemoSeed` tidak membaca atau menulis data sendiri (tanpa `::query`, `DB::`, penulisan model, model);
 *  - DS2: hanya perintah dan `app/Support/DemoData/**` yang menyebut penulis demo; tidak ada rujukan dari
 *    `database/` (data demo tidak boleh ikut `db:seed` yang bisa jalan di produksi); string `demo:seed` tidak
 *    muncul di `scripts/deploy/**`, `.github/workflows/*.yml`, `composer.json`, `package.json`, dan `database/seeders/**`
 *    (deploy otomatis dan skrip composer tidak boleh menjalankannya);
 *  - DS3: `app/Support/DemoData/**` tidak melewati penulis tunggal resmi: tanpa transaksi, kunci, `unlocking`, penulisan
 *    diam-diam, pintu PO/vendor/pembayaran; tulisan model langsung HANYA yang diizinkan per berkas; hanya
 *    `DemoGate` yang menyebut penulis akun latihan;
 *  - DS4: tanpa variabel bernama token/hash/secret/password di data contoh (PR-1 tidak punya aliran rahasia; PR-2 yang
 *    memakai token vendor wajib menggantinya dengan penjaga `#[SensitiveParameter]`).
 * Batas yang diakui: pemindaian TEKS. Bentuk dinamis sederhana ikut dilarang (`DB::connection`, `DB::statement`,
 * `->$metode(`, `->{'metode'}(`, `call_user_func`), tetapi konstruksi yang lebih licin (nama kelas atau metode
 * dirakit dari string, closure, refleksi, `invoke`) tidak terjaring dan ditutup lewat review.
 */
class DemoDataGuardTest extends TestCase
{
    private const COMMAND = 'Console/Commands/DemoSeed.php';

    /**
     * Pembaca BACA-SAJA jejak data contoh untuk `deploy:preflight` butir 15 (D.4c, G-365). Ditambahkan SADAR: ia memakai
     * `DemoCatalog::MARKER` sebagai satu sumber penanda; test `test_ds2_the_preflight_probe_only_reads` mengunci bahwa
     * ia tidak menulis dan tidak menyebut pintu atau penulis data contoh.
     */
    private const PREFLIGHT_PROBE = 'Support/Deploy/SampleDataProbe.php';

    private const SEEDER = 'Support/DemoData/DemoDataSeeder.php';

    private const GATE = 'Support/DemoData/DemoGate.php';

    private const MASTER_STEP = 'Support/DemoData/Steps/DemoMasterStep.php';

    private const ASSET_STEP = 'Support/DemoData/Steps/DemoAssetStep.php';

    private const MAINTENANCE_STEP = 'Support/DemoData/Steps/DemoMaintenanceStep.php';

    private const WRITE_METHODS = 'create|forceCreate|firstOrCreate|updateOrCreate|insert|insertGetId|upsert|save|saveQuietly|update|updateQuietly|delete|deleteQuietly|forceDelete|restore|fill|forceFill|increment|decrement|touch|push|truncate|destroy';

    /** @var array<string, string> label => pola; perintah tidak boleh membaca atau menulis data sendiri */
    private const COMMAND_FORBIDDEN = [
        'query' => '/::\s*query\s*\(/',
        'db' => '/\bDB\s*::/',
        'write-call' => '/->\s*(?:'.self::WRITE_METHODS.')\s*\(/',
        'static-write' => '/\b[A-Z]\w*\s*::\s*(?:'.self::WRITE_METHODS.')\s*\(/',
        'model-import' => '/\bApp\\\\Models\\\\/',
    ];

    /** @var array<string, string> label => pola; penulis tunggal resmi tidak boleh dilewati (plan 5, DS3) */
    private const WRITER_FORBIDDEN = [
        'DB::transaction' => '/\bDB\s*::\s*(?:transaction|beginTransaction|commit|rollBack)\b/',
        'DB::table' => '/\bDB\s*::\s*table\s*\(/',
        'unlocking' => '/\bunlocking\s*\(/',
        'forceFill' => '/\bforceFill\s*\(/',
        'saveQuietly' => '/\b(?:saveQuietly|deleteQuietly)\s*\(/',
        'withoutEvents' => '/\bwithoutEvents\s*\(/',
        'runWithout' => '/\brunWithout\s*\(/',
        'withoutGlobalScope' => '/\bwithoutGlobalScopes?\s*\(/',
        'lockForUpdate' => '/\blockForUpdate\s*\(/',
        'sharedLock' => '/\bsharedLock\s*\(/',
        'completeAfterSubmission' => '/\bcompleteAfterSubmission\b/',
        'markInProgressByWorkSession' => '/\bmarkInProgressByWorkSession\b/',
        'storeSignedConfirmationPayment' => '/\bstore(?:Signed|Confirmation|Payment)\w*\s*\(/',
        'DB::connection' => '/\bDB\s*::\s*connection\s*\(/',
        'DB::statement' => '/\bDB\s*::\s*(?:statement|unprepared|affectingStatement|insert|update|delete)\s*\(/',
        'dynamic-call' => '/->\s*(?:\{|\$\w+\s*\()/',
        'call_user_func' => '/\bcall_user_func(?:_array)?\s*\(/',
    ];

    /** Rujukan perintah demo di artefak deploy dan seeder: tidak boleh ada (data contoh tidak boleh jalan otomatis). */
    private const DEMO_COMMAND_REFERENCE = '/demo\s*:\s*seed/i';

    /**
     * Tulisan model langsung yang sah, per berkas; potongan ini dibuang sebelum pemindaian. Semua selain itu
     * di `app/Support/DemoData` ditolak.
     *
     * @var array<string, list<string>>
     */
    private const ALLOWED_WRITES = [
        self::MASTER_STEP => ['/\b(?:Location|MasterItem|Borrower)\s*::\s*query\s*\(\s*\)\s*->\s*create\s*\(/'],
        self::ASSET_STEP => ['/\bnew\s+AssetDraft\s*\(/', '/\$draft\s*->\s*save\s*\(/', '/\$draft\s*->\s*delete\s*\(/'],
        self::MAINTENANCE_STEP => ['/\$this\s*->\s*schedules\s*->\s*save\s*\(/'],
    ];

    private const SENSITIVE_NAME = '/\$\w*(?:token|hash|secret|password)\w*/i';

    private const SEEDER_REFERENCE = '/\bDemoDataSeeder\b|\bApp\\\\Support\\\\DemoData\b|\bDemoGate\b|\bDemoCatalog\b/';

    private function withoutComments(string $code): string
    {
        $out = '';

        foreach (token_get_all($code) as $token) {
            if (is_array($token)) {
                if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                    continue;
                }

                $out .= $token[1];
            } else {
                $out .= $token;
            }
        }

        return $out;
    }

    /**
     * @return array<string, string> jalur relatif terhadap `app/` => kode tanpa komentar
     */
    private function demoSources(): array
    {
        $sources = [];

        foreach (File::allFiles(app_path('Support/DemoData')) as $file) {
            if ($file->getExtension() === 'php') {
                $sources['Support/DemoData/'.str_replace('\\', '/', $file->getRelativePathname())] = $this->withoutComments((string) file_get_contents($file->getPathname()));
            }
        }

        foreach ([self::SEEDER, self::GATE, self::MASTER_STEP, self::ASSET_STEP, self::MAINTENANCE_STEP] as $known) {
            $this->assertArrayHasKey($known, $sources, 'Pemindaian diam-diam kosong.');
        }

        return $sources;
    }

    /**
     * @return list<string>
     */
    private function fixtureLines(string $name): array
    {
        $lines = file(base_path('tests/Fixtures/DemoGuards/'.$name.'.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $this->assertNotFalse($lines);

        $lines = array_values(array_filter($lines, fn (string $line): bool => ! str_starts_with($line, '//')));
        $this->assertNotSame([], $lines, "Fixture {$name} tidak boleh kosong.");

        return $lines;
    }

    /**
     * @param  array<string, string>  $patterns
     * @return list<string> label pola yang cocok
     */
    private function hits(string $code, array $patterns): array
    {
        return array_keys(array_filter($patterns, fn (string $pattern): bool => preg_match($pattern, $code) === 1));
    }

    /**
     * Setiap baris fixture tertangkap SETIDAKNYA satu pola, dan gabungannya mencakup SEMUA pola.
     *
     * @param  array<string, string>  $patterns
     */
    private function assertFixtureCoversEveryPattern(string $fixture, array $patterns): void
    {
        $covered = [];

        foreach ($this->fixtureLines($fixture) as $line) {
            $hits = $this->hits($line, $patterns);
            $this->assertNotSame([], $hits, "Baris fixture {$fixture} tidak tertangkap: {$line}");
            $covered = [...$covered, ...$hits];
        }

        $expected = array_keys($patterns);
        sort($expected);
        $covered = array_values(array_unique($covered));
        sort($covered);

        $this->assertSame($expected, $covered, "Fixture {$fixture} harus punya kontrol positif untuk SETIAP pola.");
    }

    /**
     * Pelanggaran tulisan model langsung pada `$code` milik berkas `$relative` (setelah potongan sah dibuang).
     *
     * @return list<string>
     */
    private function writeViolations(string $relative, string $code): array
    {
        foreach (self::ALLOWED_WRITES[$relative] ?? [] as $allowed) {
            $code = (string) preg_replace($allowed, '', $code);
        }

        return $this->hits($code, [
            'write-call' => '/->\s*(?:'.self::WRITE_METHODS.')\s*\(/',
            'static-write' => '/\b[A-Z]\w*\s*::\s*(?:'.self::WRITE_METHODS.')\s*\(/',
            'new-model' => '/\bnew\s+(?:'.implode('|', $this->modelNames()).')\b/',
        ]);
    }

    /**
     * @return list<string>
     */
    private function modelNames(): array
    {
        $names = [];

        foreach (File::files(app_path('Models')) as $file) {
            if ($file->getExtension() === 'php') {
                $names[] = $file->getFilenameWithoutExtension();
            }
        }

        $this->assertContains('Asset', $names, 'Daftar model terbaca.');
        $this->assertContains('AssetDraft', $names);

        return $names;
    }

    public function test_ds1_the_command_only_collects_options_and_prints(): void
    {
        $code = $this->withoutComments((string) file_get_contents(app_path(self::COMMAND)));

        $this->assertNotSame('', $code);
        $this->assertSame([], $this->hits($code, self::COMMAND_FORBIDDEN), 'Perintah tidak boleh membaca atau menulis data sendiri.');
        $this->assertStringContainsString('DemoDataSeeder', $code, 'Perintah memanggil penulis.');
        $this->assertStringContainsString('DemoGate::allows()', $code, 'Pintu dicek SEBELUM penulis dipanggil.');
        $this->assertLessThan(strpos($code, '$seeder->run()'), strpos($code, 'DemoGate::allows()'));
    }

    public function test_ds1_the_guard_patterns_catch_known_violations_and_pass_clean_code(): void
    {
        $this->assertFixtureCoversEveryPattern('command-violations', self::COMMAND_FORBIDDEN);

        foreach ($this->fixtureLines('command-clean') as $line) {
            $this->assertSame([], $this->hits($line, self::COMMAND_FORBIDDEN), "Kode bersih tertangkap: {$line}");
        }
    }

    public function test_ds2_only_the_command_and_the_demo_directory_mention_the_demo_writer(): void
    {
        $mentions = [];
        $scanned = 0;

        foreach (File::allFiles(app_path()) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $scanned++;
            $name = str_replace('\\', '/', $file->getRelativePathname());

            if (preg_match(self::SEEDER_REFERENCE, $this->withoutComments((string) file_get_contents($file->getPathname()))) === 1
                && ! str_starts_with($name, 'Support/DemoData/')) {
                $mentions[] = $name;
            }
        }

        $this->assertGreaterThan(100, $scanned, 'Pemindaian diam-diam melewatkan app/.');
        sort($mentions);
        $this->assertSame([self::COMMAND, self::PREFLIGHT_PROBE], $mentions, 'Di luar Support/DemoData hanya perintah dan pembaca jejak preflight yang boleh menyebut data contoh.');

        $outside = [];
        $databaseScanned = 0;

        foreach (File::allFiles(base_path('database')) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $databaseScanned++;

            if (preg_match(self::SEEDER_REFERENCE, $this->withoutComments((string) file_get_contents($file->getPathname()))) === 1) {
                $outside[] = str_replace('\\', '/', $file->getRelativePathname());
            }
        }

        $this->assertGreaterThan(50, $databaseScanned, 'Pemindaian diam-diam melewatkan database/.');
        $this->assertSame([], $outside, 'Data contoh tidak boleh ikut db:seed atau migrasi (bisa jalan di produksi).');

        foreach (['routes', 'bootstrap', 'config'] as $directory) {
            foreach (File::allFiles(base_path($directory)) as $file) {
                if ($file->getExtension() === 'php') {
                    $this->assertSame(0, preg_match(self::SEEDER_REFERENCE, $this->withoutComments((string) file_get_contents($file->getPathname()))), "{$directory}/{$file->getRelativePathname()} menyebut data contoh.");
                }
            }
        }
    }

    public function test_ds2_the_preflight_probe_only_reads(): void
    {
        $code = $this->withoutComments((string) file_get_contents(app_path(self::PREFLIGHT_PROBE)));

        $this->assertSame(1, preg_match('/\bDemoCatalog\s*::\s*MARKER\b/', $code), 'Penanda dibaca dari satu sumber.');
        $this->assertSame(0, preg_match('/\bDemoDataSeeder\b|\bDemoGate\b|\bDemoPlanChecker\b|\bApp\\\\Support\\\\DemoData\\\\Steps\b/', $code), 'Pembaca tidak menyebut penulis atau pintu data contoh.');
        $this->assertSame(0, preg_match('/->\s*(?:'.self::WRITE_METHODS.')\s*\(/', $code), 'Pembaca tidak menulis (metode).');
        $this->assertSame(0, preg_match('/\b[A-Z]\w*\s*::\s*(?:'.self::WRITE_METHODS.')\s*\(/', $code), 'Pembaca tidak menulis (statis).');

        foreach (self::WRITER_FORBIDDEN as $label => $pattern) {
            $this->assertSame(0, preg_match($pattern, $code), "Pembaca memuat pola terlarang: {$label}");
        }

        // Skema juga tidak boleh disentuh, dan satu-satunya anggota penyedia akun yang boleh disebut adalah `demoEmails`.
        $this->assertSame(0, preg_match('/\bSchema\s*::\s*(?:drop\w*|create|table|rename\w*)\s*\(/', $code), 'Pembaca tidak mengubah skema.');
        $this->assertSame(0, preg_match('/\bInitialAccountProvisioner\s*::\s*(?!demoEmails\b)/', $code), 'Pembaca hanya boleh menyebut demoEmails() dari penyedia akun.');
        $this->assertSame(0, preg_match('/->\s*(?:bootstrapAdmin|provisionStagingAccounts)\b/', $code), 'Pembaca tidak memanggil penulis akun.');

        $facts = $this->withoutComments((string) file_get_contents(app_path('Support/Deploy/SampleDataFacts.php')));
        $this->assertSame(0, preg_match('/\bInitialAccountProvisioner\b|\bDemoCatalog\b|\bDB\s*::|\bSchema\s*::|::\s*query\s*\(/', $facts), 'Berkas fakta hanya membawa angka.');
    }

    public function test_ds2_the_reference_pattern_catches_seeder_calls(): void
    {
        foreach ($this->fixtureLines('seeder-references') as $line) {
            $this->assertSame(1, preg_match(self::SEEDER_REFERENCE, $line), "Rujukan tidak tertangkap: {$line}");
        }

        $this->assertSame(0, preg_match(self::SEEDER_REFERENCE, '$this->call(PartnerSeeder::class);'));
    }

    public function test_ds2_no_deploy_artifact_or_seeder_runs_the_demo_command(): void
    {
        $files = [base_path('composer.json'), base_path('package.json')];
        $workflows = glob(base_path('.github/workflows/*.yml')) ?: [];
        $scripts = glob(base_path('scripts/deploy/*')) ?: [];
        $seeders = [];

        foreach (File::allFiles(database_path('seeders')) as $file) {
            $seeders[] = $file->getPathname();
        }

        // Pemindaian tidak boleh diam-diam kosong: workflow tests + deploy, skrip remote + build-package, seeder nyata.
        $this->assertGreaterThanOrEqual(2, count($workflows));
        $this->assertGreaterThanOrEqual(2, count($scripts));
        $this->assertGreaterThan(5, count($seeders));
        $this->assertFileExists($files[0]);
        $this->assertFileExists($files[1]);

        foreach ([...$files, ...$workflows, ...$scripts, ...$seeders] as $path) {
            $this->assertSame(0, preg_match(self::DEMO_COMMAND_REFERENCE, (string) file_get_contents($path)), basename($path).' menjalankan atau menyebut demo:seed; data contoh tidak boleh jalan otomatis (deploy, seeder, skrip composer).');
        }
    }

    public function test_ds2_the_command_reference_pattern_catches_known_forms(): void
    {
        foreach ($this->fixtureLines('deploy-references') as $line) {
            $this->assertSame(1, preg_match(self::DEMO_COMMAND_REFERENCE, $line), "Rujukan tidak tertangkap: {$line}");
        }

        $this->assertSame(0, preg_match(self::DEMO_COMMAND_REFERENCE, '"$PHP_BIN" artisan db:seed --force && "$PHP_BIN" artisan users:staging-accounts'));
    }

    public function test_ds3_the_demo_code_does_not_bypass_the_official_writers(): void
    {
        foreach ($this->demoSources() as $name => $code) {
            $this->assertSame([], $this->hits($code, self::WRITER_FORBIDDEN), "{$name} melewati penulis tunggal.");
        }
    }

    public function test_ds3_direct_model_writes_exist_only_where_allowed(): void
    {
        $sources = $this->demoSources();

        foreach ($sources as $name => $code) {
            $this->assertSame([], $this->writeViolations($name, $code), "{$name}: tulisan model langsung di luar izin.");
        }

        // Kontrol positif: potongan yang diizinkan memang ADA (izin tidak basi) dan tanpa izin akan tertangkap.
        foreach (self::ALLOWED_WRITES as $name => $patterns) {
            foreach ($patterns as $allowed) {
                $this->assertSame(1, preg_match($allowed, $sources[$name]), "Izin tidak terpakai di {$name}: {$allowed}");
            }

            $this->assertNotSame([], $this->hits($sources[$name], [
                'write-call' => '/->\s*(?:'.self::WRITE_METHODS.')\s*\(/',
                'new-model' => '/\bnew\s+(?:'.implode('|', $this->modelNames()).')\b/',
            ]), "Tanpa izin, {$name} harus tertangkap.");
        }

        // Pembuatan model langsung hanya di dua tahap: master (Location, MasterItem, Borrower) dan draft.
        $this->assertSame(3, preg_match_all('/\b(?:Location|MasterItem|Borrower)\s*::\s*query\s*\(\s*\)\s*->\s*create\s*\(/', $sources[self::MASTER_STEP]));
        $this->assertSame(1, preg_match_all('/\bnew\s+AssetDraft\s*\(/', $sources[self::ASSET_STEP]));
    }

    public function test_ds3_the_guard_patterns_catch_known_violations(): void
    {
        $this->assertFixtureCoversEveryPattern('writer-violations', self::WRITER_FORBIDDEN);

        // Penulisan model langsung di berkas tanpa izin (tahap gerak) tertangkap; izin per berkas tidak bocor ke berkas lain.
        foreach ($this->fixtureLines('creation-violations') as $line) {
            $this->assertNotSame([], $this->writeViolations('Support/DemoData/Steps/DemoMovementStep.php', $line), "Tidak tertangkap: {$line}");
        }

        $this->assertNotSame([], $this->writeViolations(self::ASSET_STEP, 'Location::query()->create([]);'), 'Izin Location hanya di tahap master.');
        $this->assertNotSame([], $this->writeViolations(self::MASTER_STEP, '$draft->save();'), 'Izin draft hanya di tahap aset.');
        $this->assertNotSame([], $this->writeViolations(self::MASTER_STEP, 'Asset::query()->create([]);'), 'Aset tidak boleh dibuat langsung di tahap master.');
        $this->assertSame([], $this->writeViolations(self::MASTER_STEP, 'Borrower::query()->create([]);'));
        $this->assertSame([], $this->writeViolations(self::ASSET_STEP, '$draft = new AssetDraft([]); $draft->save(); $draft->delete();'));
        $this->assertSame([], $this->writeViolations('Support/DemoData/DemoResult.php', '$this->created($code, "aset"); $x = new DemoRun($today);'), 'Nama mirip (created, DemoRun) tidak salah tangkap.');
    }

    public function test_ds3_only_the_gate_mentions_the_account_writer_in_the_demo_directory(): void
    {
        $mentions = array_keys(array_filter($this->demoSources(), fn (string $code): bool => str_contains($code, 'InitialAccountProvisioner')));

        $this->assertSame([self::GATE], $mentions, 'Hanya pintu yang membaca pintu akun latihan; data contoh tidak menulis akun.');
    }

    public function test_ds4_no_secret_named_variable_exists_in_the_demo_directory(): void
    {
        foreach ($this->demoSources() as $name => $code) {
            $this->assertSame(0, preg_match(self::SENSITIVE_NAME, $code), "{$name} memuat variabel bernama token/hash/secret/password.");
        }

        foreach ($this->fixtureLines('sensitive-names') as $line) {
            $this->assertSame(1, preg_match(self::SENSITIVE_NAME, $line), "Tidak tertangkap: {$line}");
        }

        $this->assertSame(0, preg_match(self::SENSITIVE_NAME, '$tenant = $this->tenant; $result = $seeder->run();'));
    }
}
