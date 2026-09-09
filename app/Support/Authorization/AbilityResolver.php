<?php

namespace App\Support\Authorization;

use App\Models\Role;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya titik yang menjawab "kemampuan apa yang dipegang pengguna ini
 * pada tenant yang sedang aktif".
 *
 * Rantainya user_tenant_roles → role → role_permissions → permissions
 * (ADR-0003). Dipusatkan di sini supaya keputusan satu role per tenant
 * (ADR-0002) bisa dibalik kelak tanpa menyentuh satu pun call site.
 *
 * Yang dikembalikan adalah kode kapabilitas domain seperti `asset.view` atau
 * `audit.execute`, bukan identitas screen (ADR-0003).
 *
 * **Tidak ada role maupun ability yang disimpan di session.** ADR-0003 menuntut
 * keduanya dihitung ulang setiap request supaya pencabutan berlaku seketika.
 * Yang ada di kelas ini hanya memoisasi selama satu request — lihat catatan
 * "Klarifikasi memoisasi" di ADR-0003. Request berikutnya menghitung ulang dari
 * database, jadi pencabutan tetap berlaku tanpa menunggu login ulang.
 */
class AbilityResolver
{
    /**
     * Hasil perhitungan untuk satu request, berkunci "userId|tenantId".
     *
     * @var array<string, list<string>>
     */
    protected array $abilities = [];

    /**
     * Role yang dipegang, berkunci sama dengan di atas. `false` berarti sudah
     * dihitung dan hasilnya memang tidak ada — beda dari belum pernah dihitung.
     *
     * @var array<string, Role|false>
     */
    protected array $roles = [];

    public function __construct(
        protected TenantContext $context,
    ) {}

    /**
     * Kode kapabilitas yang dipegang pengguna pada tenant aktif.
     *
     * Kosong bila tidak ada tenant aktif, akun nonaktif, atau pengguna memang
     * tidak punya baris role di tenant itu. Kosong berarti tidak berwenang —
     * tidak pernah berarti "semua boleh".
     *
     * @return list<string>
     */
    public function abilities(User $user): array
    {
        $key = $this->cacheKey($user);

        if ($key === null) {
            return [];
        }

        return $this->abilities[$key] ??= $this->fetchAbilities($user);
    }

    /**
     * Apakah pengguna memegang satu kapabilitas tertentu pada tenant aktif.
     *
     * Ini lapis pertama dari dua lapis otorisasi ADR-0003. Aturan yang
     * bergantung pada state objek atau tenant tertentu — BR-152 misalnya —
     * adalah lapis kedua dan tinggal di Policy, bukan di sini.
     */
    public function has(User $user, string $ability): bool
    {
        return in_array($ability, $this->abilities($user), strict: true);
    }

    /**
     * Role yang dipegang pengguna pada tenant aktif, atau null bila tidak ada.
     */
    public function role(User $user): ?Role
    {
        $key = $this->cacheKey($user);

        if ($key === null) {
            return null;
        }

        if (! array_key_exists($key, $this->roles)) {
            $this->roles[$key] = $this->fetchRole($user) ?? false;
        }

        $role = $this->roles[$key];

        return $role === false ? null : $role;
    }

    /**
     * Buang hasil yang sudah dihitung.
     *
     * Wajib dipanggil setiap kali `user_tenant_roles` berubah di dalam request
     * yang sama — pemberian, pencabutan, atau penggantian role. Tanpa ini,
     * pemanggil berikutnya di request itu membaca hasil yang sudah basi.
     * TenantRoleAssignment memanggilnya sendiri.
     */
    public function flush(): void
    {
        $this->abilities = [];
        $this->roles = [];
    }

    /**
     * Kunci memo untuk pasangan pengguna-tenant, atau null bila perhitungan
     * memang tidak mungkin: tanpa tenant aktif, atau akun sudah dimatikan.
     *
     * Akun nonaktif diperiksa di sini, bukan menunggu pengerasan autentikasi di
     * checkpoint 2.5, supaya tidak ada jendela di mana akun mati masih memegang
     * kewenangan (PRD-10 §Pencabutan).
     */
    protected function cacheKey(User $user): ?string
    {
        if (! $user->is_active || ! $this->context->has()) {
            return null;
        }

        return $user->id.'|'.$this->context->id();
    }

    /**
     * @return list<string>
     */
    protected function fetchAbilities(User $user): array
    {
        /** @var list<string> $codes */
        $codes = DB::table('user_tenant_roles')
            ->join('role_permissions', 'role_permissions.role_id', '=', 'user_tenant_roles.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('user_tenant_roles.user_id', $user->id)
            ->where('user_tenant_roles.tenant_id', $this->context->id())
            ->orderBy('permissions.code')
            ->pluck('permissions.code')
            ->all();

        return array_values(array_unique($codes));
    }

    protected function fetchRole(User $user): ?Role
    {
        return Role::query()
            ->whereIn('id', DB::table('user_tenant_roles')
                ->where('user_id', $user->id)
                ->where('tenant_id', $this->context->id())
                ->select('role_id'))
            ->first();
    }
}
