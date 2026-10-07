<?php

namespace Tests\Feature\MasterData;

use App\Models\Borrower;
use App\Models\Division;
use App\Models\Tenant;
use App\Models\TransferReason;
use App\Models\User;
use App\Models\WorkType;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\TenantMasterSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\BuildsUsageWorld;
use Tests\TestCase;

/**
 * Checkpoint 3.4 -- master bertenant sederhana: Divisi Pengelola (SCR-L14,
 * BR-62), Alasan Pemindahan (SCR-L08, BR-141) dan Peminjam (SCR-L11, BR-148,
 * BR-155); keputusan 3.4-A sampai 3.4-E. Angka pemakaian Divisi dibaca dari aset
 * sungguhan (checkpoint 4.5c); Alasan Pemindahan dan Peminjam belum punya tabel
 * pemakai (Fase 5), jadi selalu nol.
 */
class TenantMastersTest extends TestCase
{
    use BuildsTenantRoles, BuildsUsageWorld, RefreshDatabase;

    private Tenant $tenant;

    private Tenant $other;

    private User $admin;

    private User $inventaris;

    private User $sarpras;

    private User $auditor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        $this->other = Tenant::factory()->create(['code' => 'JP']);
        $this->admin = $this->userWithRole($this->tenant, $this->roleWith('admin', ['master.other.manage', 'master.borrower.view']));
        $this->inventaris = $this->userWithRole($this->tenant, $this->roleWith('inventaris', ['master.borrower.view']));
        $this->sarpras = $this->userWithRole($this->tenant, $this->roleWith('sarpras', ['master.borrower.view']));
        $this->auditor = $this->userWithRole($this->tenant, $this->roleWith('auditor', ['master.status.view']));
    }

    // -- Divisi & Alasan Pemindahan: Admin saja ---------------------------

    public function test_admin_manages_a_division(): void
    {
        $this->as($this->admin)->post(route('master-data.divisions.store'), ['name' => '  Anak   Muda '])
            ->assertRedirect(route('master-data.divisions.index'))
            ->assertInertiaFlash('toast.type', 'success');

        $division = Division::withoutGlobalScopes()->where('name', 'Anak Muda')->sole();
        $this->assertSame($this->tenant->id, $division->tenant_id);
        $this->assertTrue($division->is_active);

        $this->as($this->admin)->put(route('master-data.divisions.update', $division), ['name' => 'Orang Muda Katolik', 'is_active' => false])
            ->assertRedirect(route('master-data.divisions.index'));
        $this->assertSame('Orang Muda Katolik', $division->fresh()?->name);
        $this->assertFalse($division->fresh()?->is_active);

        $this->as($this->admin)->delete(route('master-data.divisions.destroy'), ['ids' => [$division->id]])
            ->assertInertiaFlash('toast.type', 'success');
        $this->assertSoftDeleted('divisions', ['id' => $division->id]);
    }

    public function test_admin_manages_a_transfer_reason(): void
    {
        $this->as($this->admin)->post(route('master-data.transfer-reasons.store'), ['name' => 'Renovasi'])
            ->assertRedirect(route('master-data.transfer-reasons.index'));

        $reason = TransferReason::withoutGlobalScopes()->where('name', 'Renovasi')->sole();
        $this->assertSame($this->tenant->id, $reason->tenant_id);

        $this->as($this->admin)->put(route('master-data.transfer-reasons.update', $reason), ['name' => 'Renovasi Gedung']);
        $this->assertSame('Renovasi Gedung', $reason->fresh()?->name);

        $this->as($this->admin)->delete(route('master-data.transfer-reasons.destroy'), ['ids' => [$reason->id]]);
        $this->assertSoftDeleted('master_transfer_reasons', ['id' => $reason->id]);
    }

    public function test_only_admin_reaches_divisions_and_transfer_reasons(): void
    {
        $division = $this->division($this->tenant, 'Liturgi');
        $reason = $this->reason($this->tenant, 'Perbaikan');

        foreach ([$this->inventaris, $this->sarpras, $this->auditor] as $user) {
            $this->as($user)->get(route('master-data.divisions.index'))->assertForbidden();
            $this->as($user)->post(route('master-data.divisions.store'), ['name' => 'Baru'])->assertForbidden();
            $this->as($user)->put(route('master-data.divisions.update', $division), ['name' => 'Baru'])->assertForbidden();
            $this->as($user)->delete(route('master-data.divisions.destroy'), ['ids' => [$division->id]])->assertForbidden();

            $this->as($user)->get(route('master-data.transfer-reasons.index'))->assertForbidden();
            $this->as($user)->post(route('master-data.transfer-reasons.store'), ['name' => 'Baru'])->assertForbidden();
            $this->as($user)->put(route('master-data.transfer-reasons.update', $reason), ['name' => 'Baru'])->assertForbidden();
            $this->as($user)->delete(route('master-data.transfer-reasons.destroy'), ['ids' => [$reason->id]])->assertForbidden();
        }

        $this->assertSame('Liturgi', $division->fresh()?->name);
        $this->assertSame('Perbaikan', $reason->fresh()?->name);
    }

    // -- Peminjam: Admin kelola, Inventaris dan Sarpras lihat -------------

    public function test_admin_manages_a_borrower_with_every_field_required(): void
    {
        $data = ['name' => 'Komunitas Lansia', 'institution' => 'Paroki Tetangga', 'phone' => '081234567890', 'address' => 'Jl. Melati 3'];

        $this->as($this->admin)->post(route('master-data.borrowers.store'), $data)
            ->assertRedirect(route('master-data.borrowers.index'))
            ->assertInertiaFlash('toast.type', 'success');

        $borrower = Borrower::withoutGlobalScopes()->where('name', 'Komunitas Lansia')->sole();
        $this->assertSame($this->tenant->id, $borrower->tenant_id);
        $this->assertSame('Jl. Melati 3', $borrower->address);

        foreach (['name', 'institution', 'phone', 'address'] as $field) {
            $this->as($this->admin)->post(route('master-data.borrowers.store'), [...$data, 'name' => 'Lain '.$field, $field => ''])
                ->assertSessionHasErrors($field);
        }

        $this->as($this->admin)->put(route('master-data.borrowers.update', $borrower), [...$data, 'phone' => '0215550001', 'is_active' => false]);
        $this->assertSame('0215550001', $borrower->fresh()?->phone);
        $this->assertFalse($borrower->fresh()?->is_active);

        $this->as($this->admin)->delete(route('master-data.borrowers.destroy'), ['ids' => [$borrower->id]]);
        $this->assertSoftDeleted('borrowers', ['id' => $borrower->id]);
    }

    public function test_inventaris_and_sarpras_only_view_borrowers(): void
    {
        $borrower = $this->borrower($this->tenant, 'Komunitas Lansia');

        foreach ([$this->inventaris, $this->sarpras] as $user) {
            $this->as($user)->get(route('master-data.borrowers.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('canManage', false)->has('borrowers', 1));

            $this->as($user)->post(route('master-data.borrowers.store'), ['name' => 'Baru', 'institution' => 'X', 'phone' => '1', 'address' => 'Y'])->assertForbidden();
            $this->as($user)->put(route('master-data.borrowers.update', $borrower), ['name' => 'Baru', 'institution' => 'X', 'phone' => '1', 'address' => 'Y'])->assertForbidden();
            $this->as($user)->delete(route('master-data.borrowers.destroy'), ['ids' => [$borrower->id]])->assertForbidden();
        }

        $this->as($this->auditor)->get(route('master-data.borrowers.index'))->assertForbidden();
        $this->assertSame('Komunitas Lansia', $borrower->fresh()?->name);

        $this->as($this->admin)->get(route('master-data.borrowers.index'))
            ->assertInertia(fn (Assert $page) => $page->where('canManage', true));
    }

    // -- Nama persis sama ditolak (3.4-D) ---------------------------------

    public function test_an_exact_duplicate_name_is_rejected_ignoring_case_and_spaces(): void
    {
        $this->division($this->tenant, 'Kelompok Kategorial');
        $this->reason($this->tenant, 'Penataan Ulang');
        $this->borrower($this->tenant, 'Komunitas Lansia');

        $this->as($this->admin)->post(route('master-data.divisions.store'), ['name' => 'kelompok  KATEGORIAL'])->assertSessionHasErrors('name');
        $this->as($this->admin)->post(route('master-data.transfer-reasons.store'), ['name' => 'penataanulang'])->assertSessionHasErrors('name');
        $this->as($this->admin)->post(route('master-data.borrowers.store'), ['name' => 'KOMUNITAS LANSIA', 'institution' => 'X', 'phone' => '1', 'address' => 'Y'])->assertSessionHasErrors('name');

        $this->assertSame(1, Division::query()->count());
        $this->assertSame(1, TransferReason::query()->count());
        $this->assertSame(1, Borrower::query()->count());
    }

    public function test_the_same_name_is_allowed_in_another_tenant_after_discard_and_on_the_row_itself(): void
    {
        $this->division($this->other, 'Liturgi');
        $mine = $this->division($this->tenant, 'Sekretariat');

        $this->as($this->admin)->post(route('master-data.divisions.store'), ['name' => 'Liturgi'])->assertSessionHasNoErrors();
        $this->as($this->admin)->put(route('master-data.divisions.update', $mine), ['name' => 'SEKRETARIAT'])->assertSessionHasNoErrors();

        $mine->discard();
        $this->as($this->admin)->post(route('master-data.divisions.store'), ['name' => 'Sekretariat'])->assertSessionHasNoErrors();
        $this->assertSame(2, Division::query()->where('name', 'like', 'Liturgi')->orWhere('name', 'Sekretariat')->count());
    }

    // -- Isolasi tenant ----------------------------------------------------

    public function test_rows_of_another_tenant_are_invisible_and_untouchable(): void
    {
        $division = $this->division($this->other, 'Rahasia');
        $reason = $this->reason($this->other, 'Rahasia');
        $borrower = $this->borrower($this->other, 'Rahasia');

        $this->as($this->admin)->put(route('master-data.divisions.update', $division), ['name' => 'Diubah'])->assertNotFound();
        $this->as($this->admin)->put(route('master-data.transfer-reasons.update', $reason), ['name' => 'Diubah'])->assertNotFound();
        $this->as($this->admin)->put(route('master-data.borrowers.update', $borrower), ['name' => 'Diubah', 'institution' => 'X', 'phone' => '1', 'address' => 'Y'])->assertNotFound();

        $this->as($this->admin)->delete(route('master-data.divisions.destroy'), ['ids' => [$division->id]])->assertNotFound();
        $this->as($this->admin)->delete(route('master-data.transfer-reasons.destroy'), ['ids' => [$reason->id]])->assertNotFound();
        $this->as($this->admin)->delete(route('master-data.borrowers.destroy'), ['ids' => [$borrower->id]])->assertNotFound();

        $this->as($this->admin)->get(route('master-data.divisions.index'))->assertInertia(fn (Assert $page) => $page->has('divisions', 0));
        $this->as($this->admin)->get(route('master-data.transfer-reasons.index'))->assertInertia(fn (Assert $page) => $page->has('reasons', 0));
        $this->as($this->admin)->get(route('master-data.borrowers.index'))->assertInertia(fn (Assert $page) => $page->has('borrowers', 0));

        $this->assertSame('Rahasia', Division::withoutGlobalScopes()->find($division->id)?->name);
    }

    // -- Pemakaian & buang -------------------------------------------------

    public function test_a_row_used_by_assets_is_not_discarded_but_the_rest_are(): void
    {
        // Dua aset SY memakai Divisi "Liturgi"; aset Kapel di Divisi sendiri tidak ikut terhitung.
        $used = $this->division($this->tenant, 'Liturgi');
        $free = $this->division($this->tenant, 'Sekretariat');
        $first = $this->assetOf($this->tenant, null, ['division_id' => $used->id]);
        $this->siblingOf($first);
        $this->assetOf($this->other);

        $this->as($this->admin)->get(route('master-data.divisions.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('divisions.0.name', 'Liturgi')
                ->where('divisions.0.usage', 2)
                ->where('divisions.1.name', 'Sekretariat')
                ->where('divisions.1.usage', 0));

        $this->as($this->admin)->delete(route('master-data.divisions.destroy'), ['ids' => [$used->id, $free->id]])
            ->assertInertiaFlash('toast.type', 'warning');

        $this->assertNotSoftDeleted('divisions', ['id' => $used->id]);
        $this->assertSoftDeleted('divisions', ['id' => $free->id]);
    }

    public function test_a_division_used_by_another_tenants_asset_is_a_different_row_and_stays_free_here(): void
    {
        // Divisi bertenant: nama kembar di tenant lain adalah baris lain.
        $mine = $this->division($this->tenant, 'Liturgi');
        $this->assetOf($this->other, null, ['division_id' => $this->division($this->other, 'Liturgi')->id]);

        $this->as($this->admin)->delete(route('master-data.divisions.destroy'), ['ids' => [$mine->id]])
            ->assertInertiaFlash('toast.type', 'success');

        $this->assertSoftDeleted('divisions', ['id' => $mine->id]);
    }

    public function test_borrowers_and_reasons_have_no_user_table_yet_so_they_show_zero_and_can_be_discarded(): void
    {
        // Pemakai Peminjam dan Alasan Pemindahan baru lahir di Fase 5 (modul
        // Pemindahan & Peminjaman); sampai itu provider menjawab nol eksplisit.
        // Menambah jalurnya wajib mengubah tes ini.
        $borrower = $this->borrower($this->tenant, 'Internal — Tenant JP');
        $reason = $this->reason($this->tenant, 'Peminjaman');

        $this->as($this->admin)->get(route('master-data.borrowers.index'))
            ->assertInertia(fn (Assert $page) => $page->where('borrowers.0.usage', 0));
        $this->as($this->admin)->get(route('master-data.transfer-reasons.index'))
            ->assertInertia(fn (Assert $page) => $page->where('reasons.0.usage', 0));

        $this->as($this->admin)->delete(route('master-data.borrowers.destroy'), ['ids' => [$borrower->id]])->assertInertiaFlash('toast.type', 'success');
        $this->as($this->admin)->delete(route('master-data.transfer-reasons.destroy'), ['ids' => [$reason->id]])->assertInertiaFlash('toast.type', 'success');

        $this->assertSoftDeleted('borrowers', ['id' => $borrower->id]);
        $this->assertSoftDeleted('master_transfer_reasons', ['id' => $reason->id]);
    }

    // -- Seed (3.4-A sampai 3.4-C) -----------------------------------------

    public function test_the_seed_fills_every_tenant_and_repeating_it_adds_nothing(): void
    {
        $this->seed(TenantSeeder::class);
        $this->seed(TenantMasterSeeder::class);

        // Jenis Pekerjaan belum punya tabel pemakai (Fase 6), jadi boleh dibuang.
        $discarded = WorkType::withoutGlobalScopes()->where('name', 'Kalibrasi')->firstOrFail();
        app(TenantContext::class)->set(Tenant::query()->findOrFail($discarded->tenant_id), remember: false);
        $discarded->discard();
        app(TenantContext::class)->forget(remember: false);

        $this->seed(TenantMasterSeeder::class);

        $seeded = Tenant::query()->whereIn('code', ['SY', 'JP', 'AG'])->get();
        $this->assertCount(3, $seeded);

        foreach ($seeded as $tenant) {
            $this->assertSame(10, TransferReason::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count(), $tenant->code.' alasan');
            $this->assertSame(6, WorkType::withoutGlobalScopes()->withTrashed()->where('tenant_id', $tenant->id)->count(), $tenant->code.' jenis pekerjaan');
            $this->assertSame(2, Borrower::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count(), $tenant->code.' peminjam');
            $this->assertSame(
                ['Admin', 'Liturgi'],
                Division::withoutGlobalScopes()->where('tenant_id', $tenant->id)->orderBy('name')->pluck('name')->all(),
                $tenant->code.' divisi',
            );
        }

        // Baris yang sudah dibuang Admin tidak dihidupkan lagi oleh seed ulang.
        $this->assertSoftDeleted('master_work_types', ['id' => $discarded->id]);
    }

    public function test_the_seed_gives_each_tenant_an_internal_borrower_for_every_other_tenant(): void
    {
        $this->seed(TenantSeeder::class);
        $this->seed(TenantMasterSeeder::class);

        $sy = Tenant::query()->where('code', 'SY')->sole();
        $borrowers = Borrower::withoutGlobalScopes()->where('tenant_id', $sy->id)->orderBy('name')->get();

        $this->assertSame(['Internal — Tenant AG', 'Internal — Tenant JP'], $borrowers->pluck('name')->all());
        $this->assertSame(['Stasi St. Agustinus', 'Kapel John Paul'], $borrowers->pluck('institution')->all());
        $this->assertSame(['-', '-'], $borrowers->pluck('phone')->all());
        $this->assertSame(['-', '-'], $borrowers->pluck('address')->all());
    }

    private function as(User $user): self
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
    }

    private function division(Tenant $tenant, string $name): Division
    {
        return Division::factory()->create(['tenant_id' => $tenant->id, 'name' => $name]);
    }

    private function reason(Tenant $tenant, string $name): TransferReason
    {
        return TransferReason::factory()->create(['tenant_id' => $tenant->id, 'name' => $name]);
    }

    private function borrower(Tenant $tenant, string $name): Borrower
    {
        return Borrower::factory()->create(['tenant_id' => $tenant->id, 'name' => $name]);
    }
}
