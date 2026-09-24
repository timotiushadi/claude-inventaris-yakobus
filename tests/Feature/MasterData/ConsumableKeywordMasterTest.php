<?php

namespace Tests\Feature\MasterData;

use App\Models\MasterConsumableKeyword;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterConsumableKeywordSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 3.2 -- SCR-L13 Master Kata Kunci Barang Habis Pakai (BR-16,
 * BR-178, keputusan 3.2-B1).
 */
class ConsumableKeywordMasterTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    private Tenant $tenant;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterConsumableKeywordSeeder::class);
        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        $this->admin = $this->userWithRole($this->tenant, $this->roleWith('admin', ['master.other.manage']));
    }

    public function test_admin_sees_the_seeded_keywords(): void
    {
        $this->as($this->admin)->get(route('master-data.consumable-keywords.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('master-data/consumable-keywords')
                ->has('keywords', 10)
                ->where('keywords.0.keyword', 'blanko')
            );
    }

    public function test_keywords_are_stored_lowercase_and_unique(): void
    {
        $this->as($this->admin)->post(route('master-data.consumable-keywords.store'), ['keyword' => '  Spidol '])
            ->assertSessionHasNoErrors();
        $this->assertTrue(MasterConsumableKeyword::query()->where('keyword', 'spidol')->exists());

        $this->as($this->admin)->post(route('master-data.consumable-keywords.store'), ['keyword' => 'EMBER'])
            ->assertSessionHasErrors('keyword');
    }

    public function test_keywords_are_never_in_use_so_they_can_always_be_discarded(): void
    {
        $ids = MasterConsumableKeyword::query()->whereIn('keyword', ['gayung', 'ember'])->pluck('id')->all();

        $this->as($this->admin)->delete(route('master-data.consumable-keywords.destroy'), ['ids' => $ids])
            ->assertInertiaFlash('toast.type', 'success');

        $this->assertSame(8, MasterConsumableKeyword::query()->count());
    }

    public function test_roles_without_the_manage_capability_are_forbidden(): void
    {
        $sarpras = $this->userWithRole($this->tenant, $this->roleWith('sarpras', ['master.category.view', 'master.status.view']));

        $this->as($sarpras)->get(route('master-data.consumable-keywords.index'))->assertForbidden();
    }

    private function as(User $user): self
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
    }
}
