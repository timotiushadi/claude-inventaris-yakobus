<?php

namespace Tests\Feature\MasterData;

use App\Models\Partner;
use App\Models\SharedMasterAuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\BuildsUsageWorld;
use Tests\TestCase;

/**
 * Checkpoint 3.5 -- SCR-L09 Master Mitra (BR-152, FR-11). Batasan "hanya
 * Admin tenant SY" diuji terpisah di
 * tests/Feature/Authorization/PartnerMasterRestrictionTest.php; berkas ini
 * menguji perilaku CRUD dan validasi biasa dari sudut pandang Admin SY.
 * Pemakaian Mitra dibaca dari aset sungguhan (checkpoint 4.5c).
 */
class PartnerMasterTest extends TestCase
{
    use BuildsTenantRoles, BuildsUsageWorld, RefreshDatabase;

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
        // CV Berkah Teknik dipakai aset SY -- tidak ikut dibuang.
        // Mitra tanpa aset boleh dibuang.
        $used = Partner::query()->create([
            'name' => 'CV Berkah Teknik', 'role' => 'vendor', 'work_category' => 'Renovasi',
            'bank_account' => 'BCA 123', 'contact_pic' => 'Budi', 'address' => 'Jl. A', 'is_active' => true,
        ]);
        $free = Partner::query()->create([
            'name' => 'Toko Baru Tanpa Pemakaian', 'role' => 'supplier', 'work_category' => null,
            'bank_account' => 'Mandiri 987', 'contact_pic' => 'Ratna', 'address' => 'Jl. B', 'is_active' => true,
        ]);
        $this->assetOf($this->sy, null, ['mitra_id' => $used->id]);

        $this->as($this->admin)->delete(route('master-data.partners.destroy'), ['ids' => [$used->id, $free->id]])
            ->assertRedirect(route('master-data.partners.index'))
            ->assertInertiaFlash('toast.type', 'warning');

        $this->assertNull($used->fresh()?->deleted_at);
        $this->assertNotNull(Partner::withTrashed()->find($free->id)?->deleted_at);
    }

    public function test_a_partner_used_only_by_another_tenants_asset_cannot_be_discarded(): void
    {
        $partner = Partner::factory()->create(['name' => 'Vendor Kapel']);
        $kapel = Tenant::factory()->create(['code' => 'JP']);
        $this->assetOf($kapel, null, ['mitra_id' => $partner->id]);

        $this->as($this->admin)->delete(route('master-data.partners.destroy'), ['ids' => [$partner->id]])
            ->assertInertiaFlash('toast.type', 'warning')
            ->assertInertiaFlash('toast.message', '0 data dihapus. Yang masih dipakai (di tenant ini atau tenant lain) tidak ikut dihapus: Vendor Kapel. Nonaktifkan saja bila tidak ingin dipakai lagi.');

        $this->assertNull($partner->fresh()?->deleted_at);
    }

    /**
     * @return array<string, mixed>
     */
    private function partnerInput(array $overrides = []): array
    {
        return [
            'name' => 'CV Telepon', 'role' => 'vendor', 'work_category' => 'Renovasi',
            'bank_account' => 'BCA 123', 'contact_pic' => 'Budi', 'address' => 'Jl. A',
            ...$overrides,
        ];
    }

    /**
     * 6.6c, N1: telepon opsional ditambah, diubah, dikosongkan; spasi dan karakter lebar nol dirapikan; 31 karakter ditolak.
     */
    public function test_n1_the_phone_is_optional_tidied_limited_to_30_characters_and_can_be_cleared(): void
    {
        $this->as($this->admin)->post(route('master-data.partners.store'), $this->partnerInput(['phone' => "  (031)  741\u{00A0}2800 \u{200B}"]))->assertSessionHasNoErrors();
        $partner = Partner::query()->where('name', 'CV Telepon')->sole();
        $this->assertSame('(031) 741 2800', $partner->phone);

        $this->as($this->admin)->put(route('master-data.partners.update', $partner), $this->partnerInput(['phone' => '0812-9999']))->assertSessionHasNoErrors();
        $this->assertSame('0812-9999', $partner->fresh()->phone);

        $this->as($this->admin)->put(route('master-data.partners.update', $partner), $this->partnerInput(['phone' => '']))->assertSessionHasNoErrors();
        $this->assertNull($partner->fresh()->phone, 'Isian kosong menjadi null, bukan teks kosong.');

        $this->as($this->admin)->put(route('master-data.partners.update', $partner), $this->partnerInput(['phone' => "\u{00A0}\u{200B}"]))->assertSessionHasNoErrors();
        $this->assertNull($partner->fresh()->phone);

        $this->as($this->admin)->put(route('master-data.partners.update', $partner), $this->partnerInput(['phone' => str_repeat('1', 30)]))->assertSessionHasNoErrors();
        $this->as($this->admin)->put(route('master-data.partners.update', $partner), $this->partnerInput(['phone' => str_repeat('1', 31)]))->assertSessionHasErrors(['phone']);
        $this->assertSame(str_repeat('1', 30), $partner->fresh()->phone);

        $this->as($this->admin)->get(route('master-data.partners.index'))->assertInertia(fn (Assert $page) => $page->where('partners.0.phone', str_repeat('1', 30)));
    }

    /**
     * 6.6c, N2: mengubah telepon saja menulis TEPAT satu jejak `updated` bagi tenant SY dengan pelakunya.
     */
    public function test_n2_changing_only_the_phone_writes_exactly_one_shared_audit_row(): void
    {
        $partner = Partner::factory()->create(['name' => 'CV Audit', 'role' => 'vendor']);
        SharedMasterAuditLog::query()->delete();

        $this->as($this->admin)->put(route('master-data.partners.update', $partner), $this->partnerInput([
            'name' => 'CV Audit', 'work_category' => $partner->work_category, 'bank_account' => $partner->bank_account,
            'contact_pic' => $partner->contact_pic, 'address' => $partner->address, 'phone' => '0317412800',
        ]))->assertSessionHasNoErrors();

        $log = SharedMasterAuditLog::query()->where('table_name', 'partners')->sole();
        $this->assertSame(['updated', $partner->id, $this->sy->id, $this->admin->id], [$log->action, $log->record_id, $log->tenant_id, $log->actor_id]);
    }

    /**
     * 6.6c, N3 (DA-c7): tambah Mitra dari wizard aset tidak membawa telepon.
     */
    public function test_n3_the_wizard_partner_has_no_phone(): void
    {
        $wizardAdmin = $this->userWithRole($this->sy, $this->roleWith('wizard-admin', ['asset.manage', 'asset.bulk-draft', 'master.partner.manage']));
        $this->as($wizardAdmin)->post(route('assets.wizard-partners.store'), $this->partnerInput(['name' => 'CV Wizard']))->assertRedirect();

        $partner = Partner::query()->where('name', 'CV Wizard')->sole();
        $this->assertNull($partner->phone);
        $this->assertSame(Partner::ROLE_SUPPLIER, $partner->role);
    }

    /**
     * Masuk sebagai pengguna dengan tenant SY aktif di session.
     */
    private function as(User $user): self
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->sy->id]);
    }
}
