<?php

namespace Tests\Feature\Transfers;

use App\Exceptions\InterTenantTransferException;
use App\Exceptions\TenantContextMissingException;
use App\Models\InterTenantTransfer;
use App\Models\InterTenantTransferStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsInterTenantWorld;
use Tests\TestCase;

/**
 * Test isolasi Buku Perpindahan Antar Tenant (ADR-0012 butir 5, G-159; pelengkap kelima
 * test isolasi `database-schema.md` §8): scope dua sisi seketat `TenantScope`.
 */
class TransferLedgerIsolationTest extends TestCase
{
    use BuildsInterTenantWorld, RefreshDatabase;

    private InterTenantTransfer $transfer;

    private InterTenantTransferStep $step;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTenants();

        $this->transfer = InterTenantTransfer::factory()->create([
            'from_tenant_id' => $this->origin->id,
            'to_tenant_id' => $this->destination->id,
        ]);
        $this->step = InterTenantTransferStep::factory()->create(['inter_tenant_transfer_id' => $this->transfer->id]);
    }

    public function test_a_query_without_an_active_tenant_throws_for_the_ledger_and_its_steps(): void
    {
        $this->context->forget();

        try {
            InterTenantTransfer::query()->get();
            $this->fail('Query Buku tanpa tenant aktif harus melempar.');
        } catch (TenantContextMissingException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(TenantContextMissingException::class);

        InterTenantTransferStep::query()->get();
    }

    public function test_origin_and_destination_see_the_same_row_and_its_steps(): void
    {
        foreach ([$this->origin, $this->destination] as $tenant) {
            $this->context->set($tenant);

            $this->assertSame([$this->transfer->id], InterTenantTransfer::query()->pluck('id')->all());
            $this->assertNotNull(InterTenantTransfer::query()->find($this->transfer->id));
            $this->assertSame([$this->step->id], InterTenantTransferStep::query()->pluck('id')->all());
            $this->assertCount(1, InterTenantTransfer::query()->findOrFail($this->transfer->id)->steps);
        }
    }

    public function test_a_third_tenant_sees_nothing(): void
    {
        $this->context->set($this->outsider);

        $this->assertSame(0, InterTenantTransfer::query()->count());
        $this->assertNull(InterTenantTransfer::query()->find($this->transfer->id));
        $this->assertSame(0, InterTenantTransferStep::query()->count());
        $this->assertNull(InterTenantTransferStep::query()->find($this->step->id));
    }

    public function test_the_or_condition_is_parenthesised_and_never_leaks_through_other_conditions(): void
    {
        $this->context->set($this->outsider);

        $leaky = InterTenantTransfer::query()
            ->where('type', 'pinjam')
            ->orWhere('status', 'berjalan')
            ->orWhere('transfer_number', $this->transfer->transfer_number);

        $this->assertSame(0, $leaky->count());
        $this->assertStringContainsString('(', $leaky->toSql());
        $this->assertSame(0, InterTenantTransferStep::query()->orWhereNotNull('id')->count());
    }

    public function test_the_asset_relations_are_null_on_the_side_that_does_not_own_the_asset(): void
    {
        $this->context->set($this->destination);

        $this->assertNull(InterTenantTransfer::query()->findOrFail($this->transfer->id)->fromAsset);

        $this->context->set($this->origin);

        $this->assertNotNull(InterTenantTransfer::query()->findOrFail($this->transfer->id)->fromAsset);
    }

    public function test_creating_a_row_whose_origin_is_not_the_active_tenant_is_rejected(): void
    {
        $this->context->set($this->origin);

        $this->expectException(InterTenantTransferException::class);

        InterTenantTransfer::factory()->create([
            'from_tenant_id' => $this->destination->id,
            'to_tenant_id' => $this->origin->id,
        ]);
    }

    public function test_creating_a_step_whose_origin_is_not_the_active_tenant_is_rejected(): void
    {
        $this->context->set($this->destination);

        $this->expectException(InterTenantTransferException::class);

        (new InterTenantTransferStep([
            'inter_tenant_transfer_id' => $this->transfer->id,
            'from_tenant_id' => $this->origin->id,
            'to_tenant_id' => $this->destination->id,
            'step' => 'selesai',
            'actor_id' => $this->transfer->created_by,
            'occurred_at' => now(),
        ]))->save();
    }

    public function test_creating_a_row_with_the_same_origin_and_destination_is_rejected(): void
    {
        $this->expectException(InterTenantTransferException::class);

        InterTenantTransfer::factory()->create([
            'from_tenant_id' => $this->origin->id,
            'to_tenant_id' => $this->origin->id,
        ]);
    }

    public function test_the_deliberate_bypass_is_honoured_like_the_tenant_scope(): void
    {
        $this->context->set($this->outsider);

        $seen = $this->context->runWithout(fn (): int => InterTenantTransfer::query()->count());

        $this->assertSame(1, $seen);
        $this->assertSame(0, InterTenantTransfer::query()->count());
    }
}
