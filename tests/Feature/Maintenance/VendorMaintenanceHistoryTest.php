<?php

namespace Tests\Feature\Maintenance;

use App\Enums\PurchaseOrderStatus;
use App\Enums\WorkSessionCloseReason;
use App\Models\Asset;
use App\Models\AssetMaintenance;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\VendorWorkItem;
use App\Models\WorkSession;
use App\Support\Maintenance\VendorMaintenancePayload;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\TestCase;

/**
 * Checkpoint 6.11d (tingkat B), Q-G5 = A, Q-H4 = A, Q-H4b = A: baris pekerjaan vendor yang selesai di Riwayat Pemeliharaan Detail Aset
 * (`maintenance_history`, VM1-VM7) dan penjaga statis K32 (payload hanya membaca, tidak pernah menulis `asset_maintenances`).
 * Data lewat penulis dan pintu resmi PO; baris kerja lewat pabrik (penulis vendor diuji di tempatnya).
 */
class VendorMaintenanceHistoryTest extends TestCase
{
    use BuildsPurchaseOrders, RefreshDatabase;

    private const VENDOR_KEYS = ['source', 'finished_on', 'started_at', 'finished_at', 'cost', 'po_cancelled', 'po_number', 'po_url', 'is_unrepairable', 'work_note'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        Storage::fake(PurchaseOrderFiles::disk());
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private function props(string $role, Asset $asset): array
    {
        $props = [];
        $this->actingAsRole($role)->get(route('assets.show', $asset))->assertOk()
            ->assertInertia(function (Assert $page) use (&$props): void {
                $props = $page->toArray()['props'];
            });

        return $props;
    }

    /**
     * PO Terbit satu baris (harga `$price`, jumlah 1) untuk aset itu, lewat penulis dan inti resmi.
     */
    private function orderFor(Asset $asset, string $price = '2500000.50'): PurchaseOrder
    {
        $draft = $this->poWriter()->create($this->poPayload([$asset], ['items' => [['asset_id' => $asset->id, 'unit_price' => $price, 'quantity' => 1]]]), null, $this->poUser());

        return $this->probe()->move($draft, PurchaseOrderStatus::Terbit, $this->poUser());
    }

    private function sessionOf(PurchaseOrder $order): WorkSession
    {
        return WorkSession::factory()->closed(WorkSessionCloseReason::Dikirim)->create(['purchase_order_id' => $order->id]);
    }

    private function rowOf(PurchaseOrder $order, Asset $asset): PurchaseOrderItem
    {
        return PurchaseOrderItem::query()->where('purchase_order_id', $order->id)->where('asset_id', $asset->id)->firstOrFail();
    }

    /**
     * Baris kerja SELESAI untuk aset di PO itu pada waktu UTC tertentu.
     */
    private function finishedWork(PurchaseOrder $order, Asset $asset, string $finishedAtUtc, ?string $note = null, bool $unrepairable = false): VendorWorkItem
    {
        return VendorWorkItem::factory()->finished(workNote: $note, unrepairable: $unrepairable, at: CarbonImmutable::parse($finishedAtUtc, 'UTC'))->create([
            'purchase_order_item_id' => $this->rowOf($order, $asset)->id,
            'started_work_session_id' => $this->sessionOf($order)->id,
            'started_at' => CarbonImmutable::parse($finishedAtUtc, 'UTC')->subHours(2),
        ]);
    }

    private function cancel(PurchaseOrder $order): void
    {
        app(PurchaseOrderLifecycle::class)->cancel($order, 'Batal uji', $order->fresh()->revision, $this->poUser());
    }

    // VM1 --------------------------------------------------------------------------------------------------------------

    public function test_vm1_a_finished_row_appears_with_cost_equal_to_the_po_line_total_and_a_running_row_does_not(): void
    {
        $done = $this->poAsset();
        $running = $this->poAsset();
        $draft = $this->poWriter()->create($this->poPayload([$done, $running], ['items' => [
            ['asset_id' => $done->id, 'unit_price' => '2500000.50', 'quantity' => 2],
            ['asset_id' => $running->id, 'unit_price' => '700.00', 'quantity' => 1],
        ]]), null, $this->poUser());
        $order = $this->probe()->move($draft, PurchaseOrderStatus::Terbit, $this->poUser());
        $session = $this->sessionOf($order);
        // 20:00 UTC tanggal 25 = 03:00 WIB tanggal 26: tanggal pekerjaan menurut WIB.
        VendorWorkItem::factory()->finished(workNote: 'Kompresor diganti.', at: CarbonImmutable::parse('2026-10-25 20:00:00', 'UTC'))->create([
            'purchase_order_item_id' => $this->rowOf($order, $done)->id,
            'started_work_session_id' => $session->id,
            'started_at' => CarbonImmutable::parse('2026-10-25 18:00:00', 'UTC'),
        ]);
        $this->workRowForTest($session, $this->rowOf($order, $running), finished: false);

        $doneProps = $this->props('inventaris', $done);
        $rows = $doneProps['maintenance_history'];

        $this->assertCount(1, $rows);
        $this->assertSame(self::VENDOR_KEYS, array_keys($rows[0]));
        $this->assertSame('vendor', $rows[0]['source']);
        $this->assertSame('2026-10-26', $rows[0]['finished_on']);
        $this->assertSame($this->rowOf($order, $done)->total_price, $rows[0]['cost']);
        $this->assertSame('5000001.00', $rows[0]['cost']);
        $this->assertSame($order->po_number, $rows[0]['po_number']);
        $this->assertSame(route('purchase-orders.show', $order, absolute: false), $rows[0]['po_url']);
        $this->assertFalse($rows[0]['po_cancelled']);
        $this->assertFalse($rows[0]['is_unrepairable']);
        $this->assertSame('Kompresor diganti.', $rows[0]['work_note']);
        $this->assertSame('2026-10-25T20:00:00+00:00', $rows[0]['finished_at']);
        $this->assertSame('2026-10-25T18:00:00+00:00', $rows[0]['started_at']);

        $this->assertSame([], $this->props('inventaris', $running)['maintenance_history'], 'Baris berjalan tidak muncul.');
        $json = (string) json_encode($rows, JSON_UNESCAPED_SLASHES);
        foreach (['photo', 'urgent', 'tenant_id', '"id"', 'purchase_order_id', 'session'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $json, $forbidden);
        }
    }

    // VM2 --------------------------------------------------------------------------------------------------------------

    public function test_vm2_rows_of_another_asset_another_po_or_another_tenant_never_leak(): void
    {
        $asset = $this->poAsset();
        $neighbour = $this->poAsset();
        $order = $this->orderFor($asset, '111.00');
        $this->finishedWork($order, $asset, '2026-10-10 03:00:00', 'Milik aset ini');
        $otherOrder = $this->orderFor($neighbour, '222.00');
        $this->finishedWork($otherOrder, $neighbour, '2026-10-11 03:00:00', 'Milik tetangga');

        $context = app(TenantContext::class);
        $context->set($this->other, remember: false);

        try {
            $foreignAsset = $this->poAsset($this->other);
            $foreignDraft = $this->poWriter()->create($this->poPayload([$foreignAsset]), null, $this->poUser('admin', $this->other));
            $foreignOrder = $this->probe()->move($foreignDraft, PurchaseOrderStatus::Terbit, $this->poUser('admin', $this->other));
            $this->finishedWork($foreignOrder, $foreignAsset, '2026-10-12 03:00:00', 'Milik tenant lain');
        } finally {
            $context->set($this->tenant, remember: false);
        }

        $rows = $this->props('admin', $asset)['maintenance_history'];

        $this->assertCount(1, $rows);
        $this->assertSame('Milik aset ini', $rows[0]['work_note']);
        $this->assertSame('111.00', $rows[0]['cost']);
        $this->assertStringNotContainsString('Milik tenant lain', (string) json_encode($rows));
        $this->assertStringNotContainsString('Milik tetangga', (string) json_encode($rows));

        // Aset tenant lain tidak terjangkau dari tenant ini (404), sehingga riwayatnya tidak pernah terbaca.
        $this->actingAsRole('admin')->get(route('assets.show', $foreignAsset))->assertNotFound();

        // Pembaca langsung (di luar HTTP) bagi aset tenant lain di konteks tenant ini juga kosong (TenantScope).
        $this->assertSame([], app(VendorMaintenancePayload::class)->rows($this->poUser('admin'), $foreignAsset));
    }

    // VM3 --------------------------------------------------------------------------------------------------------------

    public function test_vm3_the_merged_order_is_date_descending_then_time_descending_with_internal_records(): void
    {
        $asset = $this->poAsset();
        $old = $this->orderFor($asset, '100.00');
        $this->finishedWork($old, $asset, '2026-10-22 03:00:00', 'Vendor lama');
        $this->cancel($old);
        $recent = $this->orderFor($asset, '200.00');
        $this->finishedWork($recent, $asset, '2026-10-25 20:00:00', 'Vendor baru');

        $internalTie = AssetMaintenance::factory()->create(['asset_id' => $asset->id, 'maintenance_date' => '2026-10-26']);
        $internalOld = AssetMaintenance::factory()->create(['asset_id' => $asset->id, 'maintenance_date' => '2026-10-20']);

        $props = $this->props('inventaris', $asset);
        $history = $props['maintenance_history'];

        $this->assertCount(4, $history);
        // Tanggal sama (26 Okt WIB): vendor selesai 25 Okt 20:00 UTC lebih baru daripada catatan internal dibuat 15 Okt.
        $this->assertSame(
            ['vendor:Vendor baru', 'internal:'.$internalTie->id, 'vendor:Vendor lama', 'internal:'.$internalOld->id],
            array_map(fn (array $row): string => $row['source'] === 'vendor' ? 'vendor:'.$row['work_note'] : 'internal:'.$row['id'], $history),
        );
        $this->assertSame('internal', $history[1]['source']);
        $this->assertSame('2026-10-26', $history[1]['maintenance_date']);

        // Prop 6.3a tidak berubah: hanya catatan internal, urutan lama.
        $this->assertSame([$internalTie->id, $internalOld->id], array_column($props['maintenance_records'], 'id'));
    }

    // VM4 --------------------------------------------------------------------------------------------------------------

    public function test_vm4_visibility_follows_q_h4_cost_for_every_asset_view_holder_and_po_number_and_link_only_for_maintenance_view(): void
    {
        $asset = $this->poAsset();
        $order = $this->orderFor($asset, '321.00');
        $this->finishedWork($order, $asset, '2026-10-10 03:00:00');

        foreach (['admin', 'inventaris', 'sarpras'] as $role) {
            $row = $this->props($role, $asset)['maintenance_history'][0];
            $this->assertSame('321.00', $row['cost'], $role);
            $this->assertSame($order->po_number, $row['po_number'], $role);
            $this->assertNotNull($row['po_url'], $role);
        }

        // Pemegang asset.view tanpa maintenance.view: biaya ada, nomor PO dan tautan tidak (Auditor dan peran buatan).
        $viewer = $this->userWithRole($this->tenant, $this->roleWith('pelihat_aset', ['asset.view']));
        $props = [];
        $this->actingAs($viewer)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->get(route('assets.show', $asset))->assertOk()
            ->assertInertia(function (Assert $page) use (&$props): void {
                $props = $page->toArray()['props'];
            });
        $row = $props['maintenance_history'][0];
        $this->assertSame('321.00', $row['cost']);
        $this->assertNull($row['po_number']);
        $this->assertNull($row['po_url']);

        $auditor = $this->props('auditor', $asset)['maintenance_history'][0];
        $this->assertSame('321.00', $auditor['cost']);
        $this->assertNull($auditor['po_number']);
        $this->assertNull($auditor['po_url']);

        // Tanpa asset.view: tidak ada riwayat sama sekali.
        $blind = $this->userWithRole($this->tenant, $this->roleWith('tanpa_lihat_aset', ['maintenance.view']));
        $this->assertNull(app(VendorMaintenancePayload::class)->rows($blind, $asset));
    }

    // VM5 --------------------------------------------------------------------------------------------------------------

    public function test_vm5_the_asset_maintenances_table_is_never_written_by_vendor_work_or_by_the_screen(): void
    {
        $asset = $this->poAsset();
        $order = $this->orderFor($asset);
        $this->assertSame(0, DB::table('asset_maintenances')->count());

        $this->finishedWork($order, $asset, '2026-10-10 03:00:00');
        $props = $this->props('admin', $asset);

        $this->assertSame(0, DB::table('asset_maintenances')->count(), 'Pekerjaan vendor dan layar tidak menulis asset_maintenances.');
        $this->assertSame([], $props['maintenance_records']);
        $this->assertCount(1, $props['maintenance_history']);

        // Siklus penuh sampai PO Ditutup lewat pintu resmi juga tidak menulisnya.
        $closed = $this->makeClosedPo([$this->poAsset()]);
        $this->assertSame(PurchaseOrderStatus::Ditutup, $closed->fresh()->status);
        $this->assertSame(0, DB::table('asset_maintenances')->count());
    }

    // VM6 --------------------------------------------------------------------------------------------------------------

    public function test_vm6_the_number_of_queries_does_not_depend_on_the_number_of_vendor_rows(): void
    {
        $asset = $this->poAsset();
        $first = $this->orderFor($asset, '10.00');
        $this->finishedWork($first, $asset, '2026-10-01 03:00:00');
        // Aset bebas (PO dibatalkan) pada kedua pengukuran: keadaan aset ikut menentukan kueri pilihan pindah/pinjam, bukan jumlah baris.
        $this->cancel($first);
        $this->props('admin', $asset); // pemanasan

        $one = $this->countQueries($asset);

        foreach (range(2, 6) as $i) {
            $order = $this->orderFor($asset, $i.'0.00');
            $this->finishedWork($order, $asset, sprintf('2026-10-%02d 03:00:00', $i + 1));
            $this->cancel($order);
        }

        $this->assertCount(6, $this->props('admin', $asset)['maintenance_history']);
        $this->assertSame($one, $this->countQueries($asset));
    }

    private function countQueries(Asset $asset): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    // VM7 --------------------------------------------------------------------------------------------------------------

    public function test_vm7_a_row_from_a_cancelled_po_shows_without_cost_and_is_flagged_while_a_live_po_row_is_not(): void
    {
        $asset = $this->poAsset();
        $cancelled = $this->orderFor($asset, '999.00');
        $this->finishedWork($cancelled, $asset, '2026-10-10 03:00:00', 'Sudah dikerjakan', unrepairable: true);
        $this->cancel($cancelled);
        $live = $this->orderFor($asset, '123.00');
        $this->finishedWork($live, $asset, '2026-10-12 03:00:00');

        $rows = array_column($this->props('inventaris', $asset)['maintenance_history'], null, 'po_number');

        $this->assertNull($rows[$cancelled->po_number]['cost']);
        $this->assertTrue($rows[$cancelled->po_number]['po_cancelled']);
        $this->assertTrue($rows[$cancelled->po_number]['is_unrepairable']);
        $this->assertSame('Sudah dikerjakan', $rows[$cancelled->po_number]['work_note']);
        $this->assertSame('123.00', $rows[$live->po_number]['cost']);
        $this->assertFalse($rows[$live->po_number]['po_cancelled']);

        // Pemegang asset.view tanpa maintenance.view: baris PO dibatalkan tetap tanpa biaya dan tanpa nomor PO.
        $auditor = $this->props('auditor', $asset)['maintenance_history'];
        $cancelledRow = array_values(array_filter($auditor, fn (array $row): bool => $row['po_cancelled']))[0];
        $this->assertNull($cancelledRow['cost']);
        $this->assertNull($cancelledRow['po_number']);
    }

    // K32 --------------------------------------------------------------------------------------------------------------

    private const PAYLOAD = 'Support/Maintenance/VendorMaintenancePayload.php';

    /**
     * @return list<string>
     */
    private function writeHits(string $code): array
    {
        $hits = [];
        $checks = [
            'asset-maintenance-model' => '/\bAssetMaintenance\b/',
            'table-literal' => '/asset_maintenances/',
            'recorder' => '/\bMaintenanceRecorder\b/',
            'relation' => '/->\s*maintenances\s*\(/',
            'raw-table' => '/DB::table\s*\(/',
            'insert' => '/->\s*(?:insert|insertGetId|upsert|insertOrIgnore)\s*\(/',
            'create' => '/(?:::|->)\s*(?:create|forceCreate|firstOrCreate|updateOrCreate|make)\s*\(/',
            'save' => '/->\s*(?:save|saveQuietly|push)\s*\(/',
            'update' => '/->\s*(?:update|increment|decrement)\s*\(/',
            'delete' => '/->\s*(?:delete|forceDelete|truncate)\s*\(/',
            'fill' => '/->\s*(?:fill|forceFill)\s*\(/',
            'lock' => '/lockForUpdate|sharedLock|lockForShare|DB::transaction/',
        ];

        foreach ($checks as $label => $pattern) {
            if (preg_match($pattern, $code) === 1) {
                $hits[] = $label;
            }
        }

        return $hits;
    }

    private function withoutComments(string $code): string
    {
        $out = '';

        foreach (token_get_all($code) as $token) {
            if (is_array($token)) {
                if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                    continue;
                }

                $out .= $token[1];
            } else {
                $out .= $token;
            }
        }

        return $out;
    }

