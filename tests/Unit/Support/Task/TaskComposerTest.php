<?php

namespace Tests\Unit\Support\Task;

use App\Contracts\Task\TaskProvider;
use App\Models\Role;
use App\Models\User;
use App\Support\Authorization\AbilityResolver;
use App\Support\Task\FixtureTaskProvider;
use App\Support\Task\TaskComposer;
use Mockery;
use Tests\TestCase;

/**
 * Checkpoint 2.12 -- TaskComposer. Test unit murni, tanpa DB: provider
 * dipalsukan lewat {@see FakeTaskProvider} supaya logika penggabungan/
 * pengurutan diuji dengan input yang persis dikontrol, terlepas dari angka
 * fixture (yang boleh berubah tanpa merusak test ini).
 */
class TaskComposerTest extends TestCase
{
    public function test_role_delegates_to_ability_resolver_and_returns_the_role_code(): void
    {
        $user = new User;
        $role = new Role;
        $role->code = 'inventaris';

        $abilityResolver = Mockery::mock(AbilityResolver::class);
        $abilityResolver->shouldReceive('role')->once()->with($user)->andReturn($role);

        $composer = new TaskComposer($abilityResolver, $this->fakeProvider());

        $this->assertSame('inventaris', $composer->role($user));
    }

    public function test_role_is_null_when_ability_resolver_has_no_role_for_the_user(): void
    {
        $user = new User;

        $abilityResolver = Mockery::mock(AbilityResolver::class);
        $abilityResolver->shouldReceive('role')->once()->with($user)->andReturn(null);

        $composer = new TaskComposer($abilityResolver, $this->fakeProvider());

        $this->assertNull($composer->role($user));
    }

    public function test_roles_without_scr_b02_get_no_categories_and_an_empty_list(): void
    {
        $composer = $this->composerWith($this->fakeProvider());

        foreach ([null, 'peran-tidak-dikenal', 'bendahara', 'sekretariat', 'romo'] as $role) {
            $this->assertSame([], $composer->categoriesForRole($role));
            $this->assertSame(['items' => [], 'total' => 0], $composer->items($role));
        }
    }

    public function test_admin_and_inventaris_merge_asset_draft_audit_finding_and_follow_up_in_that_order(): void
    {
        $provider = $this->fakeProvider([
            'unhandled_follow_ups' => [
                ['id' => 'tl-1', 'label' => 'Tindak lanjut', 'due_at' => null],
            ],
            'open_audit_findings' => [
                ['id' => 'aud-1', 'label' => 'Temuan', 'due_at' => null],
            ],
            'pending_asset_drafts' => [
                ['id' => 'drf-1', 'label' => 'Draft', 'due_at' => null],
            ],
        ]);

        foreach (['admin', 'inventaris'] as $role) {
            $this->assertSame(['asset_draft', 'audit_finding', 'follow_up'], $this->composerWith($provider)->categoriesForRole($role));

            $result = $this->composerWith($provider)->items($role);

            // Kategori menang atas due_at (semuanya null di sini) -- urutan
            // kategori persis CATEGORY_ORDER: asset_draft, audit_finding,
            // follow_up.
            $this->assertSame(3, $result['total']);
            $this->assertSame(['drf-1', 'aud-1', 'tl-1'], array_column($result['items'], 'id'));
            $this->assertSame(['asset_draft', 'audit_finding', 'follow_up'], array_column($result['items'], 'category'));
        }
    }

    public function test_sarpras_only_sees_po_signature(): void
    {
        $provider = $this->fakeProvider([
            'pending_po_signatures' => [
                ['id' => 'po-1', 'label' => 'PO', 'due_at' => null],
            ],
            'pending_asset_drafts' => [
                ['id' => 'drf-1', 'label' => 'Draft', 'due_at' => null],
            ],
        ]);

        $composer = $this->composerWith($provider);

        $this->assertSame(['po_signature'], $composer->categoriesForRole('sarpras'));

        $result = $composer->items('sarpras');
        $this->assertSame(['po-1'], array_column($result['items'], 'id'));
    }

    public function test_auditor_only_sees_audit_session(): void
    {
        $provider = $this->fakeProvider([
            'suspended_audit_session' => [
                ['id' => 'ses-1', 'label' => 'Sesi', 'due_at' => null],
            ],
            'open_audit_findings' => [
                ['id' => 'aud-1', 'label' => 'Temuan', 'due_at' => null],
            ],
        ]);

        $composer = $this->composerWith($provider);

        $this->assertSame(['audit_session'], $composer->categoriesForRole('auditor'));

        $result = $composer->items('auditor');
        $this->assertSame(['ses-1'], array_column($result['items'], 'id'));
    }

    public function test_items_are_ordered_by_category_then_due_at_then_id_and_never_sliced(): void
    {
        $provider = $this->fakeProvider([
            'pending_asset_drafts' => [
                ['id' => 'drf-b', 'label' => 'b', 'due_at' => '2026-01-05'],
                ['id' => 'drf-a', 'label' => 'a', 'due_at' => null],
                ['id' => 'drf-c', 'label' => 'c', 'due_at' => '2026-01-01'],
            ],
            'open_audit_findings' => [
                ['id' => 'aud-1', 'label' => 'x', 'due_at' => '2026-01-01'],
            ],
        ]);

        $result = $this->composerWith($provider)->items('inventaris');

        // asset_draft (kategori 0) semuanya lebih dulu dari audit_finding
        // (kategori 1) walau due_at audit_finding lebih awal -- prioritas
        // kategori menang atas due_at. Dalam asset_draft: drf-c (01-01),
        // drf-b (01-05), drf-a (null -> akhir).
        $this->assertSame(4, $result['total']);
        $this->assertSame(['drf-c', 'drf-b', 'drf-a', 'aud-1'], array_column($result['items'], 'id'));
    }

    private function composerWith(TaskProvider $provider): TaskComposer
    {
        return new TaskComposer(Mockery::mock(AbilityResolver::class), $provider);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function fakeProvider(array $overrides = []): TaskProvider
    {
        return new FakeTaskProvider($overrides);
    }
}

/**
 * Provider palsu untuk test unit -- setiap method mengembalikan default netral
 * (kosong) kecuali di-override lewat konstruktor. Kunci array mengikuti nama
 * method dalam snake_case, pola sama {@see FixtureTaskProvider::data()}.
 */
class FakeTaskProvider implements TaskProvider
{
    /**
     * @var array<string, mixed>
     */
    private array $data;

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function __construct(array $overrides = [])
    {
        $this->data = array_merge([
            'pending_asset_drafts' => [],
            'suspended_audit_session' => [],
            'open_audit_findings' => [],
            'unhandled_follow_ups' => [],
            'pending_po_signatures' => [],
        ], $overrides);
    }

    public function pendingAssetDrafts(): array
    {
        return $this->data['pending_asset_drafts'];
    }

    public function suspendedAuditSession(): array
    {
        return $this->data['suspended_audit_session'];
    }

    public function openAuditFindings(): array
    {
        return $this->data['open_audit_findings'];
    }

    public function unhandledFollowUps(): array
    {
        return $this->data['unhandled_follow_ups'];
    }

    public function pendingPoSignatures(): array
    {
        return $this->data['pending_po_signatures'];
    }
}
