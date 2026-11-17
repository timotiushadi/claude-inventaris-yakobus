<?php

namespace Tests\Feature\FollowUps;

use App\Models\FollowUpItem;
use App\Models\MasterItem;
use App\Models\PurchaseOrder;
use App\Support\FollowUps\FollowUpCloser;
use App\Support\FollowUps\FollowUpListQuery;
use App\Support\FollowUps\FollowUpRowPayload;
use App\Support\VendorProposals\VendorProposalDecider;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\BuildsFollowUps;
use Tests\TestCase;

/**
 * Checkpoint 6.10a, F28 sampai F39 -- {@see FollowUpListQuery}. Enam baris tenant A dibangun lewat jalur NYATA (pemutus, Batal PO),
 * dengan waktu pembuatan diatur `travelTo`; tiga baris tenant B lewat pabrik (keberadaannya diasersi `DB::table`):
 *  R1 disetujui terbuka PO1 aset `SY/A/001` (03:10), R2 ditolak terbuka PO1 (03:20), R3 ditolak otomatis (Batal PO2) terbuka (03:30),
 *  R4 disetujui ditutup dan R5 ditolak ditutup (keduanya TEPAT 03:40:00, jadi urutan jatuh ke `id`), R6 ditolak terbuka aset
 *  "Kursi Lipat" (03:50). Waktu semua dalam 2026-10-15 UTC.
 */
class FollowUpListQueryTest extends TestCase
{
    use BuildsFollowUps, RefreshDatabase;

    /** @var array<string, string> R1..R6 => id Tindak Lanjut */
    private array $r = [];

