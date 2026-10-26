<?php

namespace Tests\Feature\MasterData;

use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkType;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Lang;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 6.2b -- SCR-L16 Master Jenis Pekerjaan (BR-06). Admin saja
 * (`master.other.manage`), daftar milik tenant aktif, tanpa kapabilitas baru.
 */
class WorkTypeMasterTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    private Tenant $sy;

    private Tenant $jp;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sy = Tenant::factory()->create(['code' => 'SY']);
        $this->jp = Tenant::factory()->create(['code' => 'KJP']);
        $this->admin = $this->userWithRole($this->sy, $this->roleWith('admin', ['master.other.manage']));
    }

    public function test_admin_creates_updates_and_discards_a_work_type_in_the_active_tenant(): void
    {
        $this->as($this->admin)->post(route('master-data.work-types.store'), ['name' => '  Servis   AC '])
            ->assertRedirect(route('master-data.work-types.index'))
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.type', 'success');

        $row = WorkType::withoutGlobalScopes()->where('name', 'Servis AC')->sole();
        $this->assertSame($this->sy->id, $row->tenant_id);
        $this->assertTrue($row->is_active);

        $this->as($this->admin)->put(route('master-data.work-types.update', $row), ['name' => 'Servis Genset', 'is_active' => false])
            ->assertRedirect(route('master-data.work-types.index'))
            ->assertSessionHasNoErrors();

        $row->refresh();
        $this->assertSame('Servis Genset', $row->name);
        $this->assertFalse($row->is_active);

        $this->as($this->admin)->delete(route('master-data.work-types.destroy'), ['ids' => [$row->id]])
            ->assertInertiaFlash('toast.type', 'success');

        $this->assertSoftDeleted('master_work_types', ['id' => $row->id]);
    }

    public function test_only_the_master_other_manage_capability_opens_the_four_routes(): void
    {
        $row = WorkType::factory()->create(['tenant_id' => $this->sy->id]);
        $others = [
            'inventaris' => ['master.category.view', 'master.status.view', 'master.borrower.view', 'asset.manage'],
            'sarpras' => ['master.category.view', 'master.status.view', 'master.reference.view', 'location.view'],
            'auditor' => ['master.category.view', 'master.status.view', 'master.reference.view', 'master.borrower.view'],
        ];

        foreach ($others as $code => $capabilities) {
            $user = $this->userWithRole($this->sy, $this->roleWith($code, $capabilities));
            $this->as($user)->get(route('master-data.work-types.index'))->assertForbidden();
            $this->as($user)->post(route('master-data.work-types.store'), ['name' => 'Coba'])->assertForbidden();
            $this->as($user)->put(route('master-data.work-types.update', $row), ['name' => 'Coba'])->assertForbidden();
            $this->as($user)->delete(route('master-data.work-types.destroy'), ['ids' => [$row->id]])->assertForbidden();
        }

        $this->assertSame(1, WorkType::withoutGlobalScopes()->count());

        // Kontrol positif: satu-satunya kapabilitas itu cukup.
        $holder = $this->userWithRole($this->sy, $this->roleWith('pengelola', ['master.other.manage']));
        $this->as($holder)->get(route('master-data.work-types.index'))->assertOk();
    }

    public function test_an_exact_duplicate_name_is_rejected_per_tenant_and_ignores_the_row_itself_and_discarded_rows(): void
    {
        $existing = WorkType::factory()->create(['tenant_id' => $this->sy->id, 'name' => 'Servis Rutin']);
        WorkType::factory()->create(['tenant_id' => $this->jp->id, 'name' => 'Kalibrasi']);

        // a) huruf besar/kecil dan spasi diabaikan.
        $this->as($this->admin)->post(route('master-data.work-types.store'), ['name' => 'servis  RUTIN'])
            ->assertSessionHasErrors('name');
        $this->as($this->admin)->post(route('master-data.work-types.store'), ['name' => 'servisrutin'])
            ->assertSessionHasErrors('name');
        $this->assertSame(1, WorkType::query()->count());

        // b) nama yang sama di tenant lain tidak menghalangi.
        $this->as($this->admin)->post(route('master-data.work-types.store'), ['name' => 'Kalibrasi'])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, WorkType::query()->count());

        // c) mengubah baris sendiri ke penulisan lain dari nama yang sama lolos.
        $this->as($this->admin)->put(route('master-data.work-types.update', $existing), ['name' => 'SERVIS RUTIN'])
            ->assertSessionHasNoErrors();
        $this->assertSame('SERVIS RUTIN', $existing->refresh()->name);

        // d) baris yang sudah dibuang tidak menghalangi.
        $this->discardInSy($existing);
        $this->as($this->admin)->post(route('master-data.work-types.store'), ['name' => 'servis rutin'])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, WorkType::query()->where('tenant_id', $this->sy->id)->count());
    }

    public function test_rows_of_another_tenant_are_neither_listed_nor_writable(): void
    {
        $mine = WorkType::factory()->create(['tenant_id' => $this->sy->id, 'name' => 'Milik SY']);
        $theirs = WorkType::factory()->create(['tenant_id' => $this->jp->id, 'name' => 'Milik JP']);
        WorkType::factory()->create(['tenant_id' => $this->jp->id, 'name' => 'Milik JP Dua']);

        $this->as($this->admin)->get(route('master-data.work-types.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('work_types', 1)
                ->where('work_types.0.id', $mine->id)
            );

        $this->as($this->admin)->put(route('master-data.work-types.update', $theirs), ['name' => 'Diubah'])->assertNotFound();
        $this->as($this->admin)->delete(route('master-data.work-types.destroy'), ['ids' => [$theirs->id]])->assertNotFound();

        $row = WorkType::withoutGlobalScopes()->findOrFail($theirs->id);
        $this->assertSame('Milik JP', $row->name);
        $this->assertNull($row->deleted_at);
    }

    public function test_the_index_prop_has_the_exact_row_shape_ordered_by_name_without_discarded_rows(): void
    {
        $perbaikan = WorkType::factory()->create(['tenant_id' => $this->sy->id, 'name' => 'Perbaikan', 'is_active' => true]);
        $kalibrasi = WorkType::factory()->create(['tenant_id' => $this->sy->id, 'name' => 'Kalibrasi', 'is_active' => false]);
        $this->discardInSy(WorkType::factory()->create(['tenant_id' => $this->sy->id, 'name' => 'Lama']));

        $this->as($this->admin)->get(route('master-data.work-types.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('master-data/work-types')
                ->where('work_types', [
                    ['id' => $kalibrasi->id, 'name' => 'Kalibrasi', 'is_active' => false, 'usage' => 0],
                    ['id' => $perbaikan->id, 'name' => 'Perbaikan', 'is_active' => true, 'usage' => 0],
                ])
            );
    }

    public function test_the_master_translation_keys_exist(): void
    {
        foreach ([
            'ui.master_data.entries.work_types',
            'ui.master_data.work_types.title',
            'validation.custom.work_type_name.duplicate',
        ] as $key) {
            $this->assertTrue(Lang::has($key), $key);
            $this->assertNotSame($key, __($key));
        }
    }

    /** `discard()` membaca pemakaian di tenant aktif, jadi konteks harus terpasang. */
    private function discardInSy(WorkType $row): void
    {
        app(TenantContext::class)->set($this->sy, remember: false);
        $row->discard();
    }

    private function as(User $user): self
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->sy->id]);
    }
}
