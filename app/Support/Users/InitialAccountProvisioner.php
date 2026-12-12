<?php

namespace App\Support\Users;

use App\Exceptions\InitialAccountException;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Support\Authorization\TenantRoleAssignment;
use App\Support\PasswordPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use LogicException;
use SensitiveParameter;

/**
 * Satu-satunya penulis akun AWAL (jalur D, checkpoint D.2, ADR-0015, G-356): Admin pertama
 * (`users:bootstrap-admin`) dan tujuh akun latihan staging (`users:staging-accounts`). Sistem tidak punya
 * registrasi publik (FR-21) dan database yang baru di-seed tidak punya satu pun akun; kelas ini menutup
 * lubang itu di server tanpa memakai `DevUserSeeder` (seeder itu menulis tabel role langsung dan menolak
 * jalan di luar lokal).
 *
 * **Kelas ini tidak menulis `user_tenant_roles` maupun `user_tenant_role_events` sendiri**: seluruh
 * pemberian role lewat {@see TenantRoleAssignment::grant()}, yang menulis kedua tabel bersama dan
 * memanggil `AbilityResolver::flush()` (ADR-0003). Tidak ada tabel role yang ditulis.
 *
 * Urutan di setiap pintu: validasi murni di luar transaksi (email, nama, tenant, kata sandi; pemeriksaan
 * `uncompromised` memanggil jaringan, jadi TIDAK BOLEH di dalam transaksi) lalu SATU `DB::transaction`
 * yang pernyataan pertamanya mengunci baris `roles` kode `admin` secara eksklusif lewat KUNCI UTAMA (id
 * dibaca tanpa kunci lebih dulu; DILARANG `where(...)->lockForUpdate()`, K-lock Fase 6): dua operator
 * yang menjalankan perintah bersamaan antre di baris itu, dan pemeriksaan "Admin aktif sudah ada" dan
 * "email sudah ada" dibaca SESUDAH kunci, jadi yang kedua melihat hasil yang pertama (kunci pertama =
 * sebelum bacaan tak terkunci mana pun, supaya snapshot InnoDB baru dibuat sesudah kunci, M66b). Kedua
 * pintu dipanggil sebagai transaksi TERLUAR (syarat docblock).
 *
 * Kata sandi: setiap parameter `$password` ber-`#[SensitiveParameter]`; tidak ada `Log`, tidak ada
 * pengecualian atau catatan event yang memuatnya. Kekuatannya divalidasi di sini, bukan di perintah,
 * supaya tidak ada pemanggil yang dapat melewatkannya.
 *
 * Penyimpangan SADAR dari K-4 (kata sandi sementara + wajib ganti) dan dari §17 (hardening), khusus
 * staging, keputusan pemilik 2 Desember 2026 (G-356 Q2): akun latihan memakai `must_change_password =
 * false` dan sandi minimum 8 karakter; ia dijaga dua pintu ({@see self::demoAccountsAllowed()}) dan
 * `deploy:preflight` (D.3) menolak flag menyala di produksi.
 */
class InitialAccountProvisioner
{
    public const ADMIN_ROLE = 'admin';

    /** Domain surel akun latihan (konstanta, bukan konfigurasi: keputusan pemilik Q-pemetaan). */
    public const DEMO_DOMAIN = 'parokisaya.com';

    /**
     * Satu-satunya lingkungan tempat akun latihan boleh dibuat.
     *
     * @var list<string>
     */
    public const DEMO_ENVIRONMENTS = ['staging', 'local'];

    /**
     * Pemetaan baku akun latihan (kode role dari `RoleSeeder`, kode tenant dari `TenantSeeder`). Admin
     * HARUS pertama: ia pelaku pemberian role akun lain.
     *
     * @var list<array{local: string, role: string, tenants: list<string>, name: string}>
     */
    public const DEMO_ACCOUNTS = [
        ['local' => 'admin', 'role' => 'admin', 'tenants' => ['AG', 'JP', 'SY'], 'name' => 'Admin (Latihan)'],
        ['local' => 'inventaris', 'role' => 'inventaris', 'tenants' => ['SY'], 'name' => 'Petugas Inventaris (Latihan)'],
        ['local' => 'sarpras', 'role' => 'sarpras', 'tenants' => ['SY'], 'name' => 'Sie Sarpras (Latihan)'],
        ['local' => 'bendahara', 'role' => 'bendahara', 'tenants' => ['SY'], 'name' => 'Bendahara (Latihan)'],
        ['local' => 'sekretariat', 'role' => 'sekretariat', 'tenants' => ['SY'], 'name' => 'Sekretariat (Latihan)'],
        ['local' => 'romo', 'role' => 'romo', 'tenants' => ['SY'], 'name' => 'Romo (Latihan)'],
        ['local' => 'auditor', 'role' => 'auditor', 'tenants' => ['SY'], 'name' => 'Auditor (Latihan)'],
    ];

