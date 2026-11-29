<?php

namespace Tests\Feature\PurchaseOrders;

use App\Contracts\PurchaseOrders\ClosingScheduleAdvancer;
use App\Enums\IntervalBasis;
use App\Enums\IntervalType;
use App\Exceptions\ClosingScheduleDataException;
use App\Models\Asset;
use App\Models\AssetMaintenanceSchedule;
use App\Models\MasterStatus;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\VendorStatusProposal;
use App\Models\VendorWorkItem;
use App\Support\Maintenance\MaintenanceScheduleEditor;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsClosingSchedules;
use Tests\TestCase;

/**
 * Checkpoint 6.11e (tingkat A), SA1 sampai SA21 (SQLite): "Perbarui jadwal aset PO ini" saat PO Ditutup. Hasil dibaca dari
 * database; berkas dari disk fake. Bukti urutan kunci yang bergantung kunci baris ada di
 * `PurchaseOrderClosingScheduleConcurrencyMySqlTest` (SQLite tidak merender kunci; SA13 membuatnya terlihat lewat grammar uji).
 */
class PurchaseOrderClosingScheduleTest extends TestCase
{
    use BuildsClosingSchedules, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpClosingSchedules();
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    private function eventsTo(string $orderId): int
    {
        return DB::table('purchase_order_status_events')->where('purchase_order_id', $orderId)->where('to_status', 'ditutup')->count();
    }

    /**
     * @return list<Asset> terurut sama dengan urutan kunci (id huruf kecil, SORT_STRING)
     */
    private function sortedAssets(int $count): array
    {
        $assets = array_map(fn (): Asset => $this->poAsset(), range(1, $count));
        usort($assets, fn (Asset $a, Asset $b): int => strcmp(strtolower($a->id), strtolower($b->id)));

        return $assets;
    }

    public function test_sa1_a_ticked_close_advances_the_scheduled_asset_from_the_vendor_date_and_nothing_else(): void
    {
        $a1 = $this->poAsset();
        $a2 = $this->poAsset();
        $this->scheduleFor($a1);
        $order = $this->closingPo([$a1, $a2]);
        $before = $this->scheduleRow($a1);
        $uploader = $this->poUser('inventaris');
        $this->travel(1)->hours();

        $closed = $this->closeWithSchedules($order, [$a1->id => '2026-12-10'], $uploader);

        $this->assertSame('ditutup', $this->orderStatus($order));
        $this->assertSame(['2026-11-20', '2027-01-10', true], $this->dates($a1));
        $after = $this->scheduleRow($a1);
        $this->assertSame($uploader->id, $after['updated_by']);

        foreach (['interval_type', 'interval_value', 'interval_basis', 'anchor_day', 'anchor_month', 'created_by', 'created_at', 'asset_id'] as $column) {
            $this->assertSame($before[$column], $after[$column], $column);
        }

        $this->assertSame(1, DB::table('asset_maintenance_schedules')->count(), 'Tidak ada jadwal baru untuk A2.');
        $this->assertSame(0, DB::table('asset_maintenances')->count());
        $this->assertSame($order->revision + 1, $closed->revision);
        $this->assertSame(1, $this->eventsTo($order->id));
    }

    public function test_sa2_the_paid_basis_uses_the_vendor_date_in_wib_not_utc(): void
    {
        $a1 = $this->poAsset();
        $this->scheduleFor($a1, ['interval_value' => 3, 'interval_basis' => IntervalBasis::PaidDate]);
        $order = $this->closingPo([$a1], [$a1->id => ['at' => '2026-11-19 17:30:00']]);

        $this->closeWithSchedules($order, [$a1->id => '2026-12-10']);

        $this->assertSame(['2026-11-20', '2027-02-20', true], $this->dates($a1));
    }

    public function test_sa3_an_unticked_close_leaves_the_schedule_completely_alone(): void
    {
        $a1 = $this->poAsset();
        $this->scheduleFor($a1);
        $order = $this->closingPo([$a1]);
        $before = $this->scheduleRow($a1);
        $this->travel(1)->hours();

        $this->closeWithSchedules($order, null);

        $this->assertSame('ditutup', $this->orderStatus($order));
        $this->assertSame($before, $this->scheduleRow($a1));
    }

