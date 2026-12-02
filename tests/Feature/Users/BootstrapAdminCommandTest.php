<?php

namespace Tests\Feature\Users;

use App\Exceptions\InitialAccountException;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Models\UserTenantRoleEvent;
use App\Support\Authorization\AbilityResolver;
use App\Support\Authorization\TenantRoleAssignment;
use App\Support\Console\SecretInput;
use App\Support\Tenancy\TenantContext;
use App\Support\Users\InitialAccountProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Monolog\Formatter\LineFormatter;
use RuntimeException;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Tests\Concerns\BuildsInitialAccounts;
use Tests\Concerns\CapturesLogRecords;
use Tests\TestCase;
use Throwable;

/**
 * `users:bootstrap-admin` (jalur D, checkpoint D.2, G-356 Q1 dan Q12; katalog T1 sampai T16). Admin pertama
 * dibuat HANYA lewat `InitialAccountProvisioner` + `TenantRoleAssignment::grant()`; kata sandi tidak pernah
 * argumen; sandi selalu kuat apa pun `APP_ENV`. Kata sandi test selalu acak. T17 (balapan, MySQL) ada di
 * `tests/Feature/Concurrency/BootstrapAdminConcurrencyTest.php`.
 */
class BootstrapAdminCommandTest extends TestCase
{
    use BuildsInitialAccounts, CapturesLogRecords, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareAccountWorld();
    }

    private function admin(): User
    {
        return User::query()->where('email', 'admin@paroki.test')->firstOrFail();
    }

    // ---------------------------------------------------------------- T1, T2

    public function test_t1_interactive_bootstrap_creates_one_admin_with_a_role_at_every_active_tenant(): void
    {
        $password = $this->strongPassword();
        $this->fakePwned();
        // STDIN proses test bukan terminal; prompt sungguhan (expectsQuestion) butuh pembaca yang mengaku terminal.
        $this->stubStdin(null);

        // Email diberi spasi dan huruf besar, nama diberi spasi ganda: dinormalkan seperti StoreUserRequest.
        $this->artisan('users:bootstrap-admin', ['--email' => ' Admin@Paroki.Test ', '--name' => '  Admin   Paroki  '])
            ->expectsQuestion(SecretInput::PROMPT_PASSWORD, $password)
            ->expectsQuestion(SecretInput::PROMPT_CONFIRMATION, $password)
            ->doesntExpectOutputToContain($password)
            ->assertExitCode(0);

        $this->assertSame(['users' => 1, 'roles' => 3, 'events' => 3], $this->accountCounts());

        $user = $this->admin();
        $this->assertSame('Admin Paroki', $user->name);
        $this->assertTrue($user->must_change_password, 'K-4: Admin pertama wajib mengganti kata sandi sementara.');
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check($password, $user->password));

        $adminRole = $this->roleOf('admin');
        $rows = UserTenantRole::query()->where('user_id', $user->id)->get();
        $this->assertEqualsCanonicalizing(
            Tenant::query()->pluck('id')->all(),
            $rows->pluck('tenant_id')->all(),
            'Tiga tenant aktif (SY, JP, AG) masing-masing mendapat satu baris.',
        );

        foreach ($rows as $row) {
            $this->assertSame($adminRole->id, $row->role_id);
            $this->assertSame($user->id, $row->granted_by, 'Admin pertama memberi dirinya sendiri.');
        }

        $events = UserTenantRoleEvent::query()->where('user_id', $user->id)->get();
        $this->assertCount(3, $events);

        foreach ($events as $event) {
            $this->assertSame('granted', $event->event);
            $this->assertSame($user->id, $event->actor_id);
            $this->assertSame('Admin pertama, dibuat lewat users:bootstrap-admin.', $event->note);
        }

        // Kapabilitas terbaca lewat Gate (rantai role -> role_permissions -> permissions), bukan lewat query tangan.
        app(TenantContext::class)->set($this->tenantOf('SY'), remember: false);
        $this->assertTrue($user->can('user-role.manage'));
    }

    public function test_t2_a_single_tenant_option_limits_the_grant_to_that_tenant(): void
    {
        [$exit] = $this->bootstrapViaStdin($this->strongPassword(), ['--tenant' => ['SY']]);

        $this->assertSame(0, $exit);
        $rows = UserTenantRole::query()->get();
        $this->assertCount(1, $rows);
        $this->assertSame($this->tenantOf('SY')->id, $rows[0]->tenant_id);
        $this->assertSame(1, UserTenantRoleEvent::query()->count());
    }

    public function test_t2b_a_tenant_code_is_accepted_in_lowercase_and_repeated_options_add_up(): void
    {
        [$exit] = $this->bootstrapViaStdin($this->strongPassword(), ['--tenant' => ['sy', 'JP', 'SY']]);

        $this->assertSame(0, $exit);
        $this->assertEqualsCanonicalizing(
            [$this->tenantOf('SY')->id, $this->tenantOf('JP')->id],
            UserTenantRole::query()->pluck('tenant_id')->all(),
        );
    }

    // ---------------------------------------------------------------- T3, T4, T5

    public function test_t3_an_existing_active_admin_blocks_the_command_without_writing_anything(): void
    {
        $this->adminAt(['SY']);
        $before = $this->accountCounts();

        [$exit, $output] = $this->bootstrapViaStdin($this->strongPassword());

        $this->assertSame(1, $exit);
        $this->assertSame($before, $this->accountCounts(), 'Tiga tabel akun tidak berubah.');
        $this->assertStringContainsString('SY', $output);
        $this->assertStringContainsString('--allow-additional-admin', $output);
    }

    public function test_t4a_an_inactive_admin_does_not_block_recovery(): void
    {
        $this->adminAt(['SY'], active: false);

        [$exit] = $this->bootstrapViaStdin($this->strongPassword());

        $this->assertSame(0, $exit);
        $this->assertTrue($this->admin()->is_active);
        $this->assertSame(2, UserTenantRole::query()->where('tenant_id', $this->tenantOf('SY')->id)->where('role_id', $this->roleOf('admin')->id)->count());
    }

    public function test_t4b_a_soft_deleted_admin_does_not_block_recovery(): void
    {
        $this->adminAt(['SY'])->delete();

        [$exit] = $this->bootstrapViaStdin($this->strongPassword());

        $this->assertSame(0, $exit);
        $this->assertTrue($this->admin()->is_active);
    }

    public function test_t5_the_allow_additional_admin_flag_adds_a_second_admin_and_labels_the_event(): void
    {
        $existing = $this->adminAt(['SY']);

        [$exit] = $this->bootstrapViaStdin($this->strongPassword(), ['--allow-additional-admin' => true]);

        $this->assertSame(0, $exit);
        $sy = $this->tenantOf('SY');
        $adminRoleId = $this->roleOf('admin')->id;
        $this->assertSame(2, UserTenantRole::query()->where('tenant_id', $sy->id)->where('role_id', $adminRoleId)->count());
        $this->assertTrue(UserTenantRole::query()->where('user_id', $existing->id)->where('tenant_id', $sy->id)->exists(), 'Admin lama tidak disentuh.');
        $this->assertSame(
            'Admin tambahan, dibuat lewat users:bootstrap-admin.',
            UserTenantRoleEvent::query()->where('user_id', $this->admin()->id)->value('note'),
        );
    }

    // ---------------------------------------------------------------- T6

    public function test_t6a_an_existing_email_is_refused_and_its_password_is_untouched(): void
    {
        $old = User::factory()->create(['email' => 'admin@paroki.test']);
        $hashBefore = $old->password;
        $before = $this->accountCounts();

        [$exit] = $this->bootstrapViaStdin($this->strongPassword());

        $this->assertSame(1, $exit);
        $this->assertSame($hashBefore, $old->fresh()->password);
        $this->assertSame($before, $this->accountCounts());
    }

    public function test_t6b_a_soft_deleted_email_is_refused_too(): void
    {
        $old = User::factory()->create(['email' => 'admin@paroki.test']);
        $hashBefore = $old->password;
        $old->delete();
        $before = $this->accountCounts();

        [$exit] = $this->bootstrapViaStdin($this->strongPassword());

        $this->assertSame(1, $exit);
        $this->assertSame($hashBefore, User::query()->withTrashed()->findOrFail($old->id)->password);
        $this->assertSame($before, $this->accountCounts());
    }

    // ---------------------------------------------------------------- T7, T8, T9

    public function test_t7_two_different_passwords_write_nothing(): void
    {
        $this->fakePwned();
        $this->stubStdin(null);

        $this->artisan('users:bootstrap-admin', ['--email' => 'admin@paroki.test', '--name' => 'Admin Paroki'])
            ->expectsQuestion(SecretInput::PROMPT_PASSWORD, $this->strongPassword())
            ->expectsQuestion(SecretInput::PROMPT_CONFIRMATION, $this->strongPassword())
            ->expectsOutputToContain('tidak sama')
            ->assertExitCode(1);

        $this->assertSame(['users' => 0, 'roles' => 0, 'events' => 0], $this->accountCounts());
    }

    public function test_t8_a_weak_password_is_refused_even_when_the_environment_is_not_production(): void
    {
        $this->assertSame('testing', app()->environment(), 'Prasyarat: lingkungan bukan production.');
        $weak = 'weak'.bin2hex(random_bytes(3));

        [$exit, $output] = $this->bootstrapViaStdin($weak);

        $this->assertSame(1, $exit);
        $this->assertSame(['users' => 0, 'roles' => 0, 'events' => 0], $this->accountCounts());
        // Teks syarat KUAT (bukan hanya "minimal 8" milik lingkungan non-produksi) tampil, sandinya tidak.
        $this->assertStringContainsString('Minimal 12 karakter', $output);
        $this->assertStringContainsString('Mengandung simbol', $output);
        $this->assertStringNotContainsString($weak, $output);
    }

    public function test_t9_a_leaked_password_is_refused_after_exactly_one_range_request_without_the_password_in_the_url(): void
    {
        $password = $this->strongPassword();
        $sha = strtoupper(sha1($password));
        $this->fakePwned(substr($sha, 5).":12\n0000000000000000000000000000000000A:0\n");

        [$exit, $output] = $this->bootstrapViaStdin($password);

        $this->assertSame(1, $exit);
        $this->assertSame(['users' => 0, 'roles' => 0, 'events' => 0], $this->accountCounts());
        $this->assertStringContainsString('kebocoran', $output);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => preg_match('#^https://api\.pwnedpasswords\.com/range/[0-9A-F]{5}$#', $request->url()) === 1
            && ! str_contains($request->url(), $sha)
            && ! str_contains($request->url(), substr($sha, 5)));
    }

    // ---------------------------------------------------------------- T10, T11, T12

    public function test_t10_without_an_interactive_terminal_the_password_must_come_from_stdin_and_nothing_prompts(): void
    {
        $stub = $this->stubStdin(null);

        [$exit, $output] = $this->runCommand('users:bootstrap-admin', [
            '--no-interaction' => true,
            '--email' => 'admin@paroki.test',
            '--name' => 'Admin Paroki',
        ]);

        $this->assertSame(1, $exit);
        $this->assertSame(0, $stub->stdinReads, 'STDIN tidak dibaca tanpa --password-stdin.');
        $this->assertSame(0, $stub->prompts, 'Tidak ada prompt yang dimunculkan.');
        $this->assertSame(['users' => 0, 'roles' => 0, 'events' => 0], $this->accountCounts());
        $this->assertStringContainsString('--password-stdin', $output);
    }

    public function test_t10b_a_prompt_is_refused_when_stdin_is_not_a_terminal(): void
    {
        // Symfony 7 tidak lagi mematikan mode interaktif sendiri saat STDIN adalah pipa: tanpa pemeriksaan terminal,
        // `secret()` menggantung atau membaca sandi dari pipa tanpa disembunyikan.
        $stub = $this->stubStdin(null, terminal: false);

        [$exit, $output] = $this->runCommand('users:bootstrap-admin', ['--email' => 'admin@paroki.test', '--name' => 'Admin Paroki']);

        $this->assertSame(1, $exit);
        $this->assertSame(0, $stub->prompts, 'Tidak ada prompt yang dimunculkan.');
        $this->assertSame(0, $stub->stdinReads);
        $this->assertSame(['users' => 0, 'roles' => 0, 'events' => 0], $this->accountCounts());
        $this->assertStringContainsString('STDIN bukan terminal', $output);
        $this->assertStringContainsString('--password-stdin', $output);
    }

    public function test_t11a_a_trailing_line_feed_is_not_part_of_the_password(): void
    {
        $password = $this->strongPassword();

        [$exit] = $this->bootstrapViaStdin($password, lineEnding: "\n");

        $this->assertSame(0, $exit);
        $hash = $this->admin()->password;
        $this->assertTrue(Hash::check($password, $hash));
        $this->assertFalse(Hash::check($password."\n", $hash));
    }

    public function test_t11b_a_trailing_carriage_return_and_line_feed_is_not_part_of_the_password(): void
    {
        $password = $this->strongPassword();

        [$exit] = $this->bootstrapViaStdin($password, lineEnding: "\r\n");

        $this->assertSame(0, $exit);
        $hash = $this->admin()->password;
        $this->assertTrue(Hash::check($password, $hash));
        $this->assertFalse(Hash::check($password."\r", $hash));
    }

    public function test_t11c_only_one_line_ending_is_removed_so_surrounding_spaces_stay_part_of_the_password(): void
    {
        $password = ' '.$this->strongPassword().' ';

        [$exit] = $this->bootstrapViaStdin($password, lineEnding: "\n");

        $this->assertSame(0, $exit);
        $this->assertTrue(Hash::check($password, $this->admin()->password));
    }

    public function test_t11d_an_empty_stdin_is_refused(): void
    {
        $this->stubStdin(null);

        [$exit, $output] = $this->runCommand('users:bootstrap-admin', ['--email' => 'admin@paroki.test', '--name' => 'Admin Paroki', '--password-stdin' => true]);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('STDIN', $output);
        $this->assertSame(['users' => 0, 'roles' => 0, 'events' => 0], $this->accountCounts());
    }

    public function test_t12_the_command_has_no_password_option_or_argument_besides_the_stdin_switch(): void
    {
        $allowed = ['users:bootstrap-admin' => ['password-stdin'], 'users:staging-accounts' => ['password-stdin', 'reset-passwords']];

        foreach ($allowed as $name => $expected) {
            $definition = Artisan::all()[$name]->getDefinition();
            $names = [...array_keys($definition->getOptions()), ...array_keys($definition->getArguments())];
            $passwordLike = array_values(array_filter($names, fn (string $key): bool => str_contains(strtolower($key), 'pass')));
            sort($passwordLike);

            $this->assertSame($expected, $passwordLike, "Perintah {$name}: hanya sakelar yang boleh berkaitan dengan sandi.");

            foreach ($passwordLike as $option) {
                $this->assertFalse($definition->getOption($option)->acceptValue(), "--{$option} adalah sakelar tanpa nilai (VALUE_NONE), jadi tak bisa membawa sandi.");
            }
        }

        $this->fakePwned();

        try {
            Artisan::call('users:bootstrap-admin', ['--email' => 'admin@paroki.test', '--name' => 'Admin Paroki', '--password' => 'x']);
            $this->fail('--password seharusnya ditolak Symfony Console sebagai opsi yang tidak ada.');
        } catch (InvalidOptionException $e) {
            $this->assertStringContainsString('password', $e->getMessage());
        }

        $this->assertSame(['users' => 0, 'roles' => 0, 'events' => 0], $this->accountCounts());
    }

    // ---------------------------------------------------------------- T13

    public function test_t13_the_password_never_reaches_the_output_the_logs_the_event_note_or_an_exception_trace(): void
    {
        $records = $this->captureLogRecords();

        // Jalur sukses.
        $good = $this->strongPassword();
        [$exit, $output] = $this->bootstrapViaStdin($good, ['--tenant' => ['SY']]);
        $this->assertSame(0, $exit);
        $this->assertStringNotContainsString($good, $output);
        $this->assertSame(['users' => 1, 'roles' => 1, 'events' => 1], $this->accountCounts());
        $this->assertStringNotContainsString($good, (string) UserTenantRoleEvent::query()->value('note'));
        $this->assertNotSame($good, $this->admin()->password, 'Hanya hash yang tersimpan.');

        // Jalur gagal validasi (sandi lemah yang unik).
        $bad = 'wk'.bin2hex(random_bytes(4));
        $this->stubStdin($bad."\n");
        [$exit, $output] = $this->runCommand('users:bootstrap-admin', ['--email' => 'lain@paroki.test', '--name' => 'Lain', '--password-stdin' => true, '--tenant' => ['SY']]);
        $this->assertSame(1, $exit);
        $this->assertStringNotContainsString($bad, $output);

        $logged = json_encode(array_map(fn ($record): array => $record->toArray(), $records->getRecords()), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        $this->assertStringNotContainsString($good, (string) $logged);
        $this->assertStringNotContainsString($bad, (string) $logged);

        // Pengecualian: pesan dan jejak (argumen mentah) tidak memuat sandi. `#[SensitiveParameter]` mengganti argumen
        // dengan objek `SensitiveParameterValue`; jejak diperiksa MENTAH dengan `zend.exception_ignore_args=0` dipaksa.
        $previous = (string) ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');

        try {
            try {
                app(InitialAccountProvisioner::class)->bootstrapAdmin('lain@paroki.test', 'Lain', $bad, ['SY'], false);
                $this->fail('Sandi lemah seharusnya ditolak.');
            } catch (InitialAccountException $e) {
                $this->assertStringNotContainsString($bad, $e->getMessage());
                $this->assertTrue($this->traceHasString($e, 'lain@paroki.test'), 'Kontrol positif: jejak memang memuat argumen string non-sensitif.');
                $this->assertFalse($this->traceHasString($e, $bad), 'Jejak tidak boleh memuat sandi mentah.');
            }
        } finally {
            ini_set('zend.exception_ignore_args', $previous);
        }
    }

    public function test_t13c_a_failing_leak_check_is_reported_by_the_framework_without_the_password_in_the_trace(): void
    {
        $records = $this->captureLogRecords();
        // Closure yang MELEMPAR (bukan jawaban 500): `NotPwnedVerifier::search()` menangkapnya lalu memanggil `report()`.
        $this->fakePwnedResponse(fn () => throw new ConnectionException('jaringan sengaja mati'));
        $password = $this->strongPassword();
        $needle = substr($password, 0, 15);

        // Setelan php.ini-development: jejak pengecualian memuat argumen mentah. Dipaksa di test dan dipulihkan.
        $previous = (string) ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');

        try {
            [$exit] = $this->bootstrapViaStdin($password, ['--tenant' => ['SY']]);
            $this->assertSame('0', ini_get('zend.exception_ignore_args'), 'Penulis memulihkan setelan semula sesudah validasi.');
        } finally {
            ini_set('zend.exception_ignore_args', $previous);
        }

        $this->assertSame(0, $exit, 'Jaringan HIBP gagal dianggap lolos (tidak bocor).');
        $this->assertSame(['users' => 1, 'roles' => 1, 'events' => 1], $this->accountCounts());

        $reported = $records->getRecords();
        $this->assertNotEmpty($reported, 'Kontrol positif: framework memang melaporkan galat jaringan ke log.');

        // Format yang sama dengan LogManager (LineFormatter dengan jejak, `getTraceAsString()` memotong teks PHP pada
        // `zend.exception_string_param_max_len`, bawaan 15 karakter) DAN argumen mentah di `getTrace()` (tidak bergantung
        // pada setelan pemotongan).
        $formatter = new LineFormatter(null, 'Y-m-d H:i:s', true, true, true);
        $sawVendorFrame = false;

        foreach ($reported as $record) {
            $text = $formatter->format($record);
            $sawVendorFrame = $sawVendorFrame || str_contains($text, 'NotPwnedVerifier');

            $this->assertStringNotContainsString($needle, $text);
            $this->assertStringNotContainsString($password, $text);

            $exception = $record->context['exception'] ?? null;

            if ($exception instanceof Throwable) {
                $this->assertFalse($this->traceHasString($exception, $needle), 'Argumen mentah jejak tidak boleh memuat sandi.');
            }
        }

        $this->assertTrue($sawVendorFrame, 'Kontrol positif: jejak yang ditulis memang memuat bingkai vendor pemeriksa kebocoran.');
    }

    public function test_t28a_a_non_concurrency_database_error_exits_one_without_leaking_the_query(): void
    {
        $records = $this->captureLogRecords();
        $hash = null;

        // Baris dengan email yang sama disisipkan TEPAT sebelum INSERT pengguna baru: pelanggaran UNIQUE `users.email`
        // dengan hash bcrypt dan email di binding SQL pesan QueryException.
        User::creating(function (User $user) use (&$hash): void {
            $hash = $user->password;
            DB::table('users')->insert(['id' => (string) Str::uuid(), 'name' => 'Penyusup', 'email' => $user->email, 'password' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        });

        [$exit, $output] = $this->bootstrapViaStdin($this->strongPassword());

        $this->assertSame(1, $exit, 'Kegagalan non-konkurensi tidak dilempar ulang (penangan konsol akan me-report pesannya).');
        $this->assertMatchesRegularExpression('/SQLSTATE \S+/', $output);
        $this->assertIsString($hash);
        $this->assertSame(['users' => 0, 'roles' => 0, 'events' => 0], $this->accountCounts(), 'Seluruh transaksi tergulung.');

        $logged = strtolower((string) json_encode(array_map(fn ($record): array => $record->toArray(), $records->getRecords()), JSON_PARTIAL_OUTPUT_ON_ERROR));

        foreach ([$output, $logged] as $surface) {
            $surface = strtolower($surface);
            $this->assertStringNotContainsString(strtolower((string) $hash), $surface, 'Hash bcrypt di binding tidak boleh tampil atau tercatat.');
            $this->assertStringNotContainsString('admin@paroki.test', $surface, 'Email di binding tidak boleh tampil atau tercatat.');
            $this->assertStringNotContainsString('insert into', $surface);
        }
    }

    // ---------------------------------------------------------------- T14, T15, T16

    public function test_t14_a_failure_while_granting_at_one_tenant_rolls_back_the_whole_account(): void
    {
        $failing = new class(app(AbilityResolver::class)) extends TenantRoleAssignment
        {
            public function grant(User $user, Tenant $tenant, Role $role, User $actor, ?string $note = null): UserTenantRole
            {
                if ($tenant->code === 'JP') {
                    throw new RuntimeException('gagal sengaja di JP');
                }

                return parent::grant($user, $tenant, $role, $actor, $note);
            }
        };
        $this->app->instance(TenantRoleAssignment::class, $failing);

        try {
            $this->bootstrapViaStdin($this->strongPassword());
            $this->fail('Kegagalan di JP seharusnya merambat (di CLI nyata menjadi exit 1).');
        } catch (RuntimeException $e) {
            $this->assertSame('gagal sengaja di JP', $e->getMessage());
        }

        // AG (urutan kode) sudah diberikan sebelum JP gagal: ikut tergulung bersama pengguna dan eventnya.
        $this->assertSame(['users' => 0, 'roles' => 0, 'events' => 0], $this->accountCounts());
    }

    public function test_t15a_an_unknown_tenant_code_writes_nothing(): void
    {
        [$exit, $output] = $this->bootstrapViaStdin($this->strongPassword(), ['--tenant' => ['SY', 'XX']]);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('XX', $output);
        $this->assertSame(['users' => 0, 'roles' => 0, 'events' => 0], $this->accountCounts());
    }

    public function test_t15b_an_inactive_tenant_cannot_be_requested_and_is_skipped_by_default(): void
    {
        Tenant::query()->where('code', 'JP')->update(['is_active' => false]);

        [$exit, $output] = $this->bootstrapViaStdin($this->strongPassword(), ['--tenant' => ['JP']]);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('JP', $output);
        $this->assertSame(['users' => 0, 'roles' => 0, 'events' => 0], $this->accountCounts());

        // Tanpa --tenant: hanya tenant aktif.
        [$exit] = $this->bootstrapViaStdin($this->strongPassword());

        $this->assertSame(0, $exit);
        $this->assertEqualsCanonicalizing(
            [$this->tenantOf('SY')->id, $this->tenantOf('AG')->id],
            UserTenantRole::query()->pluck('tenant_id')->all(),
        );
    }

    public function test_t15c_an_empty_tenant_option_is_refused_instead_of_meaning_all_tenants(): void
    {
        [$exit] = $this->bootstrapViaStdin($this->strongPassword(), ['--tenant' => ['']]);

        $this->assertSame(1, $exit);
        $this->assertSame(['users' => 0, 'roles' => 0, 'events' => 0], $this->accountCounts());
    }

    public function test_t16_every_grant_flushes_the_ability_cache_once(): void
    {
        $spy = new class(app(TenantContext::class)) extends AbilityResolver
        {
            public int $flushes = 0;

            public function flush(): void
            {
                $this->flushes++;
                parent::flush();
            }
        };
        $this->app->instance(AbilityResolver::class, $spy);

        [$exit] = $this->bootstrapViaStdin($this->strongPassword());

        $this->assertSame(0, $exit);
        $this->assertSame(3, $spy->flushes, 'Satu flush per pemberian role (tiga tenant).');
    }

    // ---------------------------------------------------------------- bantu

    /**
     * Apakah salah satu argumen MENTAH di jejak pengecualian memuat teks tertentu.
     */
    private function traceHasString(Throwable $e, string $needle): bool
    {
        $walk = function (mixed $value) use (&$walk, $needle): bool {
            if (is_string($value)) {
                return str_contains($value, $needle);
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
