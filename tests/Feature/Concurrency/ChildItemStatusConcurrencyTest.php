<?php

namespace Tests\Feature\Concurrency;

use App\Exceptions\ChildItemException;
use App\Models\AssetChildItem;
use App\Models\AssetChildItemHistory;
use App\Models\MasterUnit;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\TestCase;

/**
 * Checkpoint 4.7b (G-43, G-61): dua perubahan status komponen Tipe B dengan
 * `expected_status_id` yang SAMA, dari dua proses PHP terpisah ke satu MySQL
 * sungguhan. Pengubah membandingkan `expected_status_id` dengan status di
 * baris terkunci, jadi yang kedua ditolak `stale_status`.
 *
 * Titik tahan: induk mengunci baris aset (kunci pertama pengubah).
 */
#[Group('mysql')]
class ChildItemStatusConcurrencyTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    public function test_m5_two_component_status_changes_with_the_same_expected_status_write_one_row(): void
    {
        $asset = $this->makeAsset();
        $baik = $this->statusOf('BAIK');
        $ringan = $this->statusOf('RUSAK_RINGAN');
        $berat = $this->statusOf('RUSAK_BERAT');
        $item = AssetChildItem::factory()->typeB()->create([
            'asset_id' => $asset->id,
            'name' => 'Lensa',
            'master_unit_id' => MasterUnit::query()->firstOrFail()->id,
            'master_status_id' => $baik->id,
        ]);

        $base = ['tenant_id' => $this->sy->id, 'item_id' => $item->id, 'user_id' => $this->admin->id, 'expected_status_id' => $baik->id, 'note' => 'uji konkurensi'];

        $results = $this->raceBehindRowLock('assets', $asset->id, [
            ['child_status', [...$base, 'target_id' => $ringan->id]],
            ['child_status', [...$base, 'target_id' => $berat->id]],
        ]);
        $succeeded = array_values(array_filter($results, fn (array $r): bool => $r['ok']));
        $failed = array_values(array_filter($results, fn (array $r): bool => ! $r['ok']));

        $this->assertCount(1, $succeeded, 'Tepat satu perubahan berhasil: '.json_encode($results));
        $this->assertCount(1, $failed, json_encode($results));
        $this->assertSame(ChildItemException::class, $failed[0]['exception']['class']);
        $this->assertSame(ChildItemException::REASON_STALE_STATUS, $failed[0]['exception']['reason']);

        $histories = AssetChildItemHistory::query()->where('asset_child_item_id', $item->id)->get();
        $this->assertCount(1, $histories);
        $this->assertSame($baik->id, $histories[0]->from_status_id);
        $this->assertSame($histories[0]->to_status_id, $item->fresh()->master_status_id);
    }
}