    public function test_sa4_an_unrepairable_asset_is_not_advanced(): void
    {
        $a1 = $this->poAsset();
        $this->scheduleFor($a1);
        $order = $this->closingPo([$a1], [$a1->id => ['unrepairable' => true]]);
        $before = $this->scheduleRow($a1);

        $this->closeWithSchedules($order, []);

        $this->assertSame('ditutup', $this->orderStatus($order));
        $this->assertSame($before, $this->scheduleRow($a1));
    }

    public function test_sa5_a_once_schedule_ends_inactive_without_a_next_date(): void
    {
        $a1 = $this->poAsset();
        $this->scheduleFor($a1, ['interval_type' => IntervalType::Once, 'interval_value' => null, 'interval_basis' => null, 'anchor_day' => null]);
        $order = $this->closingPo([$a1]);

        $this->closeWithSchedules($order, [$a1->id => '2026-12-10']);

        $this->assertSame(['2026-11-20', null, false], $this->dates($a1));
    }

    public function test_sa6_a_schedule_maintained_later_than_the_vendor_date_is_skipped(): void
    {
        $a1 = $this->poAsset();
        $this->scheduleFor($a1, ['last_maintained_at' => '2026-11-25', 'next_due_at' => '2026-12-25']);
        $order = $this->closingPo([$a1]);
        $before = $this->scheduleRow($a1);

        $this->closeWithSchedules($order, []);

        $this->assertSame('ditutup', $this->orderStatus($order));
        $this->assertSame($before, $this->scheduleRow($a1));
    }

    public function test_sa7_a_stale_map_rejects_the_whole_close_and_rolls_back_everything(): void
    {
        $a1 = $this->poAsset();
        $this->scheduleFor($a1);
        $order = $this->closingPo([$a1]);
        $work = VendorWorkItem::query()->where('purchase_order_id', $order->id)->firstOrFail();
        $proposal = VendorStatusProposal::factory()->create(['vendor_work_item_id' => $work->id]);
        $before = $this->scheduleRow($a1);

        $e = $this->closingRejection(fn () => $this->closeWithSchedules($order, [$a1->id => '2026-11-30']));

        $this->assertSame('schedule_changed', $e->reason);
        $this->assertSame('selesai', $this->orderStatus($order));
        $this->assertNull(DB::table('purchase_orders')->where('id', $order->id)->value('confirmation_scan_path'));
        $this->assertSame([], $this->storedPoFiles());
        $this->assertSame('menunggu', DB::table('vendor_status_proposals')->where('id', $proposal->id)->value('decision'));
        $this->assertSame(0, DB::table('follow_up_items')->count());
        $this->assertSame($before, $this->scheduleRow($a1));
        $this->assertSame($order->id, DB::table('assets')->where('id', $a1->id)->value('active_purchase_order_id'), 'Klaim tetap.');
    }

    public function test_sa8_a_map_missing_an_advancing_asset_or_naming_one_without_schedule_is_a_change(): void
    {
        $a1 = $this->poAsset();
        $a2 = $this->poAsset();
        $this->scheduleFor($a1);
        $order = $this->closingPo([$a1, $a2]);
        $before = $this->scheduleRow($a1);

        foreach (['tanpa A1' => [], 'dengan A2' => [$a1->id => '2026-12-10', $a2->id => '2026-12-10']] as $label => $map) {
            $e = $this->closingRejection(fn () => $this->closeWithSchedules($order, $map));
            $this->assertSame('schedule_changed', $e->reason, $label);
            $this->assertSame('selesai', $this->orderStatus($order), $label);
            $this->assertSame($before, $this->scheduleRow($a1), $label);
        }
    }

    public function test_sa9_an_inactive_schedule_is_skipped_and_an_empty_map_succeeds(): void
    {
        $a1 = $this->poAsset();
        $this->scheduleFor($a1, ['is_active' => false]);
        $order = $this->closingPo([$a1]);
        $before = $this->scheduleRow($a1);

        $this->closeWithSchedules($order, []);

        $this->assertSame('ditutup', $this->orderStatus($order));
        $this->assertSame($before, $this->scheduleRow($a1));
    }

