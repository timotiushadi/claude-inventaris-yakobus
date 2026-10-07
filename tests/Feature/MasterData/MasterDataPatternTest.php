<?php

namespace Tests\Feature\MasterData;

use App\Actions\MasterData\DiscardMasterRecords;
use App\Exceptions\MasterDataDeletionException;
use App\Exceptions\SharedMasterWriteException;
use App\Models\SharedMasterAuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\CreatesTestMasterTables;
use Tests\Fixtures\Models\TestSharedMaster;
use Tests\Fixtures\Models\TestTenantMaster;
use Tests\TestCase;

/**
 * Checkpoint 3.1 -- pola dasar master: soft delete dua lapis (BR-08),
 * penolakan buang baris yang dipakai (BR-09), dan jejak penulisan tabel
 * bersama (BR-180, keputusan K-8).
 */
class MasterDataPatternTest extends TestCase
{
    use BuildsTenantRoles, CreatesTestMasterTables, RefreshDatabase;

    private Tenant $paroki;

    private Tenant $kapel;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTestMasterTables();

        $this->paroki = Tenant::factory()->create(['code' => 'SY']);
        $this->kapel = Tenant::factory()->create(['code' => 'JP']);
        $this->admin = $this->userWithRole($this->paroki, $this->roleWith('admin', ['master.other.manage']));

