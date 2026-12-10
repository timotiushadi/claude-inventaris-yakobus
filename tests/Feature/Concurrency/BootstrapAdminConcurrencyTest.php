<?php

namespace Tests\Feature\Concurrency;

use App\Exceptions\InitialAccountException;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Models\UserTenantRoleEvent;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\GeneratesTestPasswords;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\TestCase;

/**
 * Jalur D, checkpoint D.2 (G-356), T17: dua operator menjalankan `users:bootstrap-admin` BERSAMAAN pada server
 * tanpa Admin, dengan email berbeda dan tanpa `--allow-additional-admin`, dari dua proses PHP terpisah ke satu
 * MySQL/MariaDB sungguhan. Penulis mengunci baris role `admin` (kunci utama) sebagai pernyataan pertama
 * transaksi dan membaca "Admin aktif sudah ada" SESUDAH kunci, jadi yang kedua melihat hasil yang pertama dan
 * ditolak `admin_exists`.
 *
 * Titik tahan: induk memegang kunci baris `roles` kode `admin`; KEDUA anak tertahan di kunci itu (diamati lewat
 * `waitUntilBlocked`, bukan jeda buta), baru dilepas. Tanpa kunci itu anak tidak pernah tertahan (tes merah di
 * `waitUntilBlocked`); dengan pemeriksaan dipindah ke SEBELUM kunci, keduanya lolos (tes merah di assert).
 * Jalan juga di job MariaDB 12.3 (pola kunci sama; ADR-0015).
 */
#[Group('mysql')]
class BootstrapAdminConcurrencyTest extends TestCase
{
    use BuildsConcurrencyWorld, GeneratesTestPasswords, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    public function test_t17_two_simultaneous_bootstraps_create_exactly_one_admin_per_tenant(): void
    {
        $adminRoleId = (string) Role::query()->where('code', 'admin')->value('id');
        $this->assertNotSame('', $adminRoleId);

        $results = $this->raceBehindRowLock('roles', $adminRoleId, [
            ['bootstrap_admin', ['email' => 'satu@paroki.test', 'name' => 'Admin Satu', 'password' => $this->strongPassword()]],
            ['bootstrap_admin', ['email' => 'dua@paroki.test', 'name' => 'Admin Dua', 'password' => $this->strongPassword()]],
        ]);

        $succeeded = array_values(array_filter($results, fn (array $r): bool => $r['ok']));
        $failed = array_values(array_filter($results, fn (array $r): bool => ! $r['ok']));

        $this->assertCount(1, $succeeded, 'Tepat satu operator berhasil: '.json_encode($results));
        $this->assertCount(1, $failed, json_encode($results));
        $this->assertSame(InitialAccountException::class, $failed[0]['exception']['class']);
        $this->assertSame(InitialAccountException::REASON_ADMIN_EXISTS, $failed[0]['exception']['reason']);

        $winner = (string) $succeeded[0]['data']['email'];
        $loser = $winner === 'satu@paroki.test' ? 'dua@paroki.test' : 'satu@paroki.test';

        // Admin AKTIF per tenant tepat satu (pemilik role `admin` dengan is_active).
        foreach (Tenant::query()->get() as $tenant) {
            $this->assertSame(
                1,
                UserTenantRole::query()->where('tenant_id', $tenant->id)->where('role_id', $adminRoleId)->count(),
                "Tenant {$tenant->code} punya tepat satu Admin.",
            );
        }

        $this->assertTrue(User::query()->where('email', $winner)->exists());
        $this->assertFalse(User::query()->withTrashed()->where('email', $loser)->exists(), 'Yang kalah tidak meninggalkan akun.');
        $this->assertSame(3, UserTenantRoleEvent::query()->count());
    }
}
