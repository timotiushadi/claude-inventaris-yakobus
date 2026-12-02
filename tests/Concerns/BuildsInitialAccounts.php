<?php

namespace Tests\Concerns;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Models\UserTenantRoleEvent;
use App\Support\Authorization\TenantRoleAssignment;
use App\Support\Console\SecretInput;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

/**
 * Perkakas bersama test akun awal (jalur D, checkpoint D.2): tiga tenant, tujuh role, dan matriks kewenangan
 * di-seed (tanpa seeder master, supaya cepat); STDIN dipalsukan lewat subkelas {@see SecretInput}; dan
 * pemeriksaan kata sandi bocor (`api.pwnedpasswords.com`) dipalsukan, dengan `preventStrayRequests` supaya
 * tak satu pun test menyentuh jaringan.
 *
 * Test pemakai memanggil `prepareAccountWorld()` di `setUp()` SESUDAH `parent::setUp()` (urutan hook trait
 * dengan `RefreshDatabase` tidak dijamin). Kata sandi test SELALU acak (`strongPassword()`), tidak pernah
 * literal yang mirip kata sandi sungguhan.
 */
trait BuildsInitialAccounts
{
    use GeneratesTestPasswords;

    private bool $pwnedFaked = false;

    protected function prepareAccountWorld(): void
    {
        $this->seed([TenantSeeder::class, RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class]);
        Http::preventStrayRequests();
        $this->pwnedFaked = false;
    }

    /**
     * Pasang lingkungan aplikasi di KEDUA sumber yang dibaca pintu akun latihan (`app()->environment()` dan
     * `config('app.env')`; opsi `--env=` hanya mengubah yang pertama).
     */
    protected function useEnvironment(string $environment): void
    {
        $this->app['env'] = $environment;
        config(['app.env' => $environment]);
    }

    /**
     * Palsukan pemeriksaan kata sandi bocor. `$body` kosong = tidak ada yang bocor. Hanya pemanggilan pertama
     * per test yang berlaku (stub pertama yang cocok menang), jadi test yang butuh badan khusus memanggilnya
     * SEBELUM menjalankan perintah.
     */
    protected function fakePwned(string $body = ''): void
    {
        $this->fakePwnedResponse(Http::response($body, 200));
    }

    /**
     * Seperti {@see self::fakePwned()} tetapi dengan jawaban atau closure sembarang (mis. closure yang melempar
     * `ConnectionException`, yang melewati jalur `report()` milik framework).
     */
    protected function fakePwnedResponse(mixed $response): void
    {
        Http::fake(['api.pwnedpasswords.com/*' => $response]);
        $this->pwnedFaked = true;
    }

    /**
     * Pengganti pembaca kata sandi yang menyajikan `$raw` sebagai baris pertama STDIN (akhiran baris ikut,
     * persis seperti `fgets`), menghitung pemakaian jalur STDIN dan prompt, dan MEMAKAI pemotong akhiran
     * baris milik kelas sungguhan (hanya pembacaan mentah dan pemeriksaan terminal yang diganti). `$terminal`
     * menjawab "apakah STDIN sebuah terminal": test yang memakai prompt sungguhan (`expectsQuestion`) butuh
     * true, karena STDIN proses test biasanya bukan terminal.
     */
    protected function stubStdin(?string $raw, bool $terminal = true): SecretInput
    {
        $stub = new class($raw, $terminal) extends SecretInput
        {
            public int $stdinReads = 0;

            public int $prompts = 0;

            public function __construct(private readonly ?string $raw, private readonly bool $terminal) {}

            protected function readLine(): ?string
            {
                $this->stdinReads++;

                return $this->raw;
            }

            protected function hasTerminal(): bool
            {
                return $this->terminal;
            }

            protected function prompt(Command $command, string $question): string
            {
                $this->prompts++;

                return parent::prompt($command, $question);
            }
        };

        $this->app->instance(SecretInput::class, $stub);

        return $stub;
    }

    /**
     * Jalankan perintah lewat Artisan dan kembalikan [kode keluar, keluaran].
     *
     * @param  array<string, mixed>  $parameters
     * @return array{0: int, 1: string}
     */
    protected function runCommand(string $command, array $parameters): array
    {
        if (! $this->pwnedFaked) {
            $this->fakePwned();
        }

        $exit = Artisan::call($command, $parameters);

        return [$exit, Artisan::output()];
    }

    /**
     * Jalankan `users:bootstrap-admin` lewat STDIN.
     *
     * @param  array<string, mixed>  $extra
     * @return array{0: int, 1: string}
     */
    protected function bootstrapViaStdin(string $password, array $extra = [], string $lineEnding = "\n"): array
    {
        $this->stubStdin($password.$lineEnding);

        return $this->runCommand('users:bootstrap-admin', [
            '--email' => 'admin@paroki.test',
            '--name' => 'Admin Paroki',
            '--password-stdin' => true,
            ...$extra,
        ]);
    }

    /**
     * Jumlah baris tiga tabel akun, termasuk akun terhapus lunak.
     *
     * @return array{users: int, roles: int, events: int}
     */
    protected function accountCounts(): array
    {
        return [
            'users' => User::query()->withTrashed()->count(),
            'roles' => UserTenantRole::query()->count(),
            'events' => UserTenantRoleEvent::query()->count(),
        ];
    }

    protected function tenantOf(string $code): Tenant
    {
        return Tenant::query()->where('code', $code)->firstOrFail();
    }

    protected function roleOf(string $code): Role
    {
        return Role::query()->where('code', $code)->firstOrFail();
    }

    /**
     * Admin yang sudah memegang role `admin` di tenant tertentu, dibuat lewat penulis resmi (bukan baris mentah).
     *
     * @param  list<string>  $tenantCodes
     */
    protected function adminAt(array $tenantCodes, bool $active = true): User
    {
        $admin = User::factory()->create(['is_active' => $active]);

        foreach ($tenantCodes as $code) {
            app(TenantRoleAssignment::class)->grant($admin, $this->tenantOf($code), $this->roleOf('admin'), $admin);
        }

        return $admin;
    }
}
