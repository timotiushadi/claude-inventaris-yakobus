<?php

namespace Tests\Feature\Assets;

use App\Enums\AssetTransferKind;
use App\Exceptions\AppendOnlyRecordException;
use App\Models\Asset;
use App\Models\AssetTransfer;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\TransferReason;
use App\Models\User;
use App\Support\Assets\AssetMover;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Checkpoint 5.1a -- riwayat pemindahan hanya-tambah (BR-20, BR-143, S-04) dan
 * tidak menahan buang master (G-73).
 */
class AssetTransferModelTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterStatusSeeder::class);
        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        app(TenantContext::class)->set($this->tenant);
    }

    private function transfer(): AssetTransfer
    {
        return AssetTransfer::factory()->create([
            'asset_id' => Asset::factory()->create(['tenant_id' => $this->tenant->id])->id,
        ]);
    }

    public function test_the_factory_builds_a_coherent_row(): void
    {
        $transfer = $this->transfer()->fresh();

        $this->assertSame($transfer->asset->tenant_id, $transfer->tenant_id);
        $this->assertSame($transfer->asset->location_id, $transfer->from_location_id);
        $this->assertSame($this->tenant->id, $transfer->toLocation->tenant_id);
        $this->assertTrue($transfer->toLocation->isRoom());
        $this->assertSame($this->tenant->id, $transfer->reason->tenant_id);
        $this->assertSame(AssetTransferKind::Permanen, $transfer->kind);
        $this->assertFalse($transfer->is_cancellation);
        $this->assertNull($transfer->cancels_transfer_id);
        $this->assertInstanceOf(User::class, $transfer->creator);
        $this->assertSame($transfer->asset->location_id, $transfer->fromLocation->id);
        $this->assertSame(
            $transfer->asset->location_id,
            $transfer->asset->fresh()->location_id,
            'Pabrik tidak memindahkan aset.',
        );
    }

    public function test_the_table_has_no_updated_at_column(): void
    {
        $transfer = $this->transfer()->fresh();

        $this->assertNotNull($transfer->created_at);
        $this->assertArrayNotHasKey('updated_at', $transfer->getAttributes());
    }

    public function test_a_row_can_be_neither_updated_nor_deleted(): void
    {
        $transfer = $this->transfer();

        try {
            $transfer->is_cancellation = true;
            $transfer->save();
            $this->fail('Perubahan baris riwayat pemindahan seharusnya ditolak.');
        } catch (AppendOnlyRecordException) {
            $this->assertFalse($transfer->fresh()->is_cancellation);
        }

        try {
            $transfer->delete();
            $this->fail('Penghapusan baris riwayat pemindahan seharusnya ditolak.');
        } catch (AppendOnlyRecordException) {
            $this->assertNotNull(AssetTransfer::query()->find($transfer->id));
        }
    }

    public function test_mass_update_and_delete_are_refused_including_through_the_relation(): void
    {
        $transfer = $this->transfer();
        $asset = $transfer->asset;

        foreach ([
            fn () => AssetTransfer::query()->update(['is_cancellation' => true]),
            fn () => AssetTransfer::query()->delete(),
            fn () => AssetTransfer::query()->forceDelete(),
            fn () => $asset->transfers()->delete(),
            fn () => $asset->transfers()->forceDelete(),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Operasi massal seharusnya ditolak.');
            } catch (AppendOnlyRecordException) {
                // diharapkan
            }
        }

        $this->assertSame(1, AssetTransfer::query()->count());
    }

    public function test_the_asset_lists_its_transfers_newest_first(): void
    {
        $asset = Asset::factory()->create(['tenant_id' => $this->tenant->id]);
        $old = AssetTransfer::factory()->create(['asset_id' => $asset->id, 'created_at' => '2026-10-01 08:00:00']);
        $new = AssetTransfer::factory()->create(['asset_id' => $asset->id, 'created_at' => '2026-10-02 08:00:00']);

        $this->assertSame([$new->id, $old->id], $asset->transfers()->pluck('id')->all());
    }

    public function test_history_still_shows_rooms_and_reasons_that_were_discarded_and_discarding_them_is_allowed(): void
    {
        $asset = Asset::factory()->create(['tenant_id' => $this->tenant->id]);
        $reason = TransferReason::factory()->create(['tenant_id' => $this->tenant->id]);
        $to = Location::factory()->room(Location::factory()->create(['tenant_id' => $this->tenant->id]))->create();
        $originalRoom = $asset->location;

        app(AssetMover::class)->move($asset, $to->id, $reason->id, $originalRoom->id, User::factory()->create());

        // Aset sudah pindah, jadi Ruangan lama hanya dipakai riwayat; Ruangan baru masih dipakai aset.
        $originalRoom->discard();
        $reason->discard();
        $this->assertTrue($originalRoom->fresh()->trashed());
        $this->assertTrue(TransferReason::withTrashed()->findOrFail($reason->id)->trashed());

        $transfer = $asset->transfers()->firstOrFail();
        $this->assertSame($originalRoom->id, $transfer->fromLocation->id);
        $this->assertTrue($transfer->fromLocation->trashed());
        $this->assertSame($reason->id, $transfer->reason->id);
        $this->assertTrue($transfer->reason->trashed());
        $this->assertSame($to->id, $transfer->toLocation->id);
    }

    public function test_a_cancellation_row_links_to_its_origin_in_both_directions(): void
    {
        $origin = $this->transfer();
        $cancellation = AssetTransfer::factory()->create([
            'asset_id' => $origin->asset_id,
            'is_cancellation' => true,
            'cancels_transfer_id' => $origin->id,
        ]);

        $this->assertSame($cancellation->id, $origin->cancellation->id);
        $this->assertSame($origin->id, $cancellation->cancelledTransfer->id);
        $this->assertNull($origin->cancelledTransfer);
        $this->assertNull($cancellation->cancellation);
    }

    public function test_an_origin_row_can_be_cancelled_by_at_most_one_row(): void
    {
        $origin = $this->transfer();
        AssetTransfer::factory()->count(2)->create(['asset_id' => $origin->asset_id]);
        AssetTransfer::factory()->create([
            'asset_id' => $origin->asset_id,
            'is_cancellation' => true,
            'cancels_transfer_id' => $origin->id,
        ]);

        $duplicate = AssetTransfer::query()->where('cancels_transfer_id', $origin->id)->firstOrFail()->getAttributes();
        $duplicate['id'] = (string) Str::uuid7();

        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('asset_transfers')->insert($duplicate);
    }

    public function test_many_rows_without_a_cancelled_origin_are_allowed(): void
    {
        AssetTransfer::factory()->count(3)->create([
            'asset_id' => Asset::factory()->create(['tenant_id' => $this->tenant->id])->id,
        ]);

        $this->assertSame(3, AssetTransfer::query()->whereNull('cancels_transfer_id')->count());
    }
}
