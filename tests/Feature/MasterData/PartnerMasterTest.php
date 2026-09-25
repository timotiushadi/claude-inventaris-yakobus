<?php

namespace Tests\Feature\MasterData;

use App\Models\Partner;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 3.5 -- SCR-L09 Master Mitra (BR-152, FR-11). Batasan "hanya
 * Admin tenant SY" diuji terpisah di
 * tests/Feature/Authorization/PartnerMasterRestrictionTest.php; berkas ini
 * menguji perilaku CRUD dan validasi biasa dari sudut pandang Admin SY.
 */
class PartnerMasterTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    private Tenant $sy;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sy = Tenant::factory()->create(['code' => 'SY']);
        $this->admin = $this->userWithRole($this->sy, $this->roleWith('admin', ['master.reference.view', 'master.partner.manage']));
    }

    public function test_admin_of_sy_sees_the_partner_list(): void
    {
        Partner::query()->create([
            'name' => 'CV Berkah Teknik', 'role' => 'vendor', 'work_category' => 'Renovasi',
            'bank_account' => 'BCA 123', 'contact_pic' => 'Budi', 'address' => 'Jl. A', 'is_active' => true,
        ]);

        $this->as($this->admin)->get(route('master-data.partners.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('master-data/partners')
                ->has('partners', 1)
                ->where('partners.0.name', 'CV Berkah Teknik')
                ->where('canManage', true)
            );
    }

    public function test_work_category_is_required_only_when_role_is_vendor_or_both(): void
    {
        $this->as($this->admin)->post(route('master-data.partners.store'), [
            'name' => 'Toko Sumber Rejeki',
            'role' => 'supplier',
            'bank_account' => 'Mandiri 987',
            'contact_pic' => 'Ratna',
            'address' => 'Jl. B',
        ])->assertSessionHasNoErrors();

        $this->as($this->admin)->post(route('master-data.partners.store'), [
            'name' => 'CV Tanpa Kategori',
            'role' => 'vendor',
            'bank_account' => 'BCA 456',
            'contact_pic' => 'Andi',
            'address' => 'Jl. C',
        ])->assertSessionHasErrors('work_category');
    }

    public function test_names_must_be_unique_among_partners_that_are_not_discarded(): void
    {
        Partner::query()->create([
            'name' => 'CV Berkah Teknik', 'role' => 'vendor', 'work_category' => 'Renovasi',
            'bank_account' => 'BCA 123', 'contact_pic' => 'Budi', 'address' => 'Jl. A', 'is_active' => true,
        ]);

        $this->as($this->admin)->post(route('master-data.partners.store'), [
            'name' => 'cv   berkah teknik',
            'role' => 'supplier',
            'bank_account' => 'BCA 999',
            'contact_pic' => 'Lain',
            'address' => 'Jl. D',
        ])->assertSessionHasErrors('name');
    }

    public function test_bulk_discard_keeps_partners_that_are_still_used_and_names_them(): void
    {
        // CV Berkah Teknik dipakai 6 aset SY di fixture (lihat
        // database/fixtures/asset-usage/SY.php) -- tidak ikut dibuang.
        // Nama di luar fixture dibaca nol pemakaian -- boleh dibuang.
        $used = Partner::query()->create([
            'name' => 'CV Berkah Teknik', 'role' => 'vendor', 'work_category' => 'Renovasi',
            'bank_account' => 'BCA 123', 'contact_pic' => 'Budi', 'address' => 'Jl. A', 'is_active' => true,
        ]);
        $free = Partner::query()->create([
            'name' => 'Toko Baru Tanpa Pemakaian', 'role' => 'supplier', 'work_category' => null,
            'bank_account' => 'Mandiri 987', 'contact_pic' => 'Ratna', 'address' => 'Jl. B', 'is_active' => true,
        ]);

        $this->as($this->admin)->delete(route('master-data.partners.destroy'), ['ids' => [$used->id, $free->id]])
            ->assertRedirect(route('master-data.partners.index'))
            ->assertInertiaFlash('toast.type', 'warning');

        $this->assertNull($used->fresh()?->deleted_at);
        $this->assertNotNull(Partner::withTrashed()->find($free->id)?->deleted_at);
    }

    /**
     * Masuk sebagai pengguna dengan tenant SY aktif di session.
     */
    private function as(User $user): self
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->sy->id]);
    }
}
