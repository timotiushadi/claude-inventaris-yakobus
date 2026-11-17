<?php

namespace Tests\Feature\FollowUps;

use App\Models\FollowUpItem;
use App\Models\User;
use App\Support\FollowUps\FollowUpAge;
use App\Support\FollowUps\FollowUpCloser;
use App\Support\FollowUps\FollowUpListQuery;
use App\Support\FollowUps\FollowUpRowPayload;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsFollowUps;
use Tests\TestCase;

/**
 * Checkpoint 6.10a, F40 sampai F46 -- {@see FollowUpRowPayload} dan {@see FollowUpAge}: kunci daftar putih PERSIS, asal turunan dari
 * keputusan usulan, umur hari kalender WIB, status yang sudah dibuang tetap terbaca, `po_ditutup` dirender apa adanya, dan payload tidak
 * memanggil petunjuk "PO aktif" (aset dimuat tanpa kolom penandanya). Baris dibaca lewat {@see FollowUpListQuery} sungguhan.
 */
class FollowUpRowPayloadTest extends TestCase
{
    use BuildsFollowUps, RefreshDatabase;

    private const TOP_KEYS = ['age_days', 'asset', 'auto_rejection', 'can', 'closed_at', 'closed_by_name', 'closed_note', 'created_at', 'current_status', 'id', 'origin', 'proposal', 'purchase_order', 'status'];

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

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::parse('2026-11-18 09:00:00', 'Asia/Jakarta');
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadOf(FollowUpItem $item, bool $canClose = true, ?CarbonImmutable $today = null): array
    {
        $loaded = (new FollowUpListQuery)->paginate(['status' => 'semua'])->getCollection()->firstWhere('id', $item->id);
        $this->assertNotNull($loaded, 'Prasyarat: baris ada di daftar.');

        return FollowUpRowPayload::for($loaded, $today ?? $this->today(), $canClose);
    }

    public function test_f40_the_top_level_and_nested_keys_are_exactly_the_whitelist(): void
    {
        ['item' => $item] = $this->approvedFollowUp();

        $payload = $this->payloadOf($item);
        $keys = array_keys($payload);
        sort($keys);

        $this->assertSame(self::TOP_KEYS, $keys);
        $this->assertSame(['asset_number', 'id', 'name'], collect(array_keys($payload['asset']))->sort()->values()->all());
        $this->assertSame(['id', 'po_number'], collect(array_keys($payload['purchase_order']))->sort()->values()->all());
        $this->assertSame(['close'], array_keys($payload['can']));
        $this->assertSame(['decided_at', 'decided_by_name', 'decision_note', 'proposed_status', 'status_at_proposal', 'vendor_note'], collect(array_keys($payload['proposal']))->sort()->values()->all());
        $this->assertSame(['dihitung_aset_aktif', 'mengunci_transaksi', 'name', 'wajib_diaudit'], collect(array_keys($payload['current_status']))->sort()->values()->all());
        $this->assertStringNotContainsString('tenant_id', json_encode($payload));
        $this->assertStringNotContainsString($item->vendor_status_proposal_id, json_encode($payload), 'Id usulan tidak dikirim.');
    }

    public function test_f41_an_automatically_rejected_row_carries_the_canceller_and_the_cancel_reason(): void
    {
        ['item' => $item, 'world' => $world] = $this->autoRejectedFollowUp('Alasan batal F41');
        $admin = User::query()->findOrFail(DB::table('vendor_status_proposals')->where('id', $item->vendor_status_proposal_id)->value('decided_by'));

        $payload = $this->payloadOf($item);

        $this->assertSame('ditolak', $payload['origin']);
        $this->assertSame('po_dibatalkan', $payload['auto_rejection']);
        $this->assertSame($admin->name, $payload['proposal']['decided_by_name']);
        $this->assertSame('Alasan batal F41', $payload['proposal']['decision_note']);
        $this->assertSame($world['order']->po_number, $payload['purchase_order']['po_number']);
        $this->assertSame('Catatan vendor', $payload['proposal']['vendor_note']);
    }

