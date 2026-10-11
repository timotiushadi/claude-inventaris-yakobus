<?php

namespace Tests\Feature\Assets;

use App\Models\Asset;
use App\Models\MasterStatus;
use App\Models\Role;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 4.4a -- `AssetPolicy::changeStatus` per ketujuh role memakai
 * matriks seed sungguhan (PRD-10): Admin, Inventaris, dan Sie Sarpras boleh
 * mengubah status di luar audit; empat role lain tidak.
 */
class AssetPolicyTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([TenantSeeder::class, RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class, MasterStatusSeeder::class]);
        $this->tenant = Tenant::query()->where('code', 'SY')->firstOrFail();
        app(TenantContext::class)->set($this->tenant);
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function roles(): array
    {
        return [
            'admin' => ['admin', true],
            'inventaris' => ['inventaris', true],
            'sarpras' => ['sarpras', true],
            'bendahara' => ['bendahara', false],
            'sekretariat' => ['sekretariat', false],
            'romo' => ['romo', false],
            'auditor' => ['auditor', false],
        ];
    }

    private function assetWithStatus(string $code): Asset
    {
        return Asset::factory()->create([
            'tenant_id' => $this->tenant->id,
            'master_status_id' => MasterStatus::query()->where('code', $code)->value('id'),
        ]);
    }

    #[DataProvider('roles')]
    public function test_change_status_follows_the_capability_of_each_role(string $roleCode, bool $allowed): void
    {
        $user = $this->userWithRole($this->tenant, Role::query()->where('code', $roleCode)->firstOrFail());

        $this->assertSame($allowed, $user->can('changeStatus', $this->assetWithStatus('BAIK')));
    }

    #[DataProvider('roles')]
    public function test_update_follows_the_manage_capability_of_each_role(string $roleCode, bool $allowed): void
    {
        $user = $this->userWithRole($this->tenant, Role::query()->where('code', $roleCode)->firstOrFail());

        $this->assertSame($allowed, $user->can('update', $this->assetWithStatus('BAIK')));
    }

    #[DataProvider('roles')]
    public function test_move_follows_the_capability_of_each_role(string $roleCode, bool $allowed): void
    {
        $user = $this->userWithRole($this->tenant, Role::query()->where('code', $roleCode)->firstOrFail());

        $this->assertSame($allowed, $user->can('move', $this->assetWithStatus('BAIK')));
    }

    #[DataProvider('roles')]
    public function test_record_loan_follows_the_capability_of_each_role(string $roleCode, bool $allowed): void
    {
        $user = $this->userWithRole($this->tenant, Role::query()->where('code', $roleCode)->firstOrFail());

        $this->assertSame($allowed, $user->can('recordLoan', $this->assetWithStatus('BAIK')));
    }

    public function test_record_loan_ignores_the_asset_status(): void
    {
        $user = $this->userWithRole($this->tenant, Role::query()->where('code', 'admin')->firstOrFail());

        // Larangan status/PO ditegakkan AssetLoanRecorder (422), dan pengembalian selalu boleh (G-86).
        $this->assertTrue($user->can('recordLoan', $this->assetWithStatus('DIHAPUS')));
    }

    public function test_move_ignores_the_asset_status(): void
    {
        $user = $this->userWithRole($this->tenant, Role::query()->where('code', 'admin')->firstOrFail());

        // Larangan status yang mengunci transaksi ditegakkan AssetMover (422), bukan Policy (403).
        $this->assertTrue($user->can('move', $this->assetWithStatus('DIHAPUS')));
    }

    public function test_update_ignores_the_asset_status(): void
    {
        $user = $this->userWithRole($this->tenant, Role::query()->where('code', 'admin')->firstOrFail());

        // Pembatasan status milik proses ditegakkan AssetEditor (422), bukan Policy (403).
        $this->assertTrue($user->can('update', $this->assetWithStatus('DIHAPUS')));
    }

    public function test_the_policy_decides_authority_only_and_ignores_the_asset_status(): void
    {
        $user = $this->userWithRole($this->tenant, Role::query()->where('code', 'admin')->firstOrFail());

        // Aturan "status milik proses" ditegakkan AssetStatusChanger (422), bukan Policy (403).
        $this->assertTrue($user->can('changeStatus', $this->assetWithStatus('DIHAPUS')));
    }
}
