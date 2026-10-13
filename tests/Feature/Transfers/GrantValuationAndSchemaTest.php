<?php

namespace Tests\Feature\Transfers;

use App\Enums\InterTenantTransferStatus as S;
use App\Exceptions\AppendOnlyRecordException;
use App\Exceptions\InterTenantTransferException;
use App\Exceptions\TenantContextMissingException;
use App\Models\InterTenantGrantValuation;
use App\Models\InterTenantTransfer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsGrantWorld;
use Tests\TestCase;

/**
 * Potret nilai hibah (hanya-tambah, dua sisi) dan skema 5.6a: kolom baru, kolom turunan
 * `open_grant_asset_id` beserta UNIQUE-nya, UNIQUE `to_asset_id`.
 */
class GrantValuationAndSchemaTest extends TestCase
{
    use BuildsGrantWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTenants();
    }

    public function test_the_migrations_created_the_columns_and_indexes(): void
    {
        foreach (['ba_number', 'ba_status', 'document_path', 'cancel_reason', 'open_grant_asset_id'] as $column) {
            $this->assertTrue(Schema::hasColumn('inter_tenant_transfers', $column), $column);
        }

        $this->assertTrue(Schema::hasIndex('inter_tenant_transfers', 'itt_open_grant_asset_unique'));
        $this->assertTrue(Schema::hasIndex('inter_tenant_transfers', 'itt_to_asset_id_unique'));

        $this->assertTrue(Schema::hasTable('inter_tenant_grant_valuations'));
        $this->assertTrue(Schema::hasColumns('inter_tenant_grant_valuations', [
            'id', 'inter_tenant_transfer_id', 'from_tenant_id', 'to_tenant_id', 'purchase_price', 'other_costs',
            'acquisition_value', 'acquired_day', 'acquired_month', 'acquired_year', 'useful_life_years', 'tax_group',
            'book_value_accounting', 'book_value_tax', 'created_at',
        ]));
        $this->assertFalse(Schema::hasColumn('inter_tenant_grant_valuations', 'updated_at'));
        $this->assertTrue(Schema::hasIndex('inter_tenant_grant_valuations', 'itgv_transfer_id_unique'));
    }

    public function test_the_open_grant_column_is_computed(): void
    {
        $grant = $this->grantAt();
        $loan = InterTenantTransfer::factory()->create([
            'from_tenant_id' => $this->origin->id,
            'to_tenant_id' => $this->destination->id,
            'from_asset_id' => $grant->from_asset_id,
        ]);

        $this->assertSame($grant->from_asset_id, $this->openGrantAssetId($grant));
        $this->assertNull($this->openGrantAssetId($loan));

        // Aset yang sama dipakai ulang: pabrik Ruangan hanya punya sepuluh kode unik.
        $this->writeColumns($grant, ['status' => S::Dibatalkan, 'cancel_reason' => 'Keliru']);
        $this->assertNull($this->openGrantAssetId($grant));

        foreach ([S::DitutupDiAsal, S::Selesai, S::Dibatalkan] as $status) {
            $row = $this->grantAt($status, ['from_asset_id' => $grant->from_asset_id, 'to_asset_id' => null] + ($status === S::Selesai ? ['to_asset_id' => $this->assetOf($this->destination)->id] : []));
            $this->assertSame(
                $status === S::DitutupDiAsal ? $row->from_asset_id : null,
                $this->openGrantAssetId($row),
                $status->value,
            );

            if ($status === S::DitutupDiAsal) {
                // Baris aktif menahan aset; yang berikutnya tidak aktif jadi tidak bentrok.
                $this->assertNotNull($this->openGrantAssetId($row));
            }
        }
    }

    public function test_a_second_active_grant_for_the_same_asset_is_rejected(): void
    {
        $first = $this->grantAt();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->grantAt(S::Diajukan, ['from_asset_id' => $first->from_asset_id]);
    }

    public function test_a_cancelled_or_finished_grant_frees_the_asset(): void
    {
        $first = $this->grantAt();
        $this->writeColumns($first, ['status' => S::Dibatalkan, 'cancel_reason' => 'Keliru']);

        $second = $this->grantAt(S::Diajukan, ['from_asset_id' => $first->from_asset_id]);
        $this->assertSame($first->from_asset_id, $this->openGrantAssetId($second));
        $this->assertNull($this->openGrantAssetId($first->fresh()));

        // Baris Selesai tidak menahan aset: ia bisa ada berdampingan dengan hibah aktif.
        $this->grantAt(S::Selesai, ['from_asset_id' => $first->from_asset_id]);
        $this->assertSame(3, InterTenantTransfer::query()->where('type', 'hibah')->count());
    }

    public function test_a_loan_row_does_not_hold_the_grant_slot(): void
    {
        $asset = $this->assetOf($this->origin);
        InterTenantTransfer::factory()->create(['from_tenant_id' => $this->origin->id, 'to_tenant_id' => $this->destination->id, 'from_asset_id' => $asset->id]);

        $this->assertInstanceOf(InterTenantTransfer::class, $this->grantAt(S::Diajukan, ['from_asset_id' => $asset->id]));
    }

    public function test_a_destination_asset_arises_from_at_most_one_record(): void
    {
        $asset = $this->assetOf($this->destination);
        $this->grantAt(S::Selesai, ['to_asset_id' => $asset->id]);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->grantAt(S::Selesai, ['to_asset_id' => $asset->id, 'from_asset_id' => $this->assetOf($this->origin)->id]);
    }

    public function test_the_origin_writes_a_valuation_and_the_destination_reads_it(): void
    {
        $grant = $this->grantAt();
        $valuation = InterTenantGrantValuation::factory()->create(['inter_tenant_transfer_id' => $grant->id]);

        $this->assertSame($this->origin->id, $valuation->from_tenant_id);

        $this->actAs($this->destination);
        $read = InterTenantTransfer::query()->findOrFail($grant->id)->valuation;
        $this->assertNotNull($read);
        $this->assertEquals(10500000, $read->acquisition_value);
        $this->assertSame(1, InterTenantGrantValuation::query()->count());
    }

    public function test_a_third_tenant_sees_no_valuation(): void
    {
        InterTenantGrantValuation::factory()->create(['inter_tenant_transfer_id' => $this->grantAt()->id]);

        $this->actAs($this->outsider);
        $this->assertSame(0, InterTenantGrantValuation::query()->count());
    }

    public function test_reading_valuations_without_an_active_tenant_throws(): void
    {
        $this->context->forget(remember: false);

        $this->expectException(TenantContextMissingException::class);
        InterTenantGrantValuation::query()->count();
    }

    public function test_the_destination_cannot_write_a_valuation(): void
    {
        $grant = $this->grantAt();
        $this->actAs($this->destination);

        $this->expectException(InterTenantTransferException::class);
        InterTenantGrantValuation::factory()->create(['inter_tenant_transfer_id' => $grant->id]);
    }

    public function test_a_valuation_is_only_for_a_grant(): void
    {
        $loan = InterTenantTransfer::factory()->create(['from_tenant_id' => $this->origin->id, 'to_tenant_id' => $this->destination->id]);

        $this->expectException(InterTenantTransferException::class);
        InterTenantGrantValuation::factory()->create(['inter_tenant_transfer_id' => $loan->id]);
    }

    public function test_a_valuation_is_one_per_record(): void
    {
        $grant = $this->grantAt();
        InterTenantGrantValuation::factory()->create(['inter_tenant_transfer_id' => $grant->id]);

        $this->expectException(UniqueConstraintViolationException::class);
        InterTenantGrantValuation::factory()->create(['inter_tenant_transfer_id' => $grant->id]);
    }

    public function test_a_valuation_cannot_be_changed_or_deleted(): void
    {
        $valuation = InterTenantGrantValuation::factory()->create(['inter_tenant_transfer_id' => $this->grantAt()->id]);
        $valuation->book_value_accounting = '1.00';

        foreach ([
            fn () => $valuation->save(),
            fn () => $valuation->delete(),
            fn () => InterTenantGrantValuation::query()->update(['book_value_tax' => '1.00']),
            fn () => InterTenantGrantValuation::query()->delete(),
        ] as $write) {
            try {
                $write();
                $this->fail('Potret nilai hanya-tambah.');
            } catch (AppendOnlyRecordException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertEquals(7000000, $valuation->fresh()->book_value_accounting);
    }

    private function openGrantAssetId(InterTenantTransfer $transfer): ?string
    {
        return DB::table('inter_tenant_transfers')->where('id', $transfer->id)->value('open_grant_asset_id');
    }
}