        app(TenantContext::class)->set($this->paroki, remember: false);
        $this->actingAs($this->admin);
    }

    public function test_deactivated_rows_leave_the_active_list_but_stay_readable(): void
    {
        $unit = TestSharedMaster::query()->create(['code' => 'UNIT', 'name' => 'Unit']);
        $unit->deactivate();

        $this->assertFalse(TestSharedMaster::query()->active()->whereKey($unit->id)->exists());
        $this->assertTrue(TestSharedMaster::query()->whereKey($unit->id)->exists());

        $unit->reactivate();

        $this->assertTrue(TestSharedMaster::query()->active()->whereKey($unit->id)->exists());
    }

    public function test_discarding_fills_deleted_at_and_keeps_the_row_readable_with_trashed(): void
    {
        $unit = TestSharedMaster::query()->create(['code' => 'UNIT', 'name' => 'Unit']);

        $unit->discard();

        $this->assertFalse(TestSharedMaster::query()->whereKey($unit->id)->exists());
        $this->assertNotNull(TestSharedMaster::withTrashed()->find($unit->id)?->deleted_at);
    }

    public function test_a_shared_row_used_by_assets_of_another_tenant_cannot_be_discarded(): void
    {
        // Tenant aktif SY; baris ini hanya dipakai aset tenant lain.
        $unit = TestSharedMaster::query()->create(['code' => 'DIPAKAI-JP', 'name' => 'Dipakai Kapel']);
        $this->usage->useInAnotherTenant('test_shared_masters', $unit->id);

        try {
            $unit->discard();
            $this->fail('Buang baris yang dipakai aset tenant lain seharusnya ditolak.');
        } catch (MasterDataDeletionException) {
            $this->assertNull($unit->fresh()?->deleted_at);
        }
    }

    public function test_a_row_used_by_another_master_cannot_be_discarded(): void
    {
        $unit = TestSharedMaster::query()->create(['code' => 'BEBAS', 'name' => 'Bebas', 'used_by_other_master' => true]);

        $this->expectException(MasterDataDeletionException::class);

        $unit->discard();
    }

    public function test_permanent_delete_is_always_rejected(): void
    {
        $unit = TestSharedMaster::query()->create(['code' => 'BEBAS', 'name' => 'Bebas']);

        try {
            $unit->forceDelete();
            $this->fail('Hapus permanen master seharusnya ditolak.');
        } catch (MasterDataDeletionException) {
            $this->assertTrue(TestSharedMaster::query()->whereKey($unit->id)->exists());
        }
    }

    public function test_a_tenant_owned_row_is_checked_against_the_active_tenant_only(): void
    {
        $used = TestTenantMaster::query()->create(['name' => 'Liturgi']);
        $free = TestTenantMaster::query()->create(['name' => 'Umum']);
        $this->usage->useInActiveTenant('test_tenant_masters', $used->id, 2);

        $free->discard();
        $this->assertNotNull(TestTenantMaster::withTrashed()->find($free->id)?->deleted_at);

        $this->expectException(MasterDataDeletionException::class);
        $used->discard();
    }

    public function test_every_write_to_a_shared_master_leaves_an_audit_trail(): void
    {
        $unit = TestSharedMaster::query()->create(['code' => 'UNIT', 'name' => 'Unit']);
        $unit->update(['name' => 'Unit Barang']);
        $unit->deactivate();
        $unit->reactivate();
        $unit->discard();

        $logs = SharedMasterAuditLog::query()->orderBy('created_at')->orderBy('id')->get();

        $this->assertSame(
            ['created', 'updated', 'deactivated', 'reactivated', 'discarded'],
            $logs->pluck('action')->all(),
        );

        foreach ($logs as $log) {
            $this->assertSame($this->admin->id, $log->actor_id);
            $this->assertSame($this->paroki->id, $log->tenant_id);
            $this->assertSame('test_shared_masters', $log->table_name);
            $this->assertSame($unit->id, $log->record_id);
        }
    }

    public function test_the_audit_trail_records_the_active_tenant_as_the_origin(): void
    {
        app(TenantContext::class)->set($this->kapel, remember: false);

        TestSharedMaster::query()->create(['code' => 'SET', 'name' => 'Set']);

        $this->assertSame($this->kapel->id, SharedMasterAuditLog::query()->sole()->tenant_id);
    }

    public function test_tenant_owned_masters_do_not_write_the_shared_audit_trail(): void
    {
        TestTenantMaster::query()->create(['name' => 'Umum'])->discard();

        $this->assertSame(0, SharedMasterAuditLog::query()->count());
    }

    public function test_writes_without_a_signed_in_user_are_not_logged(): void
    {
        Auth::logout();

        TestSharedMaster::query()->create(['code' => 'SEED', 'name' => 'Data awal']);

        $this->assertSame(0, SharedMasterAuditLog::query()->count());
    }

    public function test_a_signed_in_write_without_an_active_tenant_is_rejected_before_saving(): void
    {
        app(TenantContext::class)->forget(remember: false);

        try {
            TestSharedMaster::query()->create(['code' => 'UNIT', 'name' => 'Unit']);
            $this->fail('Penulisan tanpa tenant aktif seharusnya ditolak.');
        } catch (SharedMasterWriteException) {
            $this->assertSame(0, TestSharedMaster::query()->count());
        }
    }

    public function test_bulk_discard_discards_free_rows_and_reports_rows_in_use(): void
    {
        $free = TestSharedMaster::query()->create(['code' => 'BEBAS', 'name' => 'Bebas']);
        $used = TestSharedMaster::query()->create(['code' => 'DIPAKAI-SY', 'name' => 'Dipakai']);
        $this->usage->useInActiveTenant('test_shared_masters', $used->id, 7);

        $result = app(DiscardMasterRecords::class)->handle(TestSharedMaster::class, [$free->id, $used->id]);

        $this->assertSame([$free->id], $result['discarded']);
        $this->assertSame([$used->id], $result['rejected']);
        $this->assertNotNull(TestSharedMaster::withTrashed()->find($free->id)?->deleted_at);
        $this->assertNull($used->fresh()?->deleted_at);
    }

    public function test_bulk_discard_with_an_unknown_id_discards_nothing(): void
    {
        $free = TestSharedMaster::query()->create(['code' => 'BEBAS', 'name' => 'Bebas']);

        try {
            app(DiscardMasterRecords::class)->handle(TestSharedMaster::class, [$free->id, '00000000-0000-0000-0000-000000000000']);
            $this->fail('Id yang tidak dikenal seharusnya menggagalkan seluruh permintaan.');
        } catch (ModelNotFoundException) {
            $this->assertNull($free->fresh()?->deleted_at);
        }
    }

    public function test_bulk_discard_cannot_reach_rows_of_another_tenant(): void
    {
        app(TenantContext::class)->set($this->kapel, remember: false);
        $kapelRow = TestTenantMaster::query()->create(['name' => 'Umum']);
        app(TenantContext::class)->set($this->paroki, remember: false);

        $this->expectException(ModelNotFoundException::class);

        app(DiscardMasterRecords::class)->handle(TestTenantMaster::class, [$kapelRow->id]);
    }
}
