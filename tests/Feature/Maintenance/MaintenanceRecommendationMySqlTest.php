<?php

namespace Tests\Feature\Maintenance;

use App\Enums\MaintenanceDueState;
use App\Models\Asset;
use App\Models\AssetMaintenanceSchedule;
use App\Models\MasterStatus;
use App\Support\Maintenance\MaintenanceDueTiming;
use App\Support\Maintenance\MaintenanceRecommendationQuery;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\TestCase;

/**
 * Checkpoint 6.4a (M75 sampai M77) -- BUKTI BATAS TANGGAL rekomendasi pemeliharaan di MySQL sungguhan.
 * SQLite menyimpan `next_due_at` sebagai `Y-m-d 00:00:00`, sehingga untuk literal `Y-m-d` ia tidak dapat
 * membedakan `<` dari `<=` maupun `>=` dari `>`; mutasi seperti itu HANYA merah di sini (kolom `DATE` asli).
 * Test ini juga menjalankan untuk pertama kalinya di MySQL: EXISTS aset, `NOT IN` subkueri status `withTrashed`,
 * ORDER BY subkueri skalar nomor aset, dan `reorder()->count()`. Tanpa penulis atau kunci; murni baca.
 * "Sekarang" dibekukan 15 Oktober 2026 10.00 WIB.
 */
