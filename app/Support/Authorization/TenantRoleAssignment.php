<?php

namespace App\Support\Authorization;

use App\Exceptions\RoleAssignmentException;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Models\UserTenantRoleEvent;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya penulis `user_tenant_roles` dan `user_tenant_role_events`.
 *
 * Kedua tabel itu wajib berubah bersama. `user_tenant_roles` menyimpan keadaan
 * sekarang saja — tidak ada kolom `revoked_at` dan tidak ada soft delete, jadi
 * mencabut berarti barisnya dihapus dan memberi lagi berarti baris baru.
 * Seluruh riwayat hidup di `user_tenant_role_events` yang append-only, dan
 * itulah satu-satunya sumber SCR-M04 Log Perubahan Hak Akses (ADR-0003).
 * Menulis salah satu tanpa yang lain menghilangkan riwayat secara permanen,
 * karena itu keduanya dikurung dalam satu transaksi di sini.
 *
 * Kelas ini tidak punya layar. Layar kelola pengguna adalah SCR-M04 di Group M;
 * yang lahir sekarang hanya layanannya, supaya test isolasi
 * `docs/architecture/database-schema.md` §8 no. 3 dan no. 4 menguji kode
 * sungguhan, bukan baris event yang ditulis oleh test itu sendiri.
 *
 * Kelas ini tidak memeriksa wewenang pemanggilnya. Yang menjaga bahwa hanya
 * Admin boleh memanggilnya adalah Gate `user-role.manage` di titik panggil.
 */
class TenantRoleAssignment
{
    public function __construct(
        protected AbilityResolver $abilities,
    ) {}

    /**
     * Beri pengguna satu role di satu tenant.
     *
     * Peristiwanya `granted` bila pasangan pengguna-tenant ini belum pernah
     * punya riwayat, dan `reactivated` bila pernah — pemberian ulang setelah
     * pencabutan tidak boleh terbaca sebagai pemberian pertama.
     */
    public function grant(User $user, Tenant $tenant, Role $role, User $actor, ?string $note = null): UserTenantRole
    {
        if ($this->currentRow($user, $tenant) !== null) {
            throw RoleAssignmentException::alreadyGranted($user->id, $tenant->id);
        }

        $hasHistory = UserTenantRoleEvent::query()
            ->where('user_id', $user->id)
            ->where('tenant_id', $tenant->id)
            ->exists();

        return DB::transaction(function () use ($user, $tenant, $role, $actor, $note, $hasHistory): UserTenantRole {
            $assignment = UserTenantRole::query()->create([
                'user_id' => $user->id,
                'tenant_id' => $tenant->id,
                'role_id' => $role->id,
                'granted_at' => now(),
                'granted_by' => $actor->id,
            ]);

            $this->recordEvent(
                $user, $tenant, $role, $actor,
                $hasHistory ? 'reactivated' : 'granted',
                $note,
            );

            $this->abilities->flush();

            return $assignment;
        });
    }

    /**
     * Cabut akses pengguna pada satu tenant.
     *
     * Hanya tenant ini yang terpengaruh: barisnya per pasangan pengguna-tenant,
     * jadi akses ke tenant lain tidak ikut hilang (FR-21 Pencabutan).
     */
    public function revoke(User $user, Tenant $tenant, User $actor, ?string $note = null): void
    {
        $current = $this->currentRow($user, $tenant);

        if ($current === null) {
            throw RoleAssignmentException::notGranted($user->id, $tenant->id);
        }

        DB::transaction(function () use ($user, $tenant, $actor, $note, $current): void {
            $roleId = $current->role_id;

            $current->delete();

            $this->recordEventByRoleId($user, $tenant, $roleId, $actor, 'revoked', $note);

            $this->abilities->flush();
        });
    }

    /**
     * Ganti role pengguna di satu tenant tanpa memutus aksesnya.
     *
     * Berbeda dari cabut-lalu-beri: aksesnya tidak pernah putus, dan riwayatnya
     * tercatat satu peristiwa `role_changed`, bukan dua.
     */
    public function changeRole(User $user, Tenant $tenant, Role $role, User $actor, ?string $note = null): UserTenantRole
    {
        $current = $this->currentRow($user, $tenant);

        if ($current === null) {
            throw RoleAssignmentException::notGranted($user->id, $tenant->id);
        }

        return DB::transaction(function () use ($user, $tenant, $role, $actor, $note, $current): UserTenantRole {
            $current->update([
                'role_id' => $role->id,
                'granted_at' => now(),
                'granted_by' => $actor->id,
            ]);

            $this->recordEvent($user, $tenant, $role, $actor, 'role_changed', $note);

            $this->abilities->flush();

            return $current;
        });
    }

    protected function currentRow(User $user, Tenant $tenant): ?UserTenantRole
    {
        return UserTenantRole::query()
            ->where('user_id', $user->id)
            ->where('tenant_id', $tenant->id)
            ->first();
    }

    protected function recordEvent(User $user, Tenant $tenant, Role $role, User $actor, string $event, ?string $note): void
    {
        $this->recordEventByRoleId($user, $tenant, $role->id, $actor, $event, $note);
    }

    protected function recordEventByRoleId(User $user, Tenant $tenant, string $roleId, User $actor, string $event, ?string $note): void
    {
        UserTenantRoleEvent::query()->create([
            'user_id' => $user->id,
            'tenant_id' => $tenant->id,
            'role_id' => $roleId,
            'event' => $event,
            'actor_id' => $actor->id,
            'note' => $note,
        ]);
    }
}
