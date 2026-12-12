<?php

namespace Tests\Feature\Users;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Penjaga statis penulis akun awal (jalur D, checkpoint D.2, G-356): `InitialAccountProvisioner` adalah
 * satu-satunya penulis Admin pertama dan akun latihan, dan ia menulis role HANYA lewat `TenantRoleAssignment::grant()`.
 * Dipindai (kode tanpa komentar):
 *  - G1: kedua perintah (`BootstrapAdmin`, `StagingAccounts`) tidak memuat model akun/role/tenant, `DB::`,
 *    penulisan model (`->create(`, `->update(`, `->save(`), kunci, atau hash: semua tulisan di penulis;
 *  - G2: penulis tidak menulis `user_tenant_roles`/`user_tenant_role_events` sendiri (tanpa `DB::table(`,
 *    `UserTenantRoleEvent`, penulisan massal) dan hanya memanggil `->assignments->grant(`;
 *  - G3: pintu kunci memakai KUNCI UTAMA saja (`lockForUpdate()->find(`), tanpa `where(...)->lockForUpdate()`;
 *  - G4: di seluruh `app/`, hanya kedua perintah, penulis, dan pintu data contoh (`DemoGate`, pembaca saja) yang menyebut
 *    `InitialAccountProvisioner`.
 * Batas: pemindaian teks; rantai dinamis tidak terjaring dan ditutup lewat review.
 */
class InitialAccountSingleWriterGuardTest extends TestCase
{
    private const PROVISIONER = 'Support/Users/InitialAccountProvisioner.php';

    private const COMMANDS = ['Console/Commands/BootstrapAdmin.php', 'Console/Commands/StagingAccounts.php'];

    /**
     * Pintu data contoh staging (jalur D, D.3d, G-360): `DemoGate` HANYA memanggil `InitialAccountProvisioner::demoAccountsAllowed()`
     * (pembaca pintu akun latihan, satu sumber aturan flag dan lingkungan); ia tidak menulis akun. Ditambahkan SADAR; penjaga
     * `DemoDataGuardTest::test_ds3_only_the_gate_mentions_the_account_writer_in_the_demo_directory` mengunci bahwa di
     * `app/Support/DemoData` hanya berkas ini yang menyebut penulis akun.
     */
    private const DEMO_GATE = 'Support/DemoData/DemoGate.php';

    /**
     * Pembaca jejak data contoh untuk `deploy:preflight` butir 15 (D.4c, G-365): HANYA memanggil
     * `InitialAccountProvisioner::demoEmails()` (daftar surel akun latihan, satu sumber) dan tidak menulis akun. Ditambahkan
     * SADAR; `DemoDataGuardTest::test_ds2_the_preflight_probe_only_reads` mengunci bahwa berkas itu tidak menulis.
     */
    private const PREFLIGHT_PROBE = 'Support/Deploy/SampleDataProbe.php';

    /** Berkas yang boleh menyebut penulis (kelas pengecualian hanya memakainya di docblock, yang dibuang pemindai). */
    private const MAY_MENTION_PROVISIONER = [self::PROVISIONER, ...self::COMMANDS, self::DEMO_GATE, self::PREFLIGHT_PROBE];

    private const COMMAND_FORBIDDEN = [
        '/\b(?:User|UserTenantRole|UserTenantRoleEvent|Role|Tenant)\s*::/',
        '/\bDB\s*::/',
        '/->\s*(?:create|forceCreate|update|save|saveQuietly|delete|forceDelete|insert|upsert|updateOrCreate|firstOrCreate)\s*\(/',
        '/lockForUpdate|sharedLock/',
        '/\bHash\s*::|\bbcrypt\s*\(/',
    ];

    private const WRITER_FORBIDDEN = [
        '/DB\s*::\s*table\s*\(/',
        '/\bUserTenantRoleEvent\b/',
        '/\bUserTenantRole\s*::\s*(?:create|forceCreate|insert|upsert|updateOrCreate|firstOrCreate|query\s*\(\s*\)\s*->\s*(?:create|forceCreate|insert|update|delete|upsert))/',
        '/\bnew\s+UserTenantRole\b/',
        '/\bRole\s*::\s*(?:create|forceCreate|query\s*\(\s*\)\s*->\s*(?:create|forceCreate|update|delete|insert|upsert))/',
        '/->\s*(?:saveQuietly|deleteQuietly)\s*\(|\bwithoutEvents\s*\(/',
        '/->\s*(?:revoke|changeRole)\s*\(/',
    ];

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
     * @param  list<string>  $patterns
     * @return list<string> pola yang cocok
     */
    private function hits(string $code, array $patterns): array
    {
        return array_values(array_filter($patterns, fn (string $pattern): bool => preg_match($pattern, $code) === 1));
    }