    public function __construct(
        protected TenantRoleAssignment $assignments,
    ) {}

    /**
     * Surel ketujuh akun latihan staging, satu sumber dengan {@see self::DEMO_ACCOUNTS}. Dibaca (bukan ditulis) oleh
     * `deploy:preflight` butir 15 untuk memastikan tidak ada akun latihan di produksi (D.4c, G-365).
     *
     * @return list<string>
     */
    public static function demoEmails(): array
    {
        return array_map(fn (array $spec): string => $spec['local'].'@'.self::DEMO_DOMAIN, self::DEMO_ACCOUNTS);
    }

    /**
     * Pintu akun latihan: flag konfigurasi berupa boolean ASLI `true` DAN lingkungan staging atau local,
     * dibaca dari DUA sumber yang harus sama-sama setuju: `app()->environment()` dan `config('app.env')`.
     * `production` dan `testing` ditolak. Sumber kedua perlu karena opsi `--env=staging` pada baris perintah
     * mengubah lingkungan aplikasi (`app()->environment()`) tanpa mengubah `config('app.env')`, sehingga
     * satu sumber saja dapat dilewati di server produksi. Dibaca perintah (supaya tidak meminta kata sandi
     * untuk sesuatu yang pasti ditolak) dan diperiksa lagi di {@see self::provisionStagingAccounts()}.
     */
    public static function demoAccountsAllowed(): bool
    {
        return config('inventory.demo_accounts.enabled') === true
            && app()->environment(self::DEMO_ENVIRONMENTS)
            && in_array(config('app.env'), self::DEMO_ENVIRONMENTS, true);
    }

    /**
     * Buat Admin pertama dengan role `admin` di tenant sasaran.
     *
     * @param  list<string>  $tenantCodes  kosong = semua tenant aktif
     * @return array{email: string, role: string, tenants: list<string>, additional: bool}
     *
     * @throws InitialAccountException
     */
    public function bootstrapAdmin(
        string $email,
        string $name,
        #[SensitiveParameter] string $password,
        array $tenantCodes,
        bool $allowAdditionalAdmin,
    ): array {
        [$email, $name] = $this->normalizeIdentity($email, $name);
        $tenants = $this->resolveTenants($tenantCodes);
        $this->assertPassword($password, PasswordPolicy::strongRule(), PasswordPolicy::strongRequirementLines());
        $roleId = $this->roleId(self::ADMIN_ROLE);

        return DB::transaction(function () use ($email, $name, $password, $tenants, $roleId, $allowAdditionalAdmin): array {
            $role = $this->lockRole($roleId);
            $occupied = $this->tenantsWithActiveAdmin($role, $tenants);

            if ($occupied !== [] && ! $allowAdditionalAdmin) {
                throw InitialAccountException::adminExists($occupied);
            }

            if (User::query()->withTrashed()->where('email', $email)->exists()) {
                throw InitialAccountException::emailTaken();
            }

            $admin = $this->createUser($email, $name, $password, mustChangePassword: true);
            $note = $occupied === []
                ? 'Admin pertama, dibuat lewat users:bootstrap-admin.'
                : 'Admin tambahan, dibuat lewat users:bootstrap-admin.';

            // Admin pertama tidak punya pemberi: ia memberi dirinya sendiri (granted_by dan actor_id = dirinya).
            foreach ($tenants as $tenant) {
                $this->assignments->grant($admin, $tenant, $role, $admin, $note);
            }

            return [
                'email' => $email,
                'role' => self::ADMIN_ROLE,
                'tenants' => array_values($tenants->map(fn (Tenant $tenant): string => $tenant->code)->all()),
                'additional' => $occupied !== [],
            ];
        });
    }