    public function test_sa10_a_map_naming_an_asset_outside_the_order_is_a_change_without_a_single_schedule_write(): void
    {
        $a1 = $this->poAsset();
        $outside = $this->poAsset();
        $this->scheduleFor($a1);
        $this->scheduleFor($outside);
        app(TenantContext::class)->set($this->other, remember: false);
        $foreign = $this->poAsset($this->other);
        $this->scheduleFor($foreign);
        app(TenantContext::class)->set($this->tenant, remember: false);
        $order = $this->closingPo([$a1]);
        $rows = fn (): array => DB::table('asset_maintenance_schedules')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();
        $before = $rows();
        $writes = [];
        DB::listen(function ($query) use (&$writes): void {
            if (str_starts_with($query->sql, 'update "asset_maintenance_schedules"')) {
                $writes[] = $query->sql;
            }
        });

        foreach (['aset lain tenant sama' => $outside, 'aset tenant lain' => $foreign] as $label => $extra) {
            $e = $this->closingRejection(fn () => $this->closeWithSchedules($order, [$a1->id => '2026-12-10', $extra->id => '2026-12-10']));
            $this->assertSame('schedule_changed', $e->reason, $label);
        }

        $this->assertSame([], $writes, 'Ditolak sebelum satu pun jadwal ditulis.');
        $this->assertSame($before, $rows());
        $this->assertSame('selesai', $this->orderStatus($order));
    }

    /**
     * @return array<string, array{0: array<array-key, mixed>}>
     */
    public static function malformedMaps(): array
    {
        $id = '019a0000-0000-7000-8000-000000000001';
        $tooMany = [];

        for ($i = 0; $i < 101; $i++) {
            $tooMany[(string) Str::uuid()] = '2026-12-10';
        }

        return [
            'kunci bukan UUID' => [['bukan-uuid' => '2026-12-10']],
            'daftar tanpa kunci' => [['2026-12-10']],
            'tanggal tidak ada' => [[$id => '2026-02-30']],
            'bentuk tanggal lain' => [[$id => '10-12-2026']],
            'nilai angka' => [[$id => 20261210]],
            'nilai null' => [[$id => null]],
            'nilai larik' => [[$id => ['2026-12-10']]],
            'dua kunci beda huruf saja' => [[$id => '2026-12-10', strtoupper($id) => '2026-12-10']],
            '101 entri' => [$tooMany],
        ];
    }

    /**
     * @param  array<array-key, mixed>  $map
     */
    #[DataProvider('malformedMaps')]
    public function test_sa11_a_malformed_map_is_rejected_before_any_query_or_file(array $map): void
    {
        $a1 = $this->poAsset();
        $order = $this->closingPo([$a1]);
        $file = $this->confirmationFile();
        $by = $this->poUser();
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        $e = $this->closingRejection(fn () => app(PurchaseOrderLifecycle::class)->closeWithUpload($order, $file, $order->revision, $by, $map));

        $this->assertSame('schedules_invalid', $e->reason);
        $this->assertSame('schedules', $e->field());
        $this->assertSame(0, $queries);
        $this->assertSame([], $this->storedPoFiles());
    }

    public function test_sa11_uppercase_ids_are_normalised_and_still_match(): void
    {
        $a1 = $this->poAsset();
        $this->scheduleFor($a1);
        $order = $this->closingPo([$a1]);

        $this->assertSame([$a1->id => '2026-12-10'], app(ClosingScheduleAdvancer::class)->normalizeExpected([strtoupper($a1->id) => '2026-12-10']));
        $this->closeWithSchedules($order, [strtoupper($a1->id) => '2026-12-10']);

        $this->assertSame(['2026-11-20', '2027-01-10', true], $this->dates($a1));
    }

    public function test_sa12_an_unissued_confirmation_is_answered_before_the_schedules_are_looked_at(): void
    {
        $a1 = $this->poAsset();
        $this->scheduleFor($a1);
        $order = $this->closingPo([$a1], issueConfirmation: false);
        $before = $this->scheduleRow($a1);

        // Peta bentuknya sah tetapi basi: bila jadwal diperiksa lebih dulu, alasannya akan `schedule_changed`.
        $e = $this->closingRejection(fn () => $this->closeWithSchedules($order, [$a1->id => '2026-01-01']));

        $this->assertSame('confirmation_not_issued', $e->reason);
        $this->assertSame($before, $this->scheduleRow($a1));
    }