    /** @var array<string, string> */
    private array $po = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        $this->fakeVendorPhotoDisk();
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    private function at(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse("2026-10-15 {$time}", 'UTC'));
    }

    private function buildWorld(): void
    {
        $w1 = $this->pendingWorld(2);
        $w2 = $this->pendingWorld(1);
        $w3 = $this->pendingWorld(3);
        DB::table('assets')->where('id', $w1['proposals'][0]->asset_id)->update(['asset_number' => 'SY/A/001']);
        $kursi = MasterItem::factory()->create(['tenant_id' => $this->tenant->id, 'master_category_id' => DB::table('master_items')->where('id', DB::table('assets')->where('id', $w3['proposals'][2]->asset_id)->value('master_item_id'))->value('master_category_id'), 'name' => 'Kursi Lipat']);
        DB::table('assets')->where('id', $w3['proposals'][2]->asset_id)->update(['master_item_id' => $kursi->id]);
        $this->po = ['PO1' => $w1['order']->po_number, 'PO2' => $w2['order']->po_number, 'PO3' => $w3['order']->po_number];

        $decider = app(VendorProposalDecider::class);
        $officer = $this->poUser('inventaris');
        $reload = fn ($proposal) => $proposal->fresh();

        // Sengaja TIDAK berurutan menurut waktu: urutan daftar harus datang dari created_at, bukan urutan penyisipan.
        $this->at('03:50:00');
        $decider->reject($reload($w3['proposals'][2]), $officer, 'R6');
        $this->at('03:40:00');
        $decider->approve($reload($w3['proposals'][0]), $officer, 'R4');
        $decider->reject($reload($w3['proposals'][1]), $officer, 'R5');
        $this->at('03:10:00');
        $decider->approve($reload($w1['proposals'][0]), $officer, 'R1');
        $this->at('03:20:00');
        $decider->reject($reload($w1['proposals'][1]), $officer, 'R2');
        $this->at('03:30:00');
        $this->cancelOrder($w2['order'], 'Alasan batal R3');

        $this->r = [
            'R1' => $this->followUpOf($w1['proposals'][0])->id, 'R2' => $this->followUpOf($w1['proposals'][1])->id,
            'R3' => $this->followUpOf($w2['proposals'][0])->id, 'R4' => $this->followUpOf($w3['proposals'][0])->id,
            'R5' => $this->followUpOf($w3['proposals'][1])->id, 'R6' => $this->followUpOf($w3['proposals'][2])->id,
        ];
        $this->at('04:00:00');

        foreach (['R4', 'R5'] as $key) {
            app(FollowUpCloser::class)->close(FollowUpItem::query()->findOrFail($this->r[$key]), $officer, "tutup {$key}");
        }

        // Tenant B: tiga baris pabrik; keberadaannya dipastikan sebelum asersi "tidak tampil".
        for ($i = 0; $i < 3; $i++) {
            $this->factoryFollowUp($this->other);
        }

        $this->assertSame(6, DB::table('follow_up_items')->where('tenant_id', $this->tenant->id)->count(), 'Prasyarat: enam baris tenant A.');
        $this->assertSame(3, DB::table('follow_up_items')->where('tenant_id', $this->other->id)->count(), 'Prasyarat: tiga baris tenant B.');
    }

    /**
     * Urutan R-id menurut `created_at` lalu `id`, untuk himpunan kunci tertentu (R4 dan R5 sama detik: jatuh ke id).
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    private function ordered(array $keys): array
    {
        $rows = DB::table('follow_up_items')->whereIn('id', array_map(fn (string $k): string => $this->r[$k], $keys))->get(['id', 'created_at'])
            ->sort(fn (object $a, object $b): int => strcmp((string) $a->created_at, (string) $b->created_at) ?: strcmp($a->id, $b->id));

        return $rows->pluck('id')->values()->all();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private function ids(array $input = []): array
    {
        return collect((new FollowUpListQuery)->paginate(FollowUpListQuery::filtersFrom($input))->items())->pluck('id')->all();
    }

    public function test_f28_the_default_view_is_open_rows_of_the_active_tenant_oldest_first(): void
    {
        $this->buildWorld();

        $this->assertSame($this->ordered(['R1', 'R2', 'R3', 'R6']), $this->ids());
        $this->assertSame([$this->r['R1'], $this->r['R2'], $this->r['R3'], $this->r['R6']], $this->ids(), 'Urutan created_at naik: R1 03:10, R2 03:20, R3 03:30, R6 03:50.');
    }

    public function test_f29_closed_view(): void
    {
        $this->buildWorld();

        $this->assertSame($this->ordered(['R4', 'R5']), $this->ids(['status' => 'ditutup']));
    }

    public function test_f30_all_statuses_sorted_by_created_at_then_id(): void
    {
        $this->buildWorld();

        $this->assertSame($this->ordered(['R1', 'R2', 'R3', 'R4', 'R5', 'R6']), $this->ids(['status' => 'semua']));
    }

    public function test_f31_origin_is_derived_from_the_proposal_decision_and_automatic_rejections_are_rejected(): void
    {
        $this->buildWorld();

        $this->assertSame([$this->r['R1']], $this->ids(['origin' => 'disetujui']));
        $this->assertSame($this->ordered(['R1', 'R4']), $this->ids(['origin' => 'disetujui', 'status' => 'semua']));
        $this->assertSame([$this->r['R2'], $this->r['R3'], $this->r['R6']], $this->ids(['origin' => 'ditolak']));
    }

    public function test_f32_the_order_number_filter_is_partial_and_never_reaches_another_tenant(): void
    {
        $this->buildWorld();
        $foreign = DB::table('purchase_orders')->where('tenant_id', $this->other->id)->value('po_number');
        $this->assertNotNull($foreign, 'Prasyarat: PO tenant B ada.');

        $this->assertSame([$this->r['R1'], $this->r['R2']], $this->ids(['po' => $this->po['PO1']]));
        $this->assertSame([$this->r['R1'], $this->r['R2']], $this->ids(['po' => explode('/', $this->po['PO1'])[3]]), 'Pencocokan sebagian.');
        $this->assertSame([], $this->ids(['po' => $foreign, 'status' => 'semua']));
    }

    public function test_f33_the_asset_filter_matches_number_or_item_name_and_escapes_wildcards(): void
    {
        $this->buildWorld();

        $this->assertSame([$this->r['R6']], $this->ids(['asset' => 'kursi']));
        $this->assertSame([$this->r['R1']], $this->ids(['asset' => 'SY/A/001']));
        $this->assertSame([], $this->ids(['asset' => '%', 'status' => 'semua']), 'Karakter % pengguna bukan wildcard.');
        $this->assertSame([], $this->ids(['asset' => '_', 'status' => 'semua']), 'Karakter _ pengguna bukan wildcard.');
    }

    /**
     * Escape harfiah: nama barang `Kabel 50%_A!` ditemukan lewat `50%_A!` (ketiga karakter khusus cocok apa adanya) dan TIDAK lewat `50x_A!`
     * atau `50%xA!` (kalau `%`/`_` masih wildcard, kedua pola itu ikut cocok). Mutasi: kembalikan `addcslashes` atau buang `escape '!'`.
     */
    public function test_f33b_the_asset_filter_matches_special_characters_literally(): void
    {
        $this->buildWorld();
        DB::table('master_items')->where('name', 'Kursi Lipat')->update(['name' => 'Kabel 50%_A!']);

        $this->assertSame([$this->r['R6']], $this->ids(['asset' => '50%_A!']), 'Karakter khusus dicari harfiah.');
        $this->assertSame([], $this->ids(['asset' => '50x_A!']), '% bukan wildcard');
        $this->assertSame([], $this->ids(['asset' => '50%xA!']), '_ bukan wildcard');
        $this->assertSame([$this->r['R6']], $this->ids(['asset' => 'kabel 50%']), 'Pencocokan sebagian dengan %.');
    }

    /**
     * SQLite tidak membuktikan batas waktu (string tanpa zona); varian MySQL ada di `FollowUpConcurrencyMySqlTest` (FM6). Di sini
     * logika batasnya: 23:59:59 WIB tgl 17 masuk `to=17`, 00:00:00 WIB tgl 18 masuk `from=18`.
     */
    public function test_f34_the_date_filters_cut_at_midnight_wib(): void
    {
        $before = $this->factoryFollowUp();
        $after = $this->factoryFollowUp();
        DB::table('follow_up_items')->where('id', $before->id)->update(['created_at' => '2026-11-17 16:59:59']);
        DB::table('follow_up_items')->where('id', $after->id)->update(['created_at' => '2026-11-17 17:00:00']);

        $this->assertSame([$after->id], $this->ids(['from' => '2026-11-18']));
        $this->assertSame([$before->id], $this->ids(['to' => '2026-11-17']));
        $this->assertSame([$before->id, $after->id], $this->ids(['from' => '2026-11-17', 'to' => '2026-11-18']));
        $this->assertSame([], $this->ids(['from' => '2026-11-18', 'to' => '2026-11-17']));
    }

    public function test_f35_invalid_filter_values_are_ignored(): void
    {
        $this->buildWorld();

        $this->assertSame($this->ids(), $this->ids(['status' => 'x', 'from' => '2026-13-01', 'to' => '2026-02-30', 'page' => '-1', 'origin' => 'acak']));
        $this->assertSame([], FollowUpListQuery::filtersFrom(['status' => 'x', 'from' => '2026-13-01', 'page' => '-1']));
        $this->assertSame(['status' => 'semua', 'page' => '2'], FollowUpListQuery::filtersFrom(['status' => 'semua', 'page' => '2', 'zzz' => 'abaikan']));
    }

    public function test_f36_total_equals_the_paginator_total_for_every_filter(): void
    {
        $this->buildWorld();
        $query = new FollowUpListQuery;

        foreach ([[], ['status' => 'ditutup'], ['status' => 'semua'], ['origin' => 'ditolak'], ['po' => $this->po['PO1']], ['asset' => 'kursi'], ['asset' => '%']] as $input) {
            $filters = FollowUpListQuery::filtersFrom($input);
            $this->assertSame($query->paginate($filters)->total(), $query->total($filters), json_encode($input));
        }
    }

    public function test_f37_has_any_and_open_count_ignore_the_filters_and_the_other_tenant(): void
    {
        $query = new FollowUpListQuery;
        $this->assertFalse($query->hasAny(), 'Tenant tanpa baris.');
        $this->buildWorld();

        $this->assertTrue($query->hasAny());
        $this->assertSame(4, $query->openCount());
        $this->assertSame([], $this->ids(['asset' => 'tidak-ada-yang-cocok', 'status' => 'semua']));
        $this->assertTrue($query->hasAny(), 'true walau filter tidak cocok.');
    }

    public function test_f38_the_query_count_does_not_grow_with_the_number_of_rows(): void
    {
        $this->factoryFollowUps(1);
        $count = function (): int {
            $n = 0;
            Event::listen(QueryExecuted::class, function () use (&$n): void {
                $n++;
            });
            $page = (new FollowUpListQuery)->paginate([]);
            $today = CarbonImmutable::parse('2026-10-15', 'Asia/Jakarta');
            $rows = $page->getCollection()->map(fn (FollowUpItem $item): array => FollowUpRowPayload::for($item, $today, true))->all();

            return $n * 1000 + count($rows);
        };

        $one = $count();
        $this->factoryFollowUps(24);
        $many = $count();

        $this->assertSame(1, $one % 1000);
        $this->assertSame(25, $many % 1000);
        $this->assertSame(intdiv($one, 1000), intdiv($many, 1000), 'Jumlah kueri tetap: '.intdiv($one, 1000).' vs '.intdiv($many, 1000));
        fwrite(STDERR, "\n[F38] jumlah kueri paginate + payload: 1 baris = ".intdiv($one, 1000).', 25 baris = '.intdiv($many, 1000)."\n");
    }

    public function test_f39_filters_stay_inside_the_tenant_even_when_the_other_tenant_uses_the_same_numbers(): void
    {
        $this->buildWorld();
        $foreignAsset = DB::table('follow_up_items')->where('tenant_id', $this->other->id)->value('asset_id');
        DB::table('assets')->where('id', $foreignAsset)->update(['asset_number' => 'X-SY/A/001']);
        DB::table('purchase_orders')->where('tenant_id', $this->other->id)->limit(1)->update(['po_number' => 'X-'.$this->po['PO1']]);

        $queries = [];
        Event::listen(QueryExecuted::class, function (QueryExecuted $e) use (&$queries): void {
            $queries[] = $e->sql;
        });

        $this->assertSame([$this->r['R1']], $this->ids(['asset' => 'SY/A/001', 'status' => 'semua']));
        $this->assertSame([$this->r['R1'], $this->r['R2']], $this->ids(['po' => $this->po['PO1'], 'status' => 'semua']));
        $this->assertNotSame(0, PurchaseOrder::query()->withoutGlobalScopes()->where('tenant_id', $this->other->id)->where('po_number', 'X-'.$this->po['PO1'])->count(), 'Prasyarat: nomor yang memuat nomor PO1 ada di tenant B.');
        $this->assertNotSame([], $queries);
    }
}