    public function test_f42_a_closed_row_has_no_age_and_no_close_action_even_when_allowed(): void
    {
        ['item' => $item] = $this->approvedFollowUp();
        $closer = $this->poUser('inventaris');
        app(FollowUpCloser::class)->close($item, $closer, 'Selesai F42');

        $payload = $this->payloadOf($item, canClose: true);

        $this->assertSame('ditutup', $payload['status']);
        $this->assertNull($payload['age_days']);
        $this->assertSame($closer->name, $payload['closed_by_name']);
        $this->assertSame('Selesai F42', $payload['closed_note']);
        $this->assertNotNull($payload['closed_at']);
        $this->assertFalse($payload['can']['close']);
        $this->assertSame('disetujui', $payload['origin']);
    }

    public function test_f43_the_age_counts_calendar_days_in_wib(): void
    {
        ['item' => $one] = $this->approvedFollowUp();
        ['item' => $two] = $this->approvedFollowUp();
        // 17:00 UTC = 00:00 WIB tanggal 18 (umur 0); 16:59:59 UTC = 23:59:59 WIB tanggal 17 (umur 1); hari ini WIB = 2026-11-18.
        DB::table('follow_up_items')->where('id', $one->id)->update(['created_at' => '2026-11-17 17:00:00']);
        DB::table('follow_up_items')->where('id', $two->id)->update(['created_at' => '2026-11-17 16:59:59']);
        $today = CarbonImmutable::parse('2026-11-18 00:00:00', 'Asia/Jakarta');

        $this->assertSame(0, $this->payloadOf($one, today: $today)['age_days']);
        $this->assertSame(1, $this->payloadOf($two, today: $today)['age_days']);
        $this->assertSame(0, FollowUpAge::days((new FollowUpItem)->forceFill(['status' => 'terbuka', 'created_at' => '2026-11-18 00:30:00']), $today), 'Entri hari ini = 0.');
        $this->assertNull(FollowUpAge::days((new FollowUpItem)->forceFill(['status' => 'ditutup', 'created_at' => '2026-11-01 00:00:00']), $today));
    }

    public function test_f44_a_discarded_status_is_still_readable(): void
    {
        ['item' => $item] = $this->approvedFollowUp();
        $proposal = DB::table('vendor_status_proposals')->where('id', $item->vendor_status_proposal_id)->first();
        $assetStatus = DB::table('assets')->where('id', $item->asset_id)->value('master_status_id');
        DB::table('master_statuses')->whereIn('id', [$proposal->from_status_id, $proposal->proposed_status_id, $assetStatus])->update(['deleted_at' => '2026-10-01 00:00:00']);
        $this->assertSame(0, DB::table('master_statuses')->whereIn('id', [$proposal->from_status_id, $proposal->proposed_status_id, $assetStatus])->whereNull('deleted_at')->count(), 'Prasyarat: ketiga status sudah dibuang.');

        $payload = $this->payloadOf($item);

        $this->assertNotSame('', $payload['current_status']['name']);
        $this->assertNotSame('', $payload['proposal']['proposed_status']['name']);
        $this->assertNotSame('', $payload['proposal']['status_at_proposal']['name']);
    }

    public function test_f45_a_closed_by_order_end_marker_is_rendered_as_is(): void
    {
        ['item' => $item] = $this->autoRejectedFollowUp();
        DB::table('vendor_status_proposals')->where('id', $item->vendor_status_proposal_id)->update(['auto_rejection' => 'po_ditutup']);

        $this->assertSame('po_ditutup', $this->payloadOf($item)['auto_rejection']);
    }

    public function test_f46_the_payload_never_needs_the_active_purchase_order_marker(): void
    {
        ['item' => $item] = $this->approvedFollowUp();
        $this->assertNotNull(DB::table('assets')->where('id', $item->asset_id)->value('active_purchase_order_id'), 'Prasyarat: aset sungguh ber-PO aktif.');

        $loaded = (new FollowUpListQuery)->paginate([])->getCollection()->firstWhere('id', $item->id);

        $this->assertFalse(array_key_exists('active_purchase_order_id', $loaded->asset->getAttributes()), 'Aset dimuat tanpa kolom penanda PO aktif.');
        $this->assertIsArray(FollowUpRowPayload::for($loaded, $this->today(), true));
    }
}