    private function appCode(string $relative): string
    {
        return $this->withoutComments((string) file_get_contents(app_path($relative)));
    }

    /**
     * Pola kunci yang dilarang: kunci lewat `where(...)` (gap lock, deadlock antar operator) dan kunci selain
     * lewat kunci utama `find(`.
     */
    private function lockViolations(string $code): array
    {
        $hits = [];

        if (preg_match('/->\s*where\w*\s*\([^;]*->\s*lockForUpdate\s*\(/s', $code) === 1) {
            $hits[] = 'where(...)->lockForUpdate()';
        }

        preg_match_all('/lockForUpdate\s*\(\s*\)\s*->\s*(\w+)/', $code, $matches);

        foreach ($matches[1] as $next) {
            if (! in_array($next, ['find', 'findOrFail'], true)) {
                $hits[] = "lockForUpdate()->{$next}";
            }
        }

        return $hits;
    }

    public function test_g1_the_commands_only_collect_input_and_print_output(): void
    {
        foreach (self::COMMANDS as $relative) {
            $code = $this->appCode($relative);

            $this->assertNotSame('', $code, "Berkas {$relative} harus terbaca.");
            $this->assertSame([], $this->hits($code, self::COMMAND_FORBIDDEN), "{$relative} tidak boleh menulis atau mengunci sendiri.");
            $this->assertStringContainsString('InitialAccountProvisioner', $code);
        }
    }

    public function test_g2_the_writer_writes_roles_only_through_the_grant_gate(): void
    {
        $code = $this->appCode(self::PROVISIONER);

        $this->assertSame([], $this->hits($code, self::WRITER_FORBIDDEN));
        $this->assertStringContainsString('->assignments->grant(', $code, 'Pemberian role lewat TenantRoleAssignment::grant().');
        $this->assertSame(0, preg_match('/->\s*assignments\s*->\s*(?!grant\s*\()/', $code), 'Hanya grant() yang dipanggil pada penulis role.');
    }

    public function test_g3_the_admin_role_is_locked_through_the_primary_key_only(): void
    {
        $code = $this->appCode(self::PROVISIONER);

        $this->assertSame([], $this->lockViolations($code));
        $this->assertSame(1, preg_match_all('/Role::query\(\)->lockForUpdate\(\)->find\(/', $code), 'Tepat satu pintu kunci role.');
    }

    public function test_g4_only_the_commands_the_writer_and_the_demo_gate_mention_the_writer(): void
    {
        $scanned = [];
        $mentions = [];

        foreach (File::allFiles(app_path()) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $name = str_replace('\\', '/', $file->getRelativePathname());
            $scanned[] = $name;

            if (str_contains($this->appCode($name), 'InitialAccountProvisioner')) {
                $mentions[] = $name;
            }
        }

        sort($mentions);
        $expected = self::MAY_MENTION_PROVISIONER;
        sort($expected);

        $this->assertContains(self::PROVISIONER, $scanned, 'Pemindaian diam-diam melewatkan penulis.');
        $this->assertSame($expected, $mentions);
    }

    public function test_the_guard_patterns_catch_known_violations_and_pass_clean_code(): void
    {
        // Kontrol positif: potongan jahat tertangkap pola masing-masing.
        $commandBad = [
            'User::query()->create([])' => 0,
            'DB::transaction(fn () => 1)' => 1,
            '$user->update([])' => 2,
            'Role::query()->lockForUpdate()->find(1)' => 3,
            'Hash::make($p)' => 4,
        ];

        foreach ($commandBad as $snippet => $index) {
            $this->assertContains(self::COMMAND_FORBIDDEN[$index], $this->hits($snippet.';', self::COMMAND_FORBIDDEN), $snippet);
        }

        foreach ([
            "DB::table('user_tenant_roles')->insert([])",
            'UserTenantRoleEvent::create([])',
            'UserTenantRole::query()->create([])',
            'new UserTenantRole()',
            'Role::query()->update([])',
            '$user->saveQuietly()',
            '$this->assignments->revoke($u, $t, $a)',
        ] as $snippet) {
            $this->assertNotSame([], $this->hits($snippet.';', self::WRITER_FORBIDDEN), $snippet);
        }

        $this->assertNotSame([], $this->lockViolations('Role::query()->where("code", "admin")->lockForUpdate()->first();'));
        $this->assertNotSame([], $this->lockViolations('Role::query()->lockForUpdate()->get();'));
        $this->assertSame([], $this->lockViolations('Role::query()->lockForUpdate()->find($id);'));

        // Kontrol negatif: kode bersih lolos.
        $this->assertSame([], $this->hits('$this->assignments->grant($a, $t, $r, $a, $n);', self::WRITER_FORBIDDEN));
        $this->assertSame([], $this->hits('$this->components->info("x");', self::COMMAND_FORBIDDEN));
    }
}