    public function test_sa13_assets_are_locked_first_and_schedules_last_each_by_primary_key_in_asset_order(): void
    {
        [$a1, $a2, $a3] = $this->sortedAssets(3);
        // Jadwal A3 dibuat LEBIH DULU: urutan id jadwal berlawanan dengan urutan aset, sehingga urutan kunci menurut jadwal ketahuan.
        $third = $this->scheduleFor($a3)->id;
        $first = $this->scheduleFor($a1)->id;
        $this->assertLessThan(0, strcmp($third, $first));
        $ids = [$first, $third];
        $order = $this->closingPo([$a3, $a2, $a1]);
        VendorStatusProposal::factory()->create(['vendor_work_item_id' => VendorWorkItem::query()->where('asset_id', $a2->id)->firstOrFail()->id]);
        $by = $this->poUser();

        // SQLite tidak merender kunci; grammar uji membuatnya terlihat sebagai komentar.
        DB::connection()->setQueryGrammar(new class(DB::connection()) extends SQLiteGrammar
        {
            protected function compileLock(Builder $query, $value)
            {
                return $value ? '/* for update */' : '/* shared */';
            }
        });
        $log = [];
        Event::listen(TransactionBeginning::class, function () use (&$log): void {
            $log[] = ['sql' => 'BEGIN', 'bindings' => []];
        });
        DB::listen(function ($query) use (&$log): void {
            $log[] = ['sql' => $query->sql, 'bindings' => $query->bindings];
        });

        $this->closeWithSchedules($order, [$a1->id => '2026-12-10', $a3->id => '2026-12-10'], $by);

        $sql = array_column($log, 'sql');
        $begin = array_search('BEGIN', $sql, true);
        $this->assertNotFalse($begin);
        $this->assertStringStartsWith('select * from "assets"', $sql[$begin + 1]);
        $this->assertStringContainsString('/* for update */', $sql[$begin + 1]);

        $locks = array_filter($sql, fn (string $s): bool => str_contains($s, '/* for update */'));
        $scheduleLocks = array_filter($locks, fn (string $s): bool => str_contains($s, 'from "asset_maintenance_schedules"'));
        $itemLocks = array_filter($locks, fn (string $s): bool => str_contains($s, 'from "purchase_order_items"'));
        $proposalReads = array_filter($sql, fn (string $s): bool => str_contains($s, 'from "vendor_status_proposals"'));

        $this->assertCount(2, $scheduleLocks);
        $this->assertNotEmpty($itemLocks);
        $this->assertNotEmpty($proposalReads);
        $this->assertGreaterThan(max(array_keys($itemLocks)), min(array_keys($scheduleLocks)), 'Jadwal dikunci sesudah baris PO.');
        $this->assertGreaterThan(max(array_keys($proposalReads)), min(array_keys($scheduleLocks)), 'Jadwal dikunci sesudah usulan.');

        foreach ($scheduleLocks as $statement) {
            $this->assertStringContainsString('"asset_maintenance_schedules"."id" = ?', $statement);
        }

        $this->assertSame($ids, array_values(array_map(fn (int $i): string => (string) $log[$i]['bindings'][0], array_keys($scheduleLocks))), 'Urutan kunci jadwal mengikuti urutan aset.');

        foreach ($locks as $statement) {
            if (str_contains($statement, 'asset_maintenance_schedules')) {
                $this->assertDoesNotMatchRegularExpression('/"asset_id" (=|in)/', $statement);
            }
        }
    }

