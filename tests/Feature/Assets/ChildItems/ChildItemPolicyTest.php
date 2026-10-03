<?php

namespace Tests\Feature\Assets\ChildItems;

use App\Models\MasterStatus;
use App\Models\Role;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PreparesChildItemTests;
use Tests\TestCase;

/**
 * Checkpoint 4.5a -- `AssetPolicy::manageChildItems` per ketujuh role (matriks
 * PRD-10 sungguhan: Admin, Inventaris, Sie Sarpras memegang
 * `asset.child-item.manage`), aset tenant lain, dan aset berstatus milik proses.
 */
class ChildItemPolicyTest extends TestCase
{
    use PreparesChildItemTests, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedChildItemWorld();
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

    #[DataProvider('roles')]
    public function test_manage_child_items_follows_the_capability_of_each_role(string $roleCode, bool $allowed): void
    {
        $user = $this->userWithRole($this->tenant, Role::query()->where('code', $roleCode)->firstOrFail());

        $this->assertSame($allowed, $user->can('manageChildItems', $this->asset()));
    }

    #[DataProvider('processOwnedStatuses')]
    public function test_the_policy_decides_authority_only_and_leaves_process_owned_assets_to_the_writer(string $statusCode): void
    {
        $user = $this->userWithRole($this->tenant, Role::query()->where('code', 'admin')->firstOrFail());

        // Penolakan aset milik proses ada di ChildItemEditor/ChildItemSettler (422), bukan di Policy.
        $this->assertTrue($user->can('manageChildItems', $this->asset([], null, $statusCode)));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function processOwnedStatuses(): array
    {
        return [
            'dihibahkan' => ['DIHIBAHKAN'],
            'hilang' => ['HILANG'],
            'dihapus' => ['DIHAPUS'],
        ];
    }

    public function test_a_locking_status_added_by_the_admin_is_not_process_owned(): void
    {
        $user = $this->userWithRole($this->tenant, Role::query()->where('code', 'admin')->firstOrFail());
        $custom = MasterStatus::factory()->create(['mengunci_transaksi' => true]);

        $this->assertTrue($user->can('manageChildItems', $this->asset(['master_status_id' => $custom->id])));
    }
}
