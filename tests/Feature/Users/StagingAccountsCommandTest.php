<?php

namespace Tests\Feature\Users;

use App\Exceptions\InitialAccountException;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Models\UserTenantRoleEvent;
use App\Support\Authorization\AbilityResolver;
use App\Support\Authorization\TenantRoleAssignment;
use App\Support\Console\SecretInput;
use App\Support\Tenancy\TenantContext;
use App\Support\Users\InitialAccountProvisioner;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsInitialAccounts;
use Tests\Concerns\CapturesLogRecords;
use Tests\TestCase;

/**
 * `users:staging-accounts` (jalur D, checkpoint D.2, G-356 Q1-Q2; katalog T21 sampai T26): tujuh akun latihan,
 * satu per role, dibuat hanya lewat `InitialAccountProvisioner` + `TenantRoleAssignment::grant()`. Pemetaan
 * yang dipakai test ditulis LITERAL di sini (bukan dibaca dari konstanta kelas yang diuji). Dua pintu
 * ({@see StagingAccountsGateTest}) dibuka di `setUp()`.
 */
class StagingAccountsCommandTest extends TestCase
{
    use BuildsInitialAccounts, CapturesLogRecords, RefreshDatabase;

    /** Pemetaan baku: email => [kode tenant => kode role]. */
    private const EXPECTED = [
        'admin@parokisaya.com' => ['AG' => 'admin', 'JP' => 'admin', 'SY' => 'admin'],
        'inventaris@parokisaya.com' => ['SY' => 'inventaris'],
        'sarpras@parokisaya.com' => ['SY' => 'sarpras'],
        'bendahara@parokisaya.com' => ['SY' => 'bendahara'],
        'sekretariat@parokisaya.com' => ['SY' => 'sekretariat'],
        'romo@parokisaya.com' => ['SY' => 'romo'],
        'auditor@parokisaya.com' => ['SY' => 'auditor'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareAccountWorld();
        $this->useEnvironment('staging');
        config(['inventory.demo_accounts.enabled' => true]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array{0: int, 1: string}
     */
    private function runStaging(string $password, array $extra = []): array
    {
        $this->stubStdin($password."\n");

        return $this->runCommand('users:staging-accounts', ['--password-stdin' => true, ...$extra]);
    }

    /**
     * Pemetaan akun latihan seperti yang tersimpan: email => [kode tenant => kode role].
     *
     * @return array<string, array<string, string>>
     */
    private function storedMap(): array
    {
        $map = [];

        foreach (UserTenantRole::query()->with(['user', 'tenant', 'role'])->get() as $row) {
            $map[$row->user->email][$row->tenant->code] = $row->role->code;
        }

        foreach ($map as &$byTenant) {
            ksort($byTenant);
        }

        unset($byTenant);
        ksort($map);

        return $map;
    }

    /**
     * Hapus satu akun seutuhnya (event, role, pengguna): keadaan "akun itu belum pernah ada".
     */
    private function purgeAccount(string $email): void
    {
        $user = User::query()->where('email', $email)->firstOrFail();
        DB::table('user_tenant_role_events')->where('user_id', $user->id)->delete();
        DB::table('user_tenant_roles')->where('user_id', $user->id)->delete();
        $user->forceDelete();
    }

    /**
     * @return array<string, string> email => hash
     */
    private function hashes(): array
    {
        return User::query()->withTrashed()->orderBy('email')->pluck('password', 'email')->all();
    }

    // ---------------------------------------------------------------- T21

    public function test_t21_the_seven_accounts_are_created_with_the_documented_roles_and_tenants(): void
    {
        $password = $this->demoPassword();

        [$exit] = $this->runStaging($password);

        $this->assertSame(0, $exit);
        $expected = self::EXPECTED;
        ksort($expected);
        $this->assertSame(array_keys($expected), User::query()->orderBy('email')->pluck('email')->all(), 'Himpunan email persis tujuh.');
        $this->assertSame($expected, $this->storedMap());
        $this->assertSame(['users' => 7, 'roles' => 9, 'events' => 9], $this->accountCounts());

        $admin = User::query()->where('email', 'admin@parokisaya.com')->firstOrFail();

        foreach (User::query()->get() as $user) {
            $this->assertFalse($user->must_change_password, 'Pengecualian K-4 khusus staging (G-356 Q2).');
            $this->assertTrue($user->is_active);
            $this->assertTrue(Hash::check($password, $user->password));
        }

        foreach (UserTenantRole::query()->get() as $row) {
            $this->assertSame($admin->id, $row->granted_by, 'Pelaku semua pemberian role = Admin latihan.');
        }

        foreach (UserTenantRoleEvent::query()->get() as $event) {
            $this->assertSame('granted', $event->event);
            $this->assertSame($admin->id, $event->actor_id);
            $this->assertSame('Akun latihan, dibuat lewat users:staging-accounts.', $event->note);
        }

        // Kapabilitas tiap role di SY persis sama dengan matriks kewenangan (rantai role -> permissions).
        app(TenantContext::class)->set($this->tenantOf('SY'), remember: false);
        $matrix = RolePermissionSeeder::matrix();

        foreach (self::EXPECTED as $email => $byTenant) {
            $user = User::query()->where('email', $email)->firstOrFail();
            $this->assertEqualsCanonicalizing($matrix[$byTenant['SY']], app(AbilityResolver::class)->abilities($user), "Kapabilitas {$email} di SY.");
        }

        // Admin memegang role admin di JP dan AG juga.
        foreach (['JP', 'AG'] as $code) {
            app(TenantContext::class)->set($this->tenantOf($code), remember: false);
            $this->assertEqualsCanonicalizing($matrix['admin'], app(AbilityResolver::class)->abilities($admin), "Kapabilitas admin di {$code}.");
        }
    }

    public function test_t21b_the_interactive_prompt_path_also_creates_the_accounts(): void
    {
        $password = $this->demoPassword();
        $this->fakePwned();
        // STDIN proses test bukan terminal; prompt sungguhan (expectsQuestion) butuh pembaca yang mengaku terminal.
        $this->stubStdin(null);

        $this->artisan('users:staging-accounts')
            ->expectsQuestion(SecretInput::PROMPT_PASSWORD, $password)
            ->expectsQuestion(SecretInput::PROMPT_CONFIRMATION, $password)
            ->doesntExpectOutputToContain($password)
            ->assertExitCode(0);

        $this->assertSame(['users' => 7, 'roles' => 9, 'events' => 9], $this->accountCounts());
    }

    // ---------------------------------------------------------------- T22

    public function test_t22_running_again_writes_nothing(): void
    {
        $password = $this->demoPassword();
        $this->runStaging($password);
        $counts = $this->accountCounts();
        $hashes = $this->hashes();

        [$exit, $output] = $this->runStaging($this->demoPassword());

        $this->assertSame(0, $exit);
        $this->assertSame($counts, $this->accountCounts());
        $this->assertSame($hashes, $this->hashes(), 'Tanpa --reset-passwords kata sandi akun yang ada tidak disentuh.');
        $this->assertMatchesRegularExpression('/Dibuat\s*\.*\s*0/', $output);
    }

    public function test_t22b_a_partial_state_creates_only_the_missing_accounts(): void
    {
        $password = $this->demoPassword();
        $this->runStaging($password);
        $before = $this->hashes();

        // Hapus bendahara@ seutuhnya (event, role, pengguna) -- keadaan "sebagian belum ada".
        $this->purgeAccount('bendahara@parokisaya.com');
        $this->assertSame(6, User::query()->count());

        [$exit] = $this->runStaging($password);

        $this->assertSame(0, $exit);
        $this->assertSame(['users' => 7, 'roles' => 9, 'events' => 9], $this->accountCounts());
        $after = $this->hashes();
        unset($before['bendahara@parokisaya.com'], $after['bendahara@parokisaya.com']);
        $this->assertSame($before, $after, 'Enam akun lain tidak disentuh.');
        $this->assertTrue(Hash::check($password, $this->hashes()['bendahara@parokisaya.com']));
    }

    // ---------------------------------------------------------------- T23

    public function test_t23a_an_account_with_a_different_role_stops_the_command_without_writing(): void
    {
        $romo = User::factory()->create(['email' => 'romo@parokisaya.com']);
        app(TenantRoleAssignment::class)->grant($romo, $this->tenantOf('SY'), $this->roleOf('auditor'), $romo);
        $before = $this->accountCounts();

        [$exit, $output] = $this->runStaging($this->demoPassword());

        $this->assertSame(1, $exit);
        $this->assertSame($before, $this->accountCounts(), 'Enam akun lain tidak dibuat dan role romo tidak ditimpa.');
        $this->assertStringContainsString('romo@parokisaya.com', $output);
        $this->assertSame('auditor', UserTenantRole::query()->where('user_id', $romo->id)->with('role')->firstOrFail()->role->code);
    }

    public function test_t23b_an_account_with_the_wrong_tenant_set_stops_the_command(): void
    {
        // admin@ hanya di SY, padahal pemetaan menuntut SY, JP, dan AG.
        $admin = User::factory()->create(['email' => 'admin@parokisaya.com']);
        app(TenantRoleAssignment::class)->grant($admin, $this->tenantOf('SY'), $this->roleOf('admin'), $admin);
        $before = $this->accountCounts();

        [$exit, $output] = $this->runStaging($this->demoPassword());

        $this->assertSame(1, $exit);
        $this->assertSame($before, $this->accountCounts());
        $this->assertStringContainsString('admin@parokisaya.com', $output);
    }

    public function test_t23c_a_soft_deleted_account_stops_the_command(): void
    {
        // Role dan tenant-nya SUDAH persis pemetaan: satu-satunya yang menyimpang adalah penghapusan lunak.
        $sarpras = User::factory()->create(['email' => 'sarpras@parokisaya.com']);
        app(TenantRoleAssignment::class)->grant($sarpras, $this->tenantOf('SY'), $this->roleOf('sarpras'), $sarpras);
        $sarpras->delete();
        $before = $this->accountCounts();

        [$exit, $output] = $this->runStaging($this->demoPassword());

        $this->assertSame(1, $exit);
        $this->assertSame($before, $this->accountCounts());
        $this->assertStringContainsString('sarpras@parokisaya.com', $output);
    }

    public function test_t23d_a_reset_does_not_override_a_conflict(): void
    {
        $romo = User::factory()->create(['email' => 'romo@parokisaya.com']);
        $hash = $romo->password;
        app(TenantRoleAssignment::class)->grant($romo, $this->tenantOf('SY'), $this->roleOf('auditor'), $romo);

        [$exit] = $this->runStaging($this->demoPassword(), ['--reset-passwords' => true]);

        $this->assertSame(1, $exit);
        $this->assertSame($hash, $romo->fresh()->password);
        $this->assertSame(1, User::query()->count());
    }

    // ---------------------------------------------------------------- T24

    public function test_t24_reset_passwords_changes_only_the_seven_hashes_and_never_roles(): void
    {
        $this->runStaging($this->demoPassword());
        $stranger = User::factory()->create(['email' => 'orang.lain@paroki.test']);
        $strangerHash = $stranger->password;
        $counts = $this->accountCounts();
        $map = $this->storedMap();

        // Akun latihan yang "rusak": nonaktif dan diwajibkan mengganti sandi; reset harus memulihkannya.
        User::query()->where('email', 'romo@parokisaya.com')->update(['is_active' => false, 'must_change_password' => true]);
        $hashesBefore = $this->hashes();
        $newPassword = $this->demoPassword();

        [$exit] = $this->runStaging($newPassword, ['--reset-passwords' => true]);

        $this->assertSame(0, $exit);
        $this->assertSame($counts, $this->accountCounts());
        $this->assertSame($map, $this->storedMap(), 'Role tidak disentuh.');
        $hashesAfter = $this->hashes();

        foreach (array_keys(self::EXPECTED) as $email) {
            $this->assertNotSame($hashesBefore[$email], $hashesAfter[$email], "{$email}: hash harus berganti.");
            $user = User::query()->where('email', $email)->firstOrFail();
            $this->assertTrue(Hash::check($newPassword, $user->password));
            $this->assertTrue($user->is_active);
            $this->assertFalse($user->must_change_password);
        }

        $this->assertSame($strangerHash, $hashesAfter['orang.lain@paroki.test'], 'Akun lain tidak pernah disentuh.');
        $this->assertSame($strangerHash, $stranger->fresh()->password);
    }

    public function test_t24b_reset_passwords_also_creates_the_missing_account_with_its_role(): void
    {
        $this->runStaging($this->demoPassword());
        $this->purgeAccount('bendahara@parokisaya.com');
        $stranger = User::factory()->create(['email' => 'orang.lain@paroki.test']);
        $strangerHash = $stranger->password;
        $hashesBefore = $this->hashes();
        $this->assertSame(6, User::query()->where('email', 'like', '%@parokisaya.com')->count());
        $newPassword = $this->demoPassword();

        [$exit, $output] = $this->runStaging($newPassword, ['--reset-passwords' => true]);

        $this->assertSame(0, $exit);
        $this->assertSame(['users' => 8, 'roles' => 9, 'events' => 9], $this->accountCounts(), 'Tujuh akun latihan + satu pengguna lain.');
        $this->assertMatchesRegularExpression('/Dibuat\s*\.*\s*1\b/', $output);
        $this->assertMatchesRegularExpression('/Kata sandi diganti\s*\.*\s*6\b/', $output);

        $expected = self::EXPECTED;
        ksort($expected);
        $this->assertSame($expected, $this->storedMap(), 'Akun ke-7 dibuat lengkap dengan role dan tenant yang benar.');

        $hashesAfter = $this->hashes();

        foreach (array_keys(self::EXPECTED) as $email) {
            $user = User::query()->where('email', $email)->firstOrFail();
            $this->assertTrue(Hash::check($newPassword, $user->password), $email);
            $this->assertFalse($user->must_change_password);
            $this->assertTrue($user->is_active);

            if ($email !== 'bendahara@parokisaya.com') {
                $this->assertNotSame($hashesBefore[$email], $hashesAfter[$email], "{$email}: hash enam akun yang ada berganti.");
            }
        }

        $bendahara = User::query()->where('email', 'bendahara@parokisaya.com')->firstOrFail();
        $event = UserTenantRoleEvent::query()->where('user_id', $bendahara->id)->sole();
        $this->assertSame('granted', $event->event);
        $this->assertSame(User::query()->where('email', 'admin@parokisaya.com')->value('id'), $event->actor_id);
        $this->assertSame($strangerHash, $hashesAfter['orang.lain@paroki.test'], 'Pengguna lain tidak disentuh.');
    }

    public function test_t28b_a_non_concurrency_database_error_exits_one_without_leaking_the_query(): void
    {
        $records = $this->captureLogRecords();
        $hash = null;

        User::creating(function (User $user) use (&$hash): void {
            $hash = $user->password;
            DB::table('users')->insert(['id' => (string) Str::uuid(), 'name' => 'Penyusup', 'email' => $user->email, 'password' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        });

        [$exit, $output] = $this->runStaging($this->demoPassword());

        $this->assertSame(1, $exit, 'Kegagalan non-konkurensi tidak dilempar ulang.');
        $this->assertMatchesRegularExpression('/SQLSTATE \S+/', $output);
        $this->assertIsString($hash);
        $this->assertSame(['users' => 0, 'roles' => 0, 'events' => 0], $this->accountCounts());

        $logged = (string) json_encode(array_map(fn ($record): array => $record->toArray(), $records->getRecords()), JSON_PARTIAL_OUTPUT_ON_ERROR);

        foreach ([$output, $logged] as $surface) {
            $surface = strtolower($surface);
            $this->assertStringNotContainsString(strtolower((string) $hash), $surface);
            $this->assertStringNotContainsString('@parokisaya.com', $surface);
            $this->assertStringNotContainsString('insert into', $surface);
        }
    }

    // ---------------------------------------------------------------- T25

    public function test_t25a_a_seven_character_password_is_refused(): void
    {
        $short = 'lt'.bin2hex(random_bytes(2)).'x';
        $this->assertSame(7, strlen($short));

        [$exit, $output] = $this->runStaging($short);

        $this->assertSame(1, $exit);
        $this->assertSame(['users' => 0, 'roles' => 0, 'events' => 0], $this->accountCounts());
        $this->assertStringContainsString('Minimal 8 karakter', $output);
        $this->assertStringNotContainsString($short, $output);
    }

    public function test_t25b_an_eight_character_password_is_accepted(): void
    {
        $edge = 'lt'.bin2hex(random_bytes(3));
        $this->assertSame(8, strlen($edge));

        [$exit] = $this->runStaging($edge);

        $this->assertSame(0, $exit);
        $this->assertSame(7, User::query()->count());
    }

    // ---------------------------------------------------------------- T26

    public function test_t26_the_password_never_reaches_the_output_the_logs_the_notes_or_an_exception_trace(): void
    {
        $records = $this->captureLogRecords();
        $good = $this->demoPassword();

        [$exit, $output] = $this->runStaging($good);
        $this->assertSame(0, $exit);
        $this->assertStringNotContainsString($good, $output);

        foreach (UserTenantRoleEvent::query()->pluck('note') as $note) {
            $this->assertStringNotContainsString($good, (string) $note);
        }

        $bad = 'w'.bin2hex(random_bytes(2));
        [$exit, $output] = $this->runStaging($bad, ['--reset-passwords' => true]);
        $this->assertSame(1, $exit);
        $this->assertStringNotContainsString($bad, $output);

        $logged = (string) json_encode(array_map(fn ($record): array => $record->toArray(), $records->getRecords()), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        $this->assertStringNotContainsString($good, $logged);
        $this->assertStringNotContainsString($bad, $logged);

        $previous = (string) ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');

        try {
            try {
                app(InitialAccountProvisioner::class)->provisionStagingAccounts($bad, true);
                $this->fail('Sandi pendek seharusnya ditolak.');
            } catch (InitialAccountException $e) {
                $this->assertStringNotContainsString($bad, $e->getMessage());
                $this->assertTrue($this->traceHasValue($e, true), 'Kontrol positif: jejak memuat argumen non-sensitif ($resetPasswords).');
                $this->assertFalse($this->traceHasValue($e, $bad), 'Jejak tidak boleh memuat sandi mentah.');
            }
        } finally {
            ini_set('zend.exception_ignore_args', $previous);
        }
    }

    /**
     * Apakah salah satu argumen MENTAH di jejak pengecualian sama dengan (atau, untuk teks, memuat) nilai itu.
     */
    private function traceHasValue(\Throwable $e, string|bool $needle): bool
    {
        $walk = function (mixed $value) use (&$walk, $needle): bool {
            if (is_string($needle) && is_string($value)) {
                return str_contains($value, $needle);
            }

            if (is_bool($needle) && $value === $needle) {
                return true;
            }

            if (is_array($value)) {
                foreach ($value as $item) {
                    if ($walk($item)) {
                        return true;
                    }
                }
            }

            return false;
        };

        foreach ($e->getTrace() as $frame) {
            if ($walk($frame['args'] ?? [])) {
                return true;
            }
        }

        return false;
    }
}