    public function test_sa14_the_pure_rule_names_each_reason(): void
    {
        $editor = app(MaintenanceScheduleEditor::class);
        $good = MasterStatus::query()->where('code', 'BAIK')->firstOrFail();
        $locked = MasterStatus::query()->ownedByProcess()->firstOrFail();
        $make = fn (array $overrides = []): AssetMaintenanceSchedule => AssetMaintenanceSchedule::factory()->make([
            'asset_id' => $this->poAsset()->id,
            'interval_value' => 1,
            'anchor_day' => 10,
            'last_maintained_at' => '2026-11-10',
            'next_due_at' => '2026-12-10',
            ...$overrides,
        ]);
        $yearlyAtTheEdge = ['interval_type' => IntervalType::Year, 'anchor_day' => 15, 'anchor_month' => 12, 'next_due_at' => '2099-12-15'];

        $cases = [
            'tanpa jadwal' => ['no_active_schedule', null, false, $good, '2026-11-20'],
            'nonaktif' => ['no_active_schedule', $make(['is_active' => false]), false, $good, '2026-11-20'],
            'aktif tanpa tenggat' => ['no_active_schedule', $make(['next_due_at' => null]), false, $good, '2026-11-20'],
            'tidak dapat diperbaiki' => ['unrepairable', $make(), true, $good, '2026-11-20'],
            'lebih lama' => ['older_than_last', $make(['last_maintained_at' => '2026-11-21']), false, $good, '2026-11-20'],
            'tanggal sama' => [null, $make(['last_maintained_at' => '2026-11-20']), false, $good, '2026-11-20'],
            'di luar rentang' => ['schedule_unreachable', $make($yearlyAtTheEdge), false, $good, '2026-11-20'],
            'status milik proses' => ['asset_locked', $make(), false, $locked, '2026-11-20'],
            'akan dimajukan' => [null, $make(), false, $good, '2026-11-20'],
        ];

        foreach ($cases as $label => [$expected, $schedule, $unrepairable, $status, $date]) {
            $this->assertSame($expected, $editor->vendorCompletionBlockingReason($schedule, $unrepairable, $status, $date), $label);
        }
    }

    public function test_sa16_the_schedule_work_costs_a_constant_plus_a_fixed_number_per_advanced_asset(): void
    {
        $measure = function (int $scheduled, bool $ticked): array {
            $assets = $this->sortedAssets(3);
            $map = [];

            foreach (array_slice($assets, 0, $scheduled) as $asset) {
                $this->scheduleFor($asset);
                $map[$asset->id] = '2026-12-10';
            }

            $order = $this->closingPo($assets);
            $by = $this->poUser();
            $log = [];
            $recording = true;
            DB::listen(function ($query) use (&$log, &$recording): void {
                if ($recording) {
                    $log[] = $query->sql;
                }
            });
            $this->closeWithSchedules($order, $ticked ? $map : null, $by);
            $recording = false;

            return [count($log), count(array_filter($log, fn (string $s): bool => str_contains($s, 'from "vendor_work_items"')))];
        };

        [$base] = $measure(3, false);
        [$one, $workReadsOne] = $measure(1, true);
        [$three, $workReadsThree] = $measure(3, true);

        // 2 bacaan himpunan (baris kerja, id jadwal) + 5 per aset dimajukan (kunci aset, status, id jadwal, kunci jadwal, tulis).
        $this->assertSame(2 + 5, $one - $base, 'satu aset berjadwal');
        $this->assertSame(2 + 5 * 3, $three - $base, 'tiga aset berjadwal');
        $this->assertSame($workReadsOne, $workReadsThree, 'Baris kerja dibaca sekali untuk semua aset.');
    }

    public function test_sa17_a_stale_last_asset_rolls_back_the_schedules_already_written(): void
    {
        [$a1, $a2, $a3] = $this->sortedAssets(3);

        foreach ([$a1, $a2, $a3] as $asset) {
            $this->scheduleFor($asset);
        }

        $order = $this->closingPo([$a1, $a2, $a3]);
        $before = [$this->scheduleRow($a1), $this->scheduleRow($a2), $this->scheduleRow($a3)];
        $this->travel(1)->hours();

        $e = $this->closingRejection(fn () => $this->closeWithSchedules($order, [$a1->id => '2026-12-10', $a2->id => '2026-12-10', $a3->id => '2026-12-11']));

        $this->assertSame('schedule_changed', $e->reason);
        $this->assertSame($before, [$this->scheduleRow($a1), $this->scheduleRow($a2), $this->scheduleRow($a3)]);
        $this->assertSame(['2026-11-10', '2026-12-10', true], $this->dates($a1));
        $this->assertSame('selesai', $this->orderStatus($order));
        $this->assertSame([], $this->storedPoFiles());
    }