    public function test_k32_the_vendor_history_payload_only_reads_and_never_touches_asset_maintenances(): void
    {
        $path = app_path(self::PAYLOAD);
        $this->assertFileExists($path);
        $code = $this->withoutComments((string) File::get($path));

        $this->assertSame(1, preg_match('/VendorWorkItem::query\(\)/', $code), 'Kontrol positif: payload membaca vendor_work_items lewat model ber-TenantScope.');
        $this->assertSame([], $this->writeHits($code), 'Payload riwayat vendor hanya membaca: '.json_encode($this->writeHits($code)));
    }

    public function test_k32_the_patterns_flag_every_forbidden_form_and_spare_the_real_read_code(): void
    {
        $forbidden = [
            '$m = AssetMaintenance::create($x);',
            "DB::table('asset_maintenances')->insert(\$row);",
            '$recorder = app(MaintenanceRecorder::class);',
            '$asset->maintenances()->create($x);',
            '$model->save();',
            '$q->update(["a" => 1]);',
            '$q->delete();',
            '$m->forceFill($x);',
            '$q->lockForUpdate()->find($id);',
            'DB::transaction(fn () => 1);',
            'VendorWorkItem::query()->insert($rows);',
        ];

        foreach ($forbidden as $line) {
            $this->assertNotSame([], $this->writeHits($line), $line);
        }

        $this->assertSame([], $this->writeHits($this->withoutComments("<?php\n// AssetMaintenance::create(\$x); DB::table('asset_maintenances');\n")), 'Komentar diabaikan.');
        $this->assertSame([], $this->writeHits('$rows = VendorWorkItem::query()->where("asset_id", $id)->whereNotNull("finished_at")->get(["id"]);'));
    }
}
