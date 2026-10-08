<?php

namespace Tests\Feature\Concurrency;

use App\Exceptions\AssetStatusException;
use App\Models\AssetStatusHistory;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\TestCase;

/**
 * Checkpoint 4.7b (G-61): dua perubahan status manual pada aset yang sama,
 * dari dua proses PHP terpisah ke satu MySQL sungguhan. `AssetStatusChanger`
 * mengunci baris aset dan membaca status terkini dari baris terkunci itu
 * (BR-19, BR-20, S-04), jadi riwayat tidak bercabang.
 *
 * Titik tahan: induk mengunci baris aset; kedua anak sudah memuat aset
 * (status Baik) lalu menunggu kunci yang sama.
 */
#[Group('mysql')]
class AssetStatusConcurrencyTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    /**
     * @return array{action: string, params: array<string, mixed>}
     */
    private function job(string $assetId, string $targetId): array
    {
        return ['action' => 'change_status', 'params' => [
            'tenant_id' => $this->sy->id,
            'asset_id' => $assetId,
            'target_id' => $targetId,
            'user_id' => $this->admin->id,
            'note' => 'uji konkurensi',
        ]];
    }

    /**
     * M3a -- dua perubahan ke status YANG SAMA bersamaan: satu baris
     * riwayat; yang kedua ditolak "status sama".
     */
    public function test_m3a_two_changes_to_the_same_status_write_one_history_row(): void
    {
        $asset = $this->makeAsset();
        $target = $this->statusOf('RUSAK_RINGAN');
        $job = $this->job($asset->id, $target->id);

        $results = $this->raceBehindRowLock('assets', $asset->id, [[$job['action'], $job['params']], [$job['action'], $job['params']]]);
        $succeeded = array_values(array_filter($results, fn (array $r): bool => $r['ok']));
        $failed = array_values(array_filter($results, fn (array $r): bool => ! $r['ok']));

        $this->assertCount(1, $succeeded, 'Tepat satu perubahan berhasil: '.json_encode($results));
        $this->assertCount(1, $failed, json_encode($results));
        $this->assertSame(AssetStatusException::class, $failed[0]['exception']['class']);
        $this->assertSame(AssetStatusException::REASON_SAME_STATUS, $failed[0]['exception']['reason']);

        $this->assertSame(1, AssetStatusHistory::query()->where('asset_id', $asset->id)->count());
        $this->assertSame($target->id, $asset->fresh()->master_status_id);
    }

    /**
     * M3b -- dua target BERBEDA bersamaan: dua baris riwayat, `from` baris
     * kedua = `to` baris pertama (rantai konsisten, tidak bercabang dari
     * Baik), dan status aset = `to` baris terakhir.
     */
    public function test_m3b_two_different_targets_form_a_consistent_chain(): void
    {
        $asset = $this->makeAsset();
        $baik = $this->statusOf('BAIK');
        $ringan = $this->statusOf('RUSAK_RINGAN');
        $berat = $this->statusOf('RUSAK_BERAT');

        $a = $this->job($asset->id, $ringan->id);
        $b = $this->job($asset->id, $berat->id);
        $results = $this->raceBehindRowLock('assets', $asset->id, [[$a['action'], $a['params']], [$b['action'], $b['params']]]);

        foreach ($results as $result) {
            $this->assertTrue($result['ok'], 'Kedua perubahan sah dan harus berhasil: '.json_encode($results));
        }

        $histories = AssetStatusHistory::query()->where('asset_id', $asset->id)->get();
        $this->assertCount(2, $histories);

        $first = $histories->firstWhere('from_status_id', $baik->id);
        $this->assertNotNull($first, 'Tepat satu baris berangkat dari Baik.');
        $second = $histories->firstWhere('from_status_id', $first->to_status_id);
        $this->assertNotNull($second, 'Baris kedua berangkat dari tujuan baris pertama (rantai).');
        $this->assertNotSame($first->id, $second->id);
        $this->assertEqualsCanonicalizing([$ringan->id, $berat->id], [$first->to_status_id, $second->to_status_id]);
        $this->assertSame($second->to_status_id, $asset->fresh()->master_status_id);
    }
}
