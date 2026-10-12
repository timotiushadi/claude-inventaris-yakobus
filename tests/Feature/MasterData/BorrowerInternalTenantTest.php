<?php

namespace Tests\Feature\MasterData;

use App\Models\Borrower;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsInterTenantWorld;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 5.5a tahap 2 -- penanda Peminjam Internal (`borrowers.internal_tenant_id`,
 * BR-155, G-164, G-165 butir c) di Master Peminjam: validasi, wewenang, dan isolasi.
 */
class BorrowerInternalTenantTest extends TestCase
{
    use BuildsInterTenantWorld, BuildsTenantRoles, RefreshDatabase;

    private User $admin;

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTenants();
        $this->admin = $this->userWithRole($this->origin, $this->roleWith('admin', ['master.other.manage', 'master.borrower.view']));
        $this->viewer = $this->userWithRole($this->origin, $this->roleWith('inventaris', ['master.borrower.view']));
    }

    private function as(User $user): self
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->origin->id]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function payload(string $name, array $extra = []): array
    {
        return ['name' => $name, 'institution' => 'Instansi', 'phone' => '1', 'address' => 'Jl. A', ...$extra];
    }

    public function test_admin_marks_a_borrower_as_internal_for_another_tenant(): void
    {
        $this->as($this->admin)->post(route('master-data.borrowers.store'), $this->payload('Internal — Tenant JP', ['internal_tenant_id' => $this->destination->id]))
            ->assertRedirect(route('master-data.borrowers.index'))->assertSessionHasNoErrors();

        $this->assertSame($this->destination->id, Borrower::query()->where('name', 'Internal — Tenant JP')->sole()->internal_tenant_id);
    }

    public function test_a_plain_borrower_has_no_internal_tenant_and_an_empty_value_means_none(): void
    {
        $this->as($this->admin)->post(route('master-data.borrowers.store'), $this->payload('Biasa', ['internal_tenant_id' => '']))
            ->assertSessionHasNoErrors();

        $this->assertNull(Borrower::query()->where('name', 'Biasa')->sole()->internal_tenant_id);
    }

    public function test_own_unknown_and_inactive_target_tenants_are_rejected(): void
    {
        $inactive = Tenant::factory()->create(['is_active' => false]);

        foreach ([$this->origin->id, '0198aaaa-0000-7000-8000-000000000000', $inactive->id] as $i => $target) {
            $this->as($this->admin)->post(route('master-data.borrowers.store'), $this->payload("Tolak {$i}", ['internal_tenant_id' => $target]))
                ->assertSessionHasErrors('internal_tenant_id');
        }

        $this->assertSame(0, Borrower::query()->whereNotNull('internal_tenant_id')->count());
    }

    public function test_at_most_one_active_internal_borrower_per_target_tenant(): void
    {
        $first = Borrower::factory()->create(['tenant_id' => $this->origin->id, 'internal_tenant_id' => $this->destination->id]);

        $this->as($this->admin)->post(route('master-data.borrowers.store'), $this->payload('Kedua', ['internal_tenant_id' => $this->destination->id]))
            ->assertSessionHasErrors('internal_tenant_id');

        // Tenant sasaran lain tetap boleh.
        $this->as($this->admin)->post(route('master-data.borrowers.store'), $this->payload('Ke AG', ['internal_tenant_id' => $this->outsider->id]))
            ->assertSessionHasNoErrors();

        // Setelah yang pertama nonaktif, yang kedua boleh; mengaktifkan kembali yang pertama ditolak
        // walau formulir lama tidak mengirim penanda.
        $first->update(['is_active' => false]);
        $this->as($this->admin)->post(route('master-data.borrowers.store'), $this->payload('Kedua', ['internal_tenant_id' => $this->destination->id]))
            ->assertSessionHasNoErrors();
        $this->as($this->admin)->put(route('master-data.borrowers.update', $first), $this->payload($first->name, ['is_active' => true]))
            ->assertSessionHasErrors('internal_tenant_id');
        $this->assertFalse($first->fresh()->is_active);
    }

    public function test_an_update_without_the_field_keeps_the_marker(): void
    {
        $borrower = Borrower::factory()->create(['tenant_id' => $this->origin->id, 'internal_tenant_id' => $this->destination->id]);

        $this->as($this->admin)->put(route('master-data.borrowers.update', $borrower), $this->payload('Nama Baru'))
            ->assertSessionHasNoErrors();

        $this->assertSame($this->destination->id, $borrower->fresh()->internal_tenant_id);
        $this->assertSame('Nama Baru', $borrower->fresh()->name);
    }

    public function test_changing_or_revoking_the_marker_is_refused_while_a_loan_is_open_and_allowed_after_the_return(): void
    {
        $borrower = $this->internalBorrower();
        $loan = $this->loanFor($this->assetInActiveTenant(), $borrower);

        foreach ([null, $this->outsider->id] as $newValue) {
            $this->as($this->admin)->put(route('master-data.borrowers.update', $borrower), $this->payload($borrower->name, ['internal_tenant_id' => $newValue]))
                ->assertSessionHasErrors('internal_tenant_id');
        }

        $this->assertSame($this->destination->id, $borrower->fresh()->internal_tenant_id);

        // Nilai yang sama tidak dianggap perubahan.
        $this->as($this->admin)->put(route('master-data.borrowers.update', $borrower), $this->payload($borrower->name, ['internal_tenant_id' => $this->destination->id]))
            ->assertSessionHasNoErrors();

        DB::table('asset_loans')->where('id', $loan->id)->update(['actual_return_date' => '2026-10-10']);

        $this->as($this->admin)->put(route('master-data.borrowers.update', $borrower), $this->payload($borrower->name, ['internal_tenant_id' => null]))
            ->assertSessionHasNoErrors();
        $this->assertNull($borrower->fresh()->internal_tenant_id);
    }

    public function test_only_the_manage_capability_may_write_and_other_tenants_rows_are_not_found(): void
    {
        $this->as($this->viewer)->post(route('master-data.borrowers.store'), $this->payload('X', ['internal_tenant_id' => $this->destination->id]))
            ->assertForbidden();

        $foreign = Borrower::factory()->create(['tenant_id' => $this->destination->id]);
        $this->as($this->admin)->put(route('master-data.borrowers.update', $foreign), $this->payload('Y', ['internal_tenant_id' => $this->outsider->id]))
            ->assertNotFound();
        $this->assertNull($foreign->fresh()?->internal_tenant_id);
    }

    public function test_a_borrower_pointing_at_a_tenant_that_later_became_inactive_can_still_be_edited_and_deactivated(): void
    {
        $borrower = $this->internalBorrower();
        $this->destination->update(['is_active' => false]);

        $this->as($this->admin)->put(route('master-data.borrowers.update', $borrower), $this->payload($borrower->name, ['phone' => '0215559999']))
            ->assertSessionHasNoErrors();
        $this->assertSame('0215559999', $borrower->fresh()->phone);

        $this->as($this->admin)->put(route('master-data.borrowers.update', $borrower), $this->payload($borrower->name, ['is_active' => false]))
            ->assertSessionHasNoErrors();
        $this->assertFalse($borrower->fresh()->is_active);

        // Menunjuk tenant nonaktif sebagai nilai BARU tetap ditolak.
        $this->as($this->admin)->post(route('master-data.borrowers.store'), $this->payload('Baru', ['internal_tenant_id' => $this->destination->id]))
            ->assertSessionHasErrors('internal_tenant_id');
    }

    public function test_reactivating_a_second_internal_borrower_for_the_same_target_is_refused(): void
    {
        $first = $this->internalBorrower();
        $first->update(['is_active' => false]);
        $second = Borrower::factory()->create(['tenant_id' => $this->origin->id, 'internal_tenant_id' => $this->destination->id]);

        $this->as($this->admin)->put(route('master-data.borrowers.update', $first), $this->payload($first->name, ['is_active' => true]))
            ->assertSessionHasErrors('internal_tenant_id');
        $this->assertFalse($first->fresh()->is_active);

        // Tanpa yang lain aktif, aktivasi ulang boleh.
        $second->update(['is_active' => false]);
        $this->as($this->admin)->put(route('master-data.borrowers.update', $first), $this->payload($first->name, ['is_active' => true]))
            ->assertSessionHasNoErrors();
        $this->assertTrue($first->fresh()->is_active);
    }

    public function test_the_index_payload_carries_the_marker(): void
    {
        $borrower = $this->internalBorrower();

        $this->as($this->admin)->get(route('master-data.borrowers.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('borrowers.0.internal_tenant_id', $borrower->internal_tenant_id)
                ->where('borrowers.0.internal_tenant', ['code' => 'JP']));
    }

    public function test_a_plain_row_has_no_internal_tenant_object(): void
    {
        $this->plainBorrower();

        $this->as($this->admin)->get(route('master-data.borrowers.index'))
            ->assertInertia(fn (Assert $page) => $page->where('borrowers.0.internal_tenant', null));
    }

    public function test_tenant_options_are_active_tenants_other_than_the_active_one_and_only_for_the_manager(): void
    {
        $inactive = Tenant::factory()->create(['code' => 'ZZ', 'is_active' => false]);
        $deleted = Tenant::factory()->create(['code' => 'YY']);
        $deleted->delete();

        $this->as($this->admin)->get(route('master-data.borrowers.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenant_options', [
                    ['id' => $this->outsider->id, 'code' => 'AG', 'name' => $this->outsider->name, 'inactive' => false],
                    ['id' => $this->destination->id, 'code' => 'JP', 'name' => $this->destination->name, 'inactive' => false],
                ]));

        $this->assertNotContains($inactive->id, collect($this->props($this->admin)['tenant_options'])->pluck('id')->all());

        // Pemegang lihat saja tidak menerima pilihan.
        $this->as($this->viewer)->get(route('master-data.borrowers.index'))
            ->assertInertia(fn (Assert $page) => $page->where('canManage', false)->where('tenant_options', null));
    }

    public function test_an_attached_value_stays_in_the_options_even_when_its_tenant_became_inactive(): void
    {
        $this->internalBorrower($this->destination);
        $this->destination->forceFill(['is_active' => false])->save();

        $options = collect($this->props($this->admin)['tenant_options'])->keyBy('code');

        $this->assertTrue($options['JP']['inactive']);
        $this->assertFalse($options['AG']['inactive']);
        $this->assertNotContains($this->origin->id, $options->pluck('id')->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function props(User $user): array
    {
        return $this->as($user)->get(route('master-data.borrowers.index'))->assertOk()->viewData('page')['props'];
    }
}
