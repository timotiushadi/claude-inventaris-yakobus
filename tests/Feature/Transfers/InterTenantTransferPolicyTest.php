<?php

namespace Tests\Feature\Transfers;

use App\Models\InterTenantTransfer;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Policy Buku Hibah sisi asal (checkpoint 5.6a): tiap method memeriksa kapabilitasnya SENDIRI
 * (ADR-0003) lalu batasan sisi. Pemegang kapabilitas di tenant TUJUAN, atau pada baris Pinjam,
 * tetap ditolak.
 */
class InterTenantTransferPolicyTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    private Tenant $sy;

    private Tenant $jp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([TenantSeeder::class, RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class]);
        $this->sy = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->jp = Tenant::query()->where('code', 'JP')->firstOrFail();
        app(TenantContext::class)->set($this->sy, remember: false);
    }

    private function user(string $role, Tenant $tenant): User
    {
        return $this->userWithRole($tenant, Role::query()->where('code', $role)->firstOrFail());
    }

    public function test_each_method_checks_its_own_capability_on_the_origin_side(): void
    {
        $grant = InterTenantTransfer::factory()->grant()->create(['from_tenant_id' => $this->sy->id, 'to_tenant_id' => $this->jp->id]);

        // [role, lihat/cetak BA, unggah, batal]
        foreach ([
            'admin' => [true, true, true], 'inventaris' => [true, true, true], 'sarpras' => [true, false, false],
            'romo' => [true, false, false], 'bendahara' => [false, false, false], 'sekretariat' => [false, false, false], 'auditor' => [false, false, false],
        ] as $role => [$view, $upload, $cancel]) {
            $user = $this->user($role, $this->sy);

            $this->assertSame($view, $user->can('viewGrantDocument', $grant), "{$role} lihat");
            $this->assertSame($upload, $user->can('uploadGrantDocument', $grant), "{$role} unggah");
            $this->assertSame($cancel, $user->can('cancelGrant', $grant), "{$role} batal");
        }
    }

    public function test_the_destination_tenant_is_refused_even_with_every_capability(): void
    {
        $grant = InterTenantTransfer::factory()->grant()->create(['from_tenant_id' => $this->sy->id, 'to_tenant_id' => $this->jp->id]);
        $admin = $this->user('admin', $this->jp);
        app(TenantContext::class)->set($this->jp, remember: false);

        $this->assertFalse($admin->can('viewGrantDocument', $grant));
        $this->assertFalse($admin->can('uploadGrantDocument', $grant));
        $this->assertFalse($admin->can('cancelGrant', $grant));
    }

    public function test_a_loan_row_is_never_a_grant_document(): void
    {
        $loan = InterTenantTransfer::factory()->create(['from_tenant_id' => $this->sy->id, 'to_tenant_id' => $this->jp->id]);
        $admin = $this->user('admin', $this->sy);

        $this->assertFalse($admin->can('viewGrantDocument', $loan));
        $this->assertFalse($admin->can('uploadGrantDocument', $loan));
        $this->assertFalse($admin->can('cancelGrant', $loan));
    }
}
