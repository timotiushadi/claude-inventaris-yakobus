<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Exceptions\PurchaseOrderException;
use App\Models\Asset;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderStatusEvent;
use App\Support\PurchaseOrders\PurchaseOrderRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\Support\PurchaseOrderLifecycleUncheckedProbe;
use Tests\TestCase;

/**
 * Checkpoint 6.5a, S13 -- inti `PurchaseOrderLifecycle` (K-3: tanpa pintu publik, diuji lewat subkelas test): masuk
 * himpunan aktif mengklaim SEMUA aset (kolom baris dan penanda aset), keluar mengosongkannya, antar status aktif tidak
 * menyentuh klaim, peta transisi ditegakkan, klaim bentrok menolak SELURUH PO tanpa klaim sebagian, dan himpunan baris
 * yang basi ditolak (`po_changed`). Invarian klaim dicek di akhir tiap test berklaim.
 */
class PurchaseOrderLifecycleTest extends TestCase
{
    use BuildsPurchaseOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    private function marker(Asset $asset): ?string
    {
        return DB::table('assets')->where('id', $asset->id)->value('active_purchase_order_id');
    }

    public function test_s13_issuing_a_draft_claims_every_asset_bumps_the_revision_and_writes_the_event(): void
    {
        $a = $this->poAsset();
        $b = $this->poAsset();
        $draft = $this->makeDraft([$a, $b]);
        $this->assertSame(1, $draft->revision);
        $this->assertNull($this->marker($a));

        $actor = $this->poUser();
        $order = $this->probe()->move($draft, PurchaseOrderStatus::Terbit, $actor);

        $this->assertSame([PurchaseOrderStatus::Terbit, 2], [$order->fresh()->status, $order->fresh()->revision]);
        $this->assertSame([$order->id, $order->id], [$this->marker($a), $this->marker($b)]);
        $this->assertSame(2, DB::table('purchase_order_items')->where('purchase_order_id', $order->id)->whereNotNull('active_asset_id')->count());

        $this->assertSame(2, PurchaseOrderStatusEvent::query()->where('purchase_order_id', $order->id)->count());
        $event = PurchaseOrderStatusEvent::query()->where('purchase_order_id', $order->id)->where('to_status', 'terbit')->sole();
        $this->assertSame([PurchaseOrderStatus::Draft, PurchaseOrderStatus::Terbit, $actor->id], [$event->from_status, $event->to_status, $event->actor_user_id]);

        $this->assertPurchaseOrderInvariant();
    }

    public function test_s13_moving_between_active_statuses_keeps_the_claims_and_leaving_clears_them(): void
    {
        $a = $this->poAsset();
        $b = $this->poAsset();
        $order = $this->makeActivePo([$a, $b], PurchaseOrderStatus::DalamPengerjaan);
        $this->assertSame([$order->id, $order->id], [$this->marker($a), $this->marker($b)]);
        $this->assertPurchaseOrderInvariant();

        // 6.11a: Selesai menuntut crosscheck lolos (data kerja vendor lewat pabrik); Ditutup lewat pintu sungguhan (Draft Konfirmasi + scan).
        $this->finishVendorWorkForTest($order);
        $order = $this->probe()->move($order, PurchaseOrderStatus::Selesai, $this->poUser());
        $this->assertSame([$order->id, $order->id], [$this->marker($a), $this->marker($b)], 'Antar status aktif klaim tidak disentuh.');
        $this->assertPurchaseOrderInvariant();

        $order = $this->closeOrderForTest($order);
        $this->assertSame([null, null], [$this->marker($a), $this->marker($b)]);
        $this->assertSame(0, DB::table('purchase_order_items')->where('purchase_order_id', $order->id)->whereNotNull('active_asset_id')->count());
        $this->assertSame(2, DB::table('purchase_order_items')->where('purchase_order_id', $order->id)->count(), 'Baris tetap ada sebagai catatan.');
        $this->assertPurchaseOrderInvariant();
    }

