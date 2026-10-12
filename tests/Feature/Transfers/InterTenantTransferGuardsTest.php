<?php

namespace Tests\Feature\Transfers;

use App\Enums\InterTenantTransferStatus;
use App\Exceptions\AppendOnlyRecordException;
use App\Exceptions\InterTenantTransferException;
use App\Models\InterTenantTransfer;
use App\Models\InterTenantTransferStep;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsInterTenantWorld;
use Tests\TestCase;

/**
 * Penjaga penulis tunggal Buku Perpindahan Antar Tenant (BR-20, ADR-0012 butir 6):
 * kolom proses hanya berubah di `unlocking()`, identitas tidak pernah, hapus dan
 * ubah/hapus massal ditolak, langkah hanya-tambah.
 */
class InterTenantTransferGuardsTest extends TestCase
{
    use BuildsInterTenantWorld, RefreshDatabase;

    private InterTenantTransfer $transfer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTenants();

        $this->transfer = InterTenantTransfer::factory()->create([
            'from_tenant_id' => $this->origin->id,
            'to_tenant_id' => $this->destination->id,
            'status' => InterTenantTransferStatus::Berjalan,
        ]);
    }

    public function test_a_process_column_cannot_change_outside_unlocking(): void
    {
        $this->transfer->status = InterTenantTransferStatus::Selesai;

        $this->expectException(InterTenantTransferException::class);

        $this->transfer->save();
    }

    public function test_a_process_column_changes_inside_unlocking_only_for_the_opened_column(): void
    {
        InterTenantTransfer::unlocking(['status'], function (): void {
            $this->transfer->status = InterTenantTransferStatus::Selesai;
            $this->transfer->save();
        });

        $this->assertSame(InterTenantTransferStatus::Selesai, $this->transfer->fresh()->status);

        $this->transfer->to_room_text = 'Ruang lain';

        try {
            InterTenantTransfer::unlocking(['status'], fn () => $this->transfer->save());
            $this->fail('Kolom yang tidak dibuka harus ditolak.');
        } catch (InterTenantTransferException) {
            $this->assertFalse(InterTenantTransfer::isUnlocked('status'));
        }
    }

    public function test_an_identity_column_never_changes_even_when_unlocked(): void
    {
        $this->transfer->transfer_number = 'SY-BP-2026-9999';

        $this->expectException(InterTenantTransferException::class);

        InterTenantTransfer::unlocking(['status'], fn () => $this->transfer->save());
    }

    public function test_unlocking_an_identity_column_is_refused(): void
    {
        $this->expectException(InterTenantTransferException::class);

        InterTenantTransfer::unlocking(['transfer_number'], fn () => null);
    }

    public function test_the_unlocked_state_is_restored_after_an_exception(): void
    {
        try {
            InterTenantTransfer::unlocking(['status'], function (): void {
                throw new \RuntimeException('gagal');
            });
        } catch (\RuntimeException) {
        }

        $this->assertFalse(InterTenantTransfer::isUnlocked('status'));
    }

    public function test_deleting_and_touching_a_row_are_rejected(): void
    {
        try {
            $this->transfer->delete();
            $this->fail('Hapus harus ditolak.');
        } catch (InterTenantTransferException) {
        }

        // Tanpa maju waktu, updated_at tidak berubah dan touch() tidak menyentuh basis data.
        $this->travel(2)->minutes();
        $this->expectException(InterTenantTransferException::class);

        try {
            $this->transfer->touch();
        } finally {
            $this->travelBack();
        }
    }

    public function test_mass_writes_are_rejected_even_inside_unlocking(): void
    {
        foreach ([
            fn () => InterTenantTransfer::query()->update(['note' => 'x']),
            fn () => InterTenantTransfer::query()->delete(),
            fn () => InterTenantTransfer::query()->forceDelete(),
            fn () => InterTenantTransfer::query()->increment('id'),
            fn () => InterTenantTransfer::query()->touch(),
            fn () => $this->transfer->newQuery()->upsert([], 'id'),
            fn () => InterTenantTransfer::unlocking(['status'], fn () => InterTenantTransfer::query()->update(['status' => 'selesai'])),
        ] as $write) {
            try {
                $write();
                $this->fail('Tulisan massal harus ditolak.');
            } catch (InterTenantTransferException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(InterTenantTransferStatus::Berjalan, $this->transfer->fresh()->status);
    }

    public function test_steps_are_append_only(): void
    {
        $step = InterTenantTransferStep::factory()->create(['inter_tenant_transfer_id' => $this->transfer->id]);

        $step->step = InterTenantTransferStatus::Selesai;

        foreach ([
            fn () => $step->save(),
            fn () => $step->delete(),
            fn () => InterTenantTransferStep::query()->update(['step' => 'selesai']),
            fn () => InterTenantTransferStep::query()->delete(),
            fn () => $this->transfer->steps()->delete(),
        ] as $write) {
            try {
                $write();
                $this->fail('Langkah hanya-tambah.');
            } catch (AppendOnlyRecordException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(1, InterTenantTransferStep::query()->count());
    }

    public function test_a_step_name_is_unique_per_transfer(): void
    {
        InterTenantTransferStep::factory()->create([
            'inter_tenant_transfer_id' => $this->transfer->id,
            'step' => InterTenantTransferStatus::Berjalan,
        ]);

        $this->expectException(UniqueConstraintViolationException::class);

        InterTenantTransferStep::factory()->create([
            'inter_tenant_transfer_id' => $this->transfer->id,
            'step' => InterTenantTransferStatus::Berjalan,
        ]);
    }
}