    /**
     * Buat (atau samakan) tujuh akun latihan staging.
     *
     * Dijalankan ulang: akun yang ada dan cocok dengan pemetaan tidak disentuh; yang belum ada dibuat; akun
     * yang ada tetapi role atau tenantnya berbeda (atau sudah dihapus lunak) menghentikan seluruh perintah
     * tanpa tulis, juga bila `$resetPasswords` menyala. `$resetPasswords` menambah dua hal pada akun latihan
     * yang SUDAH ada dan cocok: hash diganti dan `is_active` dinyalakan serta `must_change_password`
     * dimatikan; role tidak disentuh. Akun latihan yang BELUM ada tetap DIBUAT lengkap dengan rolenya
     * (sama seperti tanpa `$resetPasswords`), jadi satu jalan cukup untuk keadaan sebagian. `remember_token`
     * dan sesi akun yang di-reset TIDAK dikosongkan. Akun lain tidak pernah dibaca maupun diubah.
     *
     * @return array{created: list<string>, unchanged: list<string>, reset: list<string>}
     *
     * @throws InitialAccountException
     */
    public function provisionStagingAccounts(#[SensitiveParameter] string $password, bool $resetPasswords): array
    {
        if (! self::demoAccountsAllowed()) {
            throw InitialAccountException::demoDisabled();
        }

        $this->assertPassword($password, Password::default(), PasswordPolicy::requirementLines());
        $adminRoleId = $this->roleId(self::ADMIN_ROLE);

        return DB::transaction(function () use ($password, $resetPasswords, $adminRoleId): array {
            $adminRole = $this->lockRole($adminRoleId);

            $roles = $this->demoRoles($adminRole);
            $tenants = $this->demoTenants();
            $existing = User::query()->withTrashed()
                ->whereIn('email', array_map(fn (array $spec): string => $this->demoEmail($spec['local']), self::DEMO_ACCOUNTS))
                ->get()
                ->keyBy('email');

            $this->assertNoDemoConflicts($existing);

            $created = [];
            $unchanged = [];
            $reset = [];
            // Pelaku semua pemberian role = Admin latihan (memberi dirinya sendiri); Admin adalah akun PERTAMA
            // di DEMO_ACCOUNTS, jadi sudah ada (dibaca atau dibuat) sebelum akun lain diproses.
            $admin = null;

            foreach (self::DEMO_ACCOUNTS as $spec) {
                $email = $this->demoEmail($spec['local']);
                $user = $existing->get($email);

                if ($user instanceof User) {
                    $admin = $spec['role'] === self::ADMIN_ROLE ? $user : $admin;

                    if ($resetPasswords) {
                        $user->update(['password' => $password, 'is_active' => true, 'must_change_password' => false]);
                        $reset[] = $email;
                    } else {
                        $unchanged[] = $email;
                    }

                    continue;
                }

                $user = $this->createUser($email, $spec['name'], $password, mustChangePassword: false);
                $admin = $spec['role'] === self::ADMIN_ROLE ? $user : $admin;

                if (! $admin instanceof User) {
                    throw new LogicException('Admin latihan harus diproses lebih dulu daripada akun lain.');
                }

                foreach ($spec['tenants'] as $code) {
                    $this->assignments->grant($user, $tenants[$code], $roles[$spec['role']], $admin, 'Akun latihan, dibuat lewat users:staging-accounts.');
                }

                $created[] = $email;
            }

            return ['created' => $created, 'unchanged' => $unchanged, 'reset' => $reset];
        });
    }

    /**
     * @return array{0: string, 1: string} email (huruf kecil, tanpa spasi pinggir) dan nama (spasi dirapikan)
     *
     * @throws InitialAccountException
     */
    protected function normalizeIdentity(string $email, string $name): array
    {
        // Sama dengan StoreUserRequest (SCR-M02): email trim + huruf kecil, nama spasi dirapikan.
        $email = trim(mb_strtolower($email));
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));

        $validator = Validator::make(
            ['email' => $email, 'name' => $name],
            [
                'email' => ['required', 'string', 'email', 'max:191'],
                'name' => ['required', 'string', 'max:150'],
            ],
        );

        if ($validator->fails()) {
            throw InitialAccountException::invalidInput(array_values(array_unique($validator->errors()->all())));
        }