    public function test_s13_cancelling_an_issued_order_frees_the_assets_for_another_order_and_a_draft_cancel_touches_nothing(): void
    {
        $a = $this->poAsset();
        $b = $this->poAsset();
        $issued = $this->makeActivePo([$a, $b]);

        $cancelled = $this->probe()->move($issued, PurchaseOrderStatus::Dibatalkan, $this->poUser(), note: 'salah vendor');
        $this->assertSame(PurchaseOrderStatus::Dibatalkan, $cancelled->fresh()->status);
        $this->assertSame([null, null], [$this->marker($a), $this->marker($b)]);
        $this->assertSame('salah vendor', PurchaseOrderStatusEvent::query()->where('to_status', 'dibatalkan')->value('note'));

        // Aset yang sudah bebas boleh masuk PO lain.
        $next = $this->makeActivePo([$a]);
        $this->assertSame($next->id, $this->marker($a));

        $draftOnly = $this->makeDraft([$b]);
        $this->probe()->move($draftOnly, PurchaseOrderStatus::Dibatalkan, $this->poUser(), note: 'batal draft');
        $this->assertNull($this->marker($b));
        $this->assertPurchaseOrderInvariant();
    }

    public function test_s13_pairs_outside_the_map_are_refused_with_transition_not_allowed_and_nothing_changes(): void
    {
        $a = $this->poAsset();
        $draft = $this->makeDraft([$a]);

        foreach ([PurchaseOrderStatus::DalamPengerjaan, PurchaseOrderStatus::Selesai, PurchaseOrderStatus::Ditutup, PurchaseOrderStatus::Draft] as $to) {
            try {
                $this->probe()->move($draft, $to, $this->poUser());
                $this->fail("draft -> {$to->value} seharusnya ditolak.");
            } catch (PurchaseOrderException $e) {
                $this->assertSame(PurchaseOrderException::REASON_TRANSITION_NOT_ALLOWED, $e->reason);
            }
        }

        $issued = $this->probe()->move($draft, PurchaseOrderStatus::Terbit, $this->poUser());

        foreach ([PurchaseOrderStatus::Selesai, PurchaseOrderStatus::Ditutup, PurchaseOrderStatus::Terbit, PurchaseOrderStatus::Draft] as $to) {
            try {
                $this->probe()->move($issued, $to, $this->poUser());
                $this->fail("terbit -> {$to->value} seharusnya ditolak.");
            } catch (PurchaseOrderException $e) {
                $this->assertSame(PurchaseOrderException::REASON_TRANSITION_NOT_ALLOWED, $e->reason);
            }
        }

        $this->assertSame([PurchaseOrderStatus::Terbit, 2], [$issued->fresh()->status, $issued->fresh()->revision], 'Penolakan tidak mengubah status maupun revisi.');
        $this->assertSame(2, PurchaseOrderStatusEvent::query()->count(), 'Tidak ada event dari penolakan.');
        $this->assertPurchaseOrderInvariant();
    }

    public function test_s13_a_terminal_order_cannot_move_again(): void
    {
        $order = $this->probe()->move($this->makeDraft([$this->poAsset()]), PurchaseOrderStatus::Dibatalkan, $this->poUser(), note: 'batal');

        foreach (PurchaseOrderStatus::cases() as $to) {
            try {
                $this->probe()->move($order, $to, $this->poUser());
                $this->fail("dibatalkan -> {$to->value} seharusnya ditolak.");
            } catch (PurchaseOrderException $e) {
                $this->assertSame(PurchaseOrderException::REASON_TRANSITION_NOT_ALLOWED, $e->reason);
            }
        }
    }