    public function test_sa18_a_mixed_order_advances_only_the_eligible_asset(): void
    {
        [$a1, $a2, $a3] = $this->sortedAssets(3);
        $this->scheduleFor($a1);
        $this->scheduleFor($a3);
        $order = $this->closingPo([$a1, $a2, $a3], [$a3->id => ['unrepairable' => true]]);
        $before = $this->scheduleRow($a3);

        $this->closeWithSchedules($order, [$a1->id => '2026-12-10']);

        $this->assertSame('ditutup', $this->orderStatus($order));
        $this->assertSame(['2026-11-20', '2027-01-10', true], $this->dates($a1));
        $this->assertSame($before, $this->scheduleRow($a3));
        $this->assertSame(2, DB::table('asset_maintenance_schedules')->count());
    }

    public function test_sa19_the_same_day_still_advances_and_only_a_later_maintenance_is_skipped(): void
    {
        [$same, $earlier, $later] = $this->sortedAssets(3);
        $this->scheduleFor($same, ['last_maintained_at' => '2026-11-20']);
        $this->scheduleFor($earlier, ['last_maintained_at' => '2026-11-19']);
        $this->scheduleFor($later, ['last_maintained_at' => '2026-11-21']);
        $order = $this->closingPo([$same, $earlier, $later]);
        $before = $this->scheduleRow($later);

        $this->closeWithSchedules($order, [$same->id => '2026-12-10', $earlier->id => '2026-12-10']);

        $this->assertSame(['2026-11-20', '2027-01-10', true], $this->dates($same));
        $this->assertSame(['2026-11-20', '2027-01-10', true], $this->dates($earlier));
        $this->assertSame($before, $this->scheduleRow($later));
    }

    public function test_sa20_a_status_taken_over_by_a_process_after_the_dialog_is_a_change(): void
    {
        $a1 = $this->poAsset();
        $this->scheduleFor($a1);
        $order = $this->closingPo([$a1]);
        $before = $this->scheduleRow($a1);
        DB::table('assets')->where('id', $a1->id)->update(['master_status_id' => MasterStatus::query()->ownedByProcess()->firstOrFail()->id]);

        $e = $this->closingRejection(fn () => $this->closeWithSchedules($order, [$a1->id => '2026-12-10']));

        $this->assertSame('schedule_changed', $e->reason);
        $this->assertSame($before, $this->scheduleRow($a1));
    }

    public function test_sa21_an_asset_without_finished_vendor_work_fails_loudly_on_write_but_not_on_the_detail_page(): void
    {
        $a1 = $this->poAsset();
        $this->scheduleFor($a1);
        $order = $this->closingPo([$a1]);
        $before = $this->scheduleRow($a1);
        $work = DB::table('vendor_work_items')->where('purchase_order_id', $order->id)->value('id');
        DB::table('vendor_work_photos')->where('vendor_work_item_id', $work)->delete();
        DB::table('vendor_work_items')->where('id', $work)->delete();

        try {
            $this->closeWithSchedules($order, []);
            $this->fail('ClosingScheduleDataException diharapkan.');
        } catch (ClosingScheduleDataException $e) {
            $this->assertStringContainsString($a1->id, $e->getMessage());
        }

        $this->assertSame('selesai', $this->orderStatus($order));
        $this->assertSame($before, $this->scheduleRow($a1));
        $this->assertSame([], $this->storedPoFiles());

        Exceptions::fake();
        $props = [];
        $this->actingAs($this->poUser('inventaris'))->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->get(route('purchase-orders.show', $order))->assertOk()
            ->assertInertia(function (Assert $page) use (&$props): void {
                $props = $page->toArray()['props'];
            });

        $this->assertTrue($props['can']['upload_confirmation']);
        $this->assertNull($props['closing_schedules']);
        Exceptions::assertReported(ClosingScheduleDataException::class);

        // Hanya data rusak yang ditelan: kesalahan pemrograman lain dari penyusun tetap menggagalkan halaman.
        $this->app->bind(ClosingScheduleAdvancer::class, fn (): ClosingScheduleAdvancer => new class implements ClosingScheduleAdvancer
        {
            public function normalizeExpected(mixed $expected): array
            {
                return [];
            }

            public function candidates(PurchaseOrder $order, iterable $assets): array
            {
                throw new LogicException('Kesalahan lain.');
            }

            public function advanceForClosedOrder(PurchaseOrder $lockedOrder, array $lockedAssets, array $expected, User $by): void {}
        });
        Route::getRoutes()->getByName('purchase-orders.show')->flushController();

        $this->get(route('purchase-orders.show', $order))->assertStatus(500);
    }
}