        return [$email, $name];
    }

    /**
     * Tenant sasaran: kode yang diminta (harus ada dan aktif), atau semua tenant aktif bila kosong.
     *
     * @param  list<string>  $codes
     * @return Collection<int, Tenant> terurut kode
     *
     * @throws InitialAccountException
     */
    protected function resolveTenants(array $codes): Collection
    {
        $active = Tenant::query()->where('is_active', true)->orderBy('code')->get();

        if ($codes === []) {
            if ($active->isEmpty()) {
                throw InitialAccountException::noActiveTenant();
            }

            return $active;
        }

        $codes = array_values(array_unique(array_map(fn (string $code): string => mb_strtoupper(trim($code)), $codes)));
        $unknown = array_values(array_diff($codes, $active->pluck('code')->map(fn ($code): string => (string) $code)->all()));

        if ($unknown !== []) {
            throw InitialAccountException::unknownTenants(array_map(fn (string $code): string => $code === '' ? '(kosong)' : $code, $unknown));
        }

        return $active->whereIn('code', $codes)->values();
    }

    /**
     * Kekuatan kata sandi, di luar transaksi (pemeriksaan `uncompromised` memanggil jaringan).
     *
     * Pemeriksaan `uncompromised` bawaan framework (`NotPwnedVerifier::search()`) menelan kegagalan jaringan
     * dan menganggap sandi tidak bocor, TETAPI lebih dulu memanggil `report($e)`: pengecualian jaringan itu
     * dibuat di dalam rantai `Validator->validateUsingCustomRule('password', '<sandi>')` dan
     * `Password->passes(...)`, jadi bila `zend.exception_ignore_args=0` (bawaan `php.ini-development`)
     * jejaknya memuat argumen MENTAH (sandi, dipotong PHP pada 15 karakter di teks jejak) dan ikut ditulis
     * ke log. `#[SensitiveParameter]` tidak melindungi kode vendor, jadi perlindungannya di sini: pembuatan
     * jejak pengecualian dimatikan (`zend.exception_ignore_args=1`) selama validasi, lalu setelan semula
     * dipulihkan. Dijaga `BootstrapAdminCommandTest::test_t13c_*`.
     *
     * @param  list<array{key: string, replacements?: array<string, int>}>  $requirementLines
     *
     * @throws InitialAccountException
     */
    protected function assertPassword(#[SensitiveParameter] string $password, Password $rule, array $requirementLines): void
    {
        $previous = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '1');

        try {
            $validator = Validator::make(['password' => $password], ['password' => ['required', 'string', $rule]]);
            $weak = $validator->fails();
        } finally {
            // `ini_get()` mengembalikan string ("" untuk Off, "1" untuk On) atau false bila kunci tak dikenal.
            ini_set('zend.exception_ignore_args', $previous === false ? '0' : $previous);
        }

        if ($weak) {
            throw InitialAccountException::weakPassword(array_map(
                fn (array $line): string => (string) __('ui.password_change.'.$line['key'], $line['replacements'] ?? []),
                $requirementLines,
            ));
        }
    }

    /**
     * Id role, dibaca TANPA kunci di luar transaksi (kuncinya menyusul lewat kunci utama).
     *
     * @throws InitialAccountException
     */
    protected function roleId(string $code): string
    {
        $id = Role::query()->where('code', $code)->value('id');

        if (! is_string($id)) {
            throw InitialAccountException::roleMissing($code);
        }

        return $id;
    }

    /**
     * Kunci eksklusif baris role `admin` lewat KUNCI UTAMA; wajib pernyataan PERTAMA transaksi.
     *
     * @throws InitialAccountException
     */
    protected function lockRole(string $roleId): Role
    {
        $role = Role::query()->lockForUpdate()->find($roleId);

        if (! $role instanceof Role) {
            throw InitialAccountException::roleMissing(self::ADMIN_ROLE);
        }

        return $role;
    }

    /**
     * Kode tenant (dari sasaran) yang sudah punya Admin AKTIF: pemilik role `admin` yang `is_active` dan
     * belum dihapus lunak. Admin nonaktif atau terhapus tidak menghalangi pemulihan akses.
     *
     * @param  Collection<int, Tenant>  $tenants
     * @return list<string>
     */
    protected function tenantsWithActiveAdmin(Role $role, Collection $tenants): array
    {
        $occupiedIds = UserTenantRole::query()
            ->where('role_id', $role->id)
            ->whereIn('tenant_id', $tenants->pluck('id')->all())
            ->whereHas('user', fn (Builder $users) => $users->where('is_active', true))
            ->pluck('tenant_id')
            ->all();

        return array_values(
            $tenants
                ->filter(fn (Tenant $tenant): bool => in_array($tenant->id, $occupiedIds, true))
                ->map(fn (Tenant $tenant): string => $tenant->code)
                ->all(),
        );
    }

    protected function createUser(string $email, string $name, #[SensitiveParameter] string $password, bool $mustChangePassword): User
    {
        return User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'is_active' => true,
            'must_change_password' => $mustChangePassword,
        ]);
    }

    protected function demoEmail(string $local): string
    {
        return $local.'@'.self::DEMO_DOMAIN;
    }

    /**
     * Role yang dipakai pemetaan baku, keyed kode; `$adminRole` sudah terkunci dan dipakai apa adanya.
     *
     * @return array<string, Role>
     *
     * @throws InitialAccountException
     */
    protected function demoRoles(Role $adminRole): array
    {
        $codes = array_values(array_unique(array_map(fn (array $spec): string => $spec['role'], self::DEMO_ACCOUNTS)));
        /** @var array<string, Role> $roles */
        $roles = Role::query()->whereIn('code', $codes)->get()->keyBy('code')->all();
        $roles[self::ADMIN_ROLE] = $adminRole;

        foreach ($codes as $code) {
            if (! isset($roles[$code])) {
                throw InitialAccountException::roleMissing($code);
            }
        }

        return $roles;
    }

    /**
     * Tenant yang dipakai pemetaan baku (harus aktif), keyed kode.
     *
     * @return array<string, Tenant>
     *
     * @throws InitialAccountException
     */
    protected function demoTenants(): array
    {
        $codes = [];

        foreach (self::DEMO_ACCOUNTS as $spec) {
            array_push($codes, ...$spec['tenants']);
        }

        $codes = array_values(array_unique($codes));
        /** @var array<string, Tenant> $tenants */
        $tenants = Tenant::query()->where('is_active', true)->whereIn('code', $codes)->get()->keyBy('code')->all();
        $missing = array_values(array_diff($codes, array_keys($tenants)));

        if ($missing !== []) {
            throw InitialAccountException::unknownTenants($missing);
        }

        return $tenants;
    }

    /**
     * Setiap akun latihan yang SUDAH ada harus persis sama dengan pemetaan (himpunan tenant dan role di
     * tiap tenant) dan belum dihapus lunak; selain itu seluruh perintah berhenti tanpa tulis.
     *
     * @param  Collection<string, User>  $existing  keyed email
     *
     * @throws InitialAccountException
     */
    protected function assertNoDemoConflicts(Collection $existing): void
    {
        $conflicts = [];

        foreach (self::DEMO_ACCOUNTS as $spec) {
            $email = $this->demoEmail($spec['local']);
            $user = $existing->get($email);

            if (! $user instanceof User) {
                continue;
            }

            if ($user->trashed()) {
                $conflicts[] = "{$email}: akun sudah dihapus lunak.";

                continue;
            }

            $expected = array_fill_keys($spec['tenants'], $spec['role']);
            $held = UserTenantRole::query()
                ->where('user_id', $user->id)
                ->with([
                    'tenant' => fn ($query) => $query->withTrashed()->select(['id', 'code']),
                    'role' => fn ($query) => $query->withTrashed()->select(['id', 'code']),
                ])
                ->get()
                ->mapWithKeys(fn (UserTenantRole $row): array => [(string) $row->tenant?->code => (string) $row->role?->code])
                ->all();

            ksort($expected);
            ksort($held);

            if ($held !== $expected) {
                $conflicts[] = "{$email}: diharapkan {$this->describeRoles($expected)}, ditemukan {$this->describeRoles($held)}.";
            }
        }

        if ($conflicts !== []) {
            throw InitialAccountException::demoConflict($conflicts);
        }
    }

    /**
     * @param  array<string, string>  $byTenant  kode tenant => kode role
     */
    protected function describeRoles(array $byTenant): string
    {
        if ($byTenant === []) {
            return 'tanpa role';
        }

        $parts = [];

        foreach ($byTenant as $tenant => $role) {
            $parts[] = "{$role}@{$tenant}";
        }

        return implode(', ', $parts);
    }
}