    public function test_s13_an_asset_already_claimed_by_another_order_refuses_the_whole_order_without_partial_claims(): void
    {
        $a = $this->poAsset();
        $b = $this->poAsset();

        // Kedua Draft lahir sebelum klaim mana pun (Draft menolak aset yang SUDAH diklaim, D-2).
        $second = $this->makeDraft([$a, $b]);
        $first = $this->makeDraft([$b]);
        $this->probe()->move($first, PurchaseOrderStatus::Terbit, $this->poUser());

        try {
            $this->probe()->move($second, PurchaseOrderStatus::Terbit, $this->poUser());
            $this->fail('Aset b sudah diklaim PO lain.');
        } catch (PurchaseOrderException $e) {
            $this->assertSame(PurchaseOrderException::REASON_ASSET_IN_ACTIVE_PO, $e->reason);
        }

        $this->assertNull($this->marker($a), 'Aset a tidak boleh terklaim sebagian.');
        $this->assertSame($first->id, $this->marker($b));
        $this->assertSame([PurchaseOrderStatus::Draft, 1], [$second->fresh()->status, $second->fresh()->revision]);
        $this->assertSame(0, DB::table('purchase_order_items')->where('purchase_order_id', $second->id)->whereNotNull('active_asset_id')->count());
        $this->assertSame(1, PurchaseOrderStatusEvent::query()->where('purchase_order_id', $second->id)->count(), 'Hanya event pembuatan.');
        $this->assertPurchaseOrderInvariant();
    }

    public function test_s13_the_unique_index_is_the_last_layer_and_its_violation_maps_to_asset_in_active_po(): void
    {
        $a = $this->poAsset();
        $second = $this->makeDraft([$a]);
        $first = $this->makeDraft([$a]);
        $this->probe()->move($first, PurchaseOrderStatus::Terbit, $this->poUser());

        // Pemeriksaan kolom dimatikan: hanya UNIQUE `active_asset_id` yang menahan klaim kedua.
        try {
            app(PurchaseOrderLifecycleUncheckedProbe::class)->move($second, PurchaseOrderStatus::Terbit, $this->poUser());
            $this->fail('Klaim kedua seharusnya ditolak UNIQUE.');
        } catch (PurchaseOrderException $e) {
            $this->assertSame(PurchaseOrderException::REASON_ASSET_IN_ACTIVE_PO, $e->reason);
            $this->assertSame($a->asset_number, $e->assetNumber, 'Jalur cadangan UNIQUE tetap menyebut nomor aset (DA-6).');
        }

        $this->assertSame($first->id, $this->marker($a));
        $this->assertSame(PurchaseOrderStatus::Draft, $second->fresh()->status);
        $this->assertPurchaseOrderInvariant();
    }

    public function test_s13_a_marker_without_a_matching_row_claim_is_caught_by_the_precheck_not_by_the_unique_index(): void
    {
        // Keadaan tak konsisten (penanda aset terisi tanpa baris berklaim): UNIQUE tidak melihatnya, hanya pemeriksaan
        // kolom yang menolak. Tanpa pemeriksaan ini aset akan diklaim dua kali (penanda ditimpa).
        $a = $this->poAsset();
        $b = $this->poAsset();
        $foreign = $this->makeDraft([$b]);
        $draft = $this->makeDraft([$a, $b]);
        Asset::unlocking(['active_purchase_order_id'], fn () => Asset::query()->findOrFail($b->id)->forceFill(['active_purchase_order_id' => $foreign->id])->save());

        try {
            $this->probe()->move($draft, PurchaseOrderStatus::Terbit, $this->poUser());
            $this->fail('Penanda yang sudah terisi seharusnya menolak klaim.');
        } catch (PurchaseOrderException $e) {
            $this->assertSame(PurchaseOrderException::REASON_ASSET_IN_ACTIVE_PO, $e->reason);
        }

        $this->assertSame([null, $foreign->id], [$this->marker($a), $this->marker($b)]);
        $this->assertSame(0, DB::table('purchase_order_items')->where('purchase_order_id', $draft->id)->whereNotNull('active_asset_id')->count());
    }