#[Group('mysql')]
class MaintenanceRecommendationMySqlTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase;

    private const TODAY = '2026-10-15';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-10-15 03:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    private ?Asset $base = null;

    /**
     * Aset BARU (id berbeda) yang memakai ulang rujukan aset dasar: pabrik Ruangan/Jenis Barang hanya punya
     * sedikit kode unik per proses uji, jadi `makeAsset()` per aset tidak muat untuk puluhan aset.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function newAsset(array $overrides = []): Asset
    {
        $base = $this->base ??= $this->makeAsset();

        return Asset::factory()->create([
            'tenant_id' => $base->tenant_id,
            'master_category_id' => $base->master_category_id,
            'master_item_id' => $base->master_item_id,
            'location_id' => $base->location_id,
            'division_id' => $base->division_id,
            'master_status_id' => $this->statusOf('BAIK')->id,
            ...$overrides,
        ]);
    }

    private function schedule(Asset $asset, string $due, bool $active = true): AssetMaintenanceSchedule
    {
        return AssetMaintenanceSchedule::factory()->create([
            'asset_id' => $asset->id,
            'next_due_at' => $due,
            'is_active' => $active,
        ]);
    }

    /**
     * @param  iterable<mixed>  $ids
     * @return list<string>
     */
    private function sorted(iterable $ids): array
    {
        $list = [];

        foreach ($ids as $id) {
            $list[] = (string) $id;
        }

        sort($list);

        return $list;
    }

    /**
     * @return list<string>
     */
    private function dueInMonthAssetIds(): array
    {
        return $this->sorted(AssetMaintenanceSchedule::query()->recommendable()->dueInMonth(self::TODAY)->pluck('asset_id'));
    }

    /**
     * @return list<string>
     */
    private function overdueAssetIds(): array
    {
        return $this->sorted(AssetMaintenanceSchedule::query()->recommendable()->overdue(self::TODAY)->pluck('asset_id'));
    }

    /**
     * M75 -- himpunan id persis di sekitar hari ini dan akhir bulan, plus bentuk simpanan `DATE` polos.
     * Mutasi yang HANYA merah di sini: `overdue` memakai `<=`, batas bawah `dueInMonth` memakai `>`, batas atas
     * `dueInMonth` memakai `<=` awal bulan berikutnya.
     */
    public function test_m75_the_date_boundaries_are_exact_on_a_real_date_column(): void
    {
        $assets = [];
        foreach (['2026-09-30', '2026-10-14', '2026-10-15', '2026-10-16', '2026-10-31', '2026-11-01', '2026-12-15'] as $due) {
            $assets[$due] = $this->newAsset();
            $this->schedule($assets[$due], $due);
        }

        $this->assertSame('2026-10-31', DB::table('asset_maintenance_schedules')->where('asset_id', $assets['2026-10-31']->id)->value('next_due_at'));
        $this->assertSame(
            $this->sorted([$assets['2026-10-15']->id, $assets['2026-10-16']->id, $assets['2026-10-31']->id]),
            $this->dueInMonthAssetIds(),
        );
        $this->assertSame(
            $this->sorted([$assets['2026-09-30']->id, $assets['2026-10-14']->id]),
            $this->overdueAssetIds(),
        );
    }

    /**
     * M76 -- penilai per baris dan scope kueri sepakat untuk setiap kombinasi tanggal x aktif x status
     * (termasuk status kustom yang mengunci dan status milik proses lewat subkueri `NOT IN` `withTrashed`).
     */
    public function test_m76_the_row_judge_and_the_query_scopes_agree(): void
    {
        $custom = MasterStatus::factory()->create(['mengunci_transaksi' => true, 'is_system' => false]);
        $timing = app(MaintenanceDueTiming::class);
        $expectedMonth = [];
        $expectedOverdue = [];

        foreach (['2026-09-30', '2026-10-14', '2026-10-15', '2026-10-16', '2026-10-31', '2026-11-01'] as $due) {
            foreach ([['BAIK', true], ['HILANG', true], [$custom->id, true], ['BAIK', false]] as [$status, $active]) {
                $statusId = $status === $custom->id ? $custom->id : $this->statusOf((string) $status)->id;
                $asset = $this->newAsset(['master_status_id' => $statusId]);
                $schedule = $this->schedule($asset, $due, $active)->fresh();
                $state = $timing->evaluate($schedule, $asset->fresh()->status->isOwnedByProcess())->state;

                if (in_array($state, [MaintenanceDueState::Due, MaintenanceDueState::Upcoming], true)) {
                    $expectedMonth[] = $asset->id;
                }

                if ($state === MaintenanceDueState::Overdue) {
                    $expectedOverdue[] = $asset->id;
                }
            }
        }

        $this->assertNotEmpty($expectedMonth);
        $this->assertNotEmpty($expectedOverdue);
        $this->assertSame($this->sorted($expectedMonth), $this->dueInMonthAssetIds());
        $this->assertSame($this->sorted($expectedOverdue), $this->overdueAssetIds());
    }

    /**
     * M77 -- satu paginasi di MySQL: ORDER BY subkueri skalar nomor aset dan `reorder()->count()` berjalan,
     * 30 baris -> halaman 1 berisi 25 dan halaman 2 berisi 5, urut tenggat lalu nomor aset lalu id.
     */
    public function test_m77_pagination_with_the_scalar_order_subquery_and_the_reordered_count(): void
    {
        $query = app(MaintenanceRecommendationQuery::class);

        foreach (range(1, 10) as $ignored) {
            $this->schedule($this->newAsset(), '2026-10-20');
        }
        foreach (range(1, 20) as $index) {
            $this->schedule($this->newAsset(), sprintf('2026-10-%02d', 15 + ($index % 15)));
        }

        $expected = AssetMaintenanceSchedule::query()->with('asset:id,asset_number')->get()
            ->sort(fn (AssetMaintenanceSchedule $a, AssetMaintenanceSchedule $b): int => [$a->next_due_at->toDateString(), $a->asset->asset_number, $a->id] <=> [$b->next_due_at->toDateString(), $b->asset->asset_number, $b->id])
            ->pluck('id')->values()->all();

        $first = $query->paginate($query->dueThisMonth(), 1);
        $second = $query->paginate($query->dueThisMonth(), 2);

        $this->assertSame(30, $query->total($query->dueThisMonth()));
        $this->assertSame(30, $first->total());
        $this->assertCount(25, $first->items());
        $this->assertCount(5, $second->items());
        $this->assertSame($expected, [...$first->pluck('id')->all(), ...$second->pluck('id')->all()]);
    }
}
