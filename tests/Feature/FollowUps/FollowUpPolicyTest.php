<?php

namespace Tests\Feature\FollowUps;

use App\Models\FollowUpItem;
use App\Models\VendorStatusProposal;
use App\Policies\FollowUpItemPolicy;
use App\Policies\VendorStatusProposalPolicy;
use App\Support\Authorization\AbilityResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\Concerns\BuildsFollowUps;
use Tests\TestCase;

/**
 * Checkpoint 6.10a, F25 sampai F27 -- {@see FollowUpItemPolicy} dan {@see VendorStatusProposalPolicy}
 * terhadap matriks seed sungguhan (tujuh role): hanya Inventaris yang memegang `maintenance.followup.manage` dan
 * `vendor.status-proposal.approve`; kedua Policy mensyaratkan `maintenance.view` juga (pola G-225).
 */
class FollowUpPolicyTest extends TestCase
{
    use BuildsFollowUps, RefreshDatabase;

    private const ROLES = ['admin', 'inventaris', 'sarpras', 'bendahara', 'sekretariat', 'romo', 'auditor'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    /**
     * @return array<string, bool> role => jawaban
     */
    private function answersByRole(callable $ask): array
    {
        $answers = [];

        foreach (self::ROLES as $role) {
            app(AbilityResolver::class)->flush();
            $answers[$role] = $ask($this->poUser($role));
        }

        return $answers;
    }

    public function test_f25_only_the_inventory_role_may_view_the_list_and_close(): void
    {
        ['item' => $item] = $this->approvedFollowUp();
        $expected = array_fill_keys(self::ROLES, false);
        $expected['inventaris'] = true;

        $this->assertSame($expected, $this->answersByRole(fn ($user): bool => Gate::forUser($user)->allows('viewAny', FollowUpItem::class)), 'viewAny');
        $this->assertSame($expected, $this->answersByRole(fn ($user): bool => Gate::forUser($user)->allows('close', $item)), 'close');
    }

    public function test_f26_followup_manage_without_the_maintenance_view_capability_is_not_enough(): void
    {
        ['item' => $item] = $this->approvedFollowUp();
        $onlyManage = $this->userWithRole($this->tenant, $this->roleWith('hanya_kelola', ['maintenance.followup.manage']));
        $both = $this->userWithRole($this->tenant, $this->roleWith('kelola_dan_lihat', ['maintenance.followup.manage', 'maintenance.view']));
        $onlyView = $this->userWithRole($this->tenant, $this->roleWith('hanya_lihat', ['maintenance.view']));

        foreach ([$onlyManage, $both, $onlyView] as $user) {
            app(AbilityResolver::class)->flush();
            $expected = $user->is($both);
            $this->assertSame($expected, Gate::forUser($user)->allows('viewAny', FollowUpItem::class));
            $this->assertSame($expected, Gate::forUser($user)->allows('close', $item));
        }
    }

    public function test_f27_only_the_inventory_role_may_view_the_pending_proposal_list(): void
    {
        $expected = array_fill_keys(self::ROLES, false);
        $expected['inventaris'] = true;

        $this->assertSame($expected, $this->answersByRole(fn ($user): bool => Gate::forUser($user)->allows('viewAny', VendorStatusProposal::class)));

        $onlyApprove = $this->userWithRole($this->tenant, $this->roleWith('hanya_setujui', ['vendor.status-proposal.approve']));
        app(AbilityResolver::class)->flush();
        $this->assertFalse(Gate::forUser($onlyApprove)->allows('viewAny', VendorStatusProposal::class), 'Tanpa maintenance.view = ditolak.');
    }
}