    public function test_s13_a_stale_row_set_is_refused_as_po_changed_and_a_wrong_revision_as_stale_revision(): void
    {
        $a = $this->poAsset();
        $b = $this->poAsset();
        $c = $this->poAsset();
        $draft = $this->makeDraft([$a, $b]);
        $user = $this->poUser();

        foreach ([[$a->id], [$a->id, $b->id, $c->id], [$a->id, $c->id]] as $stale) {
            try {
                DB::transaction(fn () => $this->probe()->moveLocked($draft->id, PurchaseOrderStatus::Terbit, 1, $user, $stale));
                $this->fail('Himpunan basi seharusnya ditolak.');
            } catch (PurchaseOrderException $e) {
                $this->assertSame(PurchaseOrderException::REASON_PO_CHANGED, $e->reason);
            }
        }

        try {
            $this->probe()->move($draft, PurchaseOrderStatus::Terbit, $user, expectedRevision: 7);
            $this->fail('Revisi salah seharusnya ditolak.');
        } catch (PurchaseOrderException $e) {
            $this->assertSame(PurchaseOrderException::REASON_STALE_REVISION, $e->reason);
        }

        $this->assertSame([PurchaseOrderStatus::Draft, 1], [$draft->fresh()->status, $draft->fresh()->revision]);
        $this->assertNull($this->marker($a));
        $this->assertPurchaseOrderInvariant();
    }

    public function test_d4b_stale_item_ids_and_a_stale_mitra_are_refused_as_po_changed_without_a_claim(): void
    {
        $a = $this->poAsset();
        $b = $this->poAsset();
        $draft = $this->makeDraft([$a, $b]);
        $other = $this->makeDraft([$this->poAsset()]);
        $user = $this->poUser();
        $assetIds = PurchaseOrderRules::sortedAssetIds([$a->id, $b->id]);
        $realItems = PurchaseOrderItem::query()->where('purchase_order_id', $draft->id)->pluck('id')->all();
        $foreignItem = PurchaseOrderItem::query()->where('purchase_order_id', $other->id)->value('id');
        $otherMitra = Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'is_active' => true]);

        $stale = [
            'baris sudah terhapus' => fn () => $this->probe()->moveLocked($draft->id, PurchaseOrderStatus::Terbit, 1, $user, $assetIds, staleItemIds: [$realItems[0], '00000000-0000-7000-8000-000000000000']),
            'baris milik PO lain' => fn () => $this->probe()->moveLocked($draft->id, PurchaseOrderStatus::Terbit, 1, $user, $assetIds, staleItemIds: [$realItems[0], $foreignItem]),
            'Mitra berganti' => fn () => $this->probe()->moveLocked($draft->id, PurchaseOrderStatus::Terbit, 1, $user, $assetIds, staleMitraId: $otherMitra->id),
        ];

        foreach ($stale as $label => $call) {
            try {
                DB::transaction($call);
                $this->fail("{$label} seharusnya ditolak.");
            } catch (PurchaseOrderException $e) {
                $this->assertSame(PurchaseOrderException::REASON_PO_CHANGED, $e->reason, $label);
            }
        }

        $this->assertSame([null, null], [$this->marker($a), $this->marker($b)]);
        $this->assertSame([PurchaseOrderStatus::Draft, 1], [$draft->fresh()->status, $draft->fresh()->revision]);
        $this->assertPurchaseOrderInvariant();

        // Kontrol positif: bacaan segar lolos.
        DB::transaction(fn () => $this->probe()->moveLocked($draft->id, PurchaseOrderStatus::Terbit, 1, $user, $assetIds));
        $this->assertSame(PurchaseOrderStatus::Terbit, $draft->fresh()->status);
    }

    public function test_s13_the_core_refuses_to_run_outside_a_transaction_unless_it_is_nested_in_one(): void
    {
        // RefreshDatabase membungkus test dalam satu transaksi, jadi penjaga tingkat transaksi lolos di sini; bukti
        // penolakan tanpa transaksi ada di grup mysql (M-lifecycle).
        $draft = $this->makeDraft([$this->poAsset()]);
        $this->assertGreaterThanOrEqual(1, DB::transactionLevel());
        $this->assertInstanceOf(PurchaseOrder::class, $this->probe()->move($draft, PurchaseOrderStatus::Terbit, $this->poUser()));
    }
}
