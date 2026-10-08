<?php

namespace Tests\Feature\Concurrency;

use App\Exceptions\ChildItemException;
use App\Models\AssetChildItem;
use App\Models\AssetChildItemHistory;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\TestCase;

/**
 * Checkpoint 4.7b (G-31, G-61): dua penuntasan Item Anak Tipe A untuk periode
 * yang SAMA, dari dua proses PHP terpisah ke satu MySQL sungguhan. Penuntas
 * mengunci aset lalu item dan membaca tenggat aktif dari baris terkunci, jadi
 * yang kedua melihat tenggat sudah maju dan ditolak `stale_period`.
 *
 * Titik tahan: induk mengunci baris aset (kunci pertama penuntas); kedua anak
 * sudah memuat item dengan tenggat lama lalu menunggu.
 */
#[Group('mysql')]
class ChildItemSettlementConcurrencyTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    public function test_m4_two_settlements_of_the_same_period_write_one_history_row(): void
    {
        $asset = $this->makeAsset();
        $item = AssetChildItem::factory()->typeA()->create(['asset_id' => $asset->id, 'name' => 'STNK']);

        $params = [
            'tenant_id' => $this->sy->id,
            'item_id' => $item->id,
            'user_id' => $this->admin->id,
            'data' => ['period_due_date' => '2026-03-17', 'paid_date' => '2026-03-20', 'cost' => '250000', 'note' => 'uji konkurensi'],
        ];

        $results = $this->raceBehindRowLock('assets', $asset->id, [['settle', $params], ['settle', $params]]);
        $succeeded = array_values(array_filter($results, fn (array $r): bool => $r['ok']));
        $failed = array_values(array_filter($results, fn (array $r): bool => ! $r['ok']));

        $this->assertCount(1, $succeeded, 'Tepat satu penuntasan berhasil: '.json_encode($results));
        $this->assertCount(1, $failed, json_encode($results));
        $this->assertSame(ChildItemException::class, $failed[0]['exception']['class']);
        $this->assertSame(ChildItemException::REASON_STALE_PERIOD, $failed[0]['exception']['reason']);

        $this->assertSame(1, AssetChildItemHistory::query()->where('asset_child_item_id', $item->id)->count());

        $fresh = $item->fresh();
        $this->assertSame('2026-03-17', $fresh->due_date->toDateString());
        $this->assertSame('2026-03-20', $fresh->paid_date->toDateString());
        $this->assertSame('2027-03-17', $fresh->next_due_date->toDateString(), 'Tenggat berikutnya maju satu periode saja.');
    }
}
