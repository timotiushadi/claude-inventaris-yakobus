<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Exceptions\PurchaseOrderException;
use App\Models\Asset;
use App\Models\Partner;
use App\Models\PoNumberCounter;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderStatusEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\PurchaseOrders\PurchaseOrderRules;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\TestCase;

/**
 * Checkpoint 6.5a, S5 dan S6 -- Buat Draft PO lewat `POST purchase-orders` dan {@see PurchaseOrderWriter}: kunci galat
 * PERSIS per kasus (Mitra, aset tenant lain tanpa bocor, id ganda, 101 baris, aset milik proses, aset sudah diklaim,
 * Insidental tanpa deskripsi atau berkas, harga, jumlah), uang dalam sen (tanpa float), nomor, event pertama, dan
 * pembersihan berkas serta penghitung saat Draft gagal sesudah nomor terbit.
 */
class PurchaseOrderDraftCreateTest extends TestCase
{
    use BuildsPurchaseOrders, RefreshDatabase;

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
     * @param  array<string, mixed>  $payload
     */
    private function submit(array $payload, ?UploadedFile $offer = null, ?User $user = null): TestResponse
    {
        if ($offer !== null) {
            $payload['offer'] = $offer;
        }

        return $this->actingAs($user ?? $this->poUser())
            ->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->post(route('purchase-orders.store'), $payload, ['Accept' => 'application/json']);
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->create('penawaran.pdf', 100, 'application/pdf');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidShapes(): array
    {
        return [
            'harga bertitik koma' => ['price_comma'],
            'jumlah nol' => ['quantity_zero'],
            'id aset ganda' => ['duplicate_asset'],
            '101 baris' => ['too_many_rows'],
            'Insidental tanpa deskripsi' => ['insidental_no_problem'],
            'Insidental tanpa berkas' => ['insidental_no_offer'],
            'Rutin dengan berkas' => ['routine_with_offer'],
        ];
    }

    #[DataProvider('invalidShapes')]
    public function test_s5_each_malformed_input_is_refused_with_exactly_its_own_error_key(string $case): void
    {
        $asset = $this->poAsset();
        $payload = $this->poPayload([$asset]);
        $offer = null;
        $expected = [];

        switch ($case) {
            case 'price_comma':
                $payload['items'][0]['unit_price'] = '1,5';
                $expected = ['items.0.unit_price'];
                break;
            case 'quantity_zero':
                $payload['items'][0]['quantity'] = 0;
                $expected = ['items.0.quantity'];
                break;
            case 'duplicate_asset':
                $payload['items'][] = $payload['items'][0];
                $expected = ['items.0.asset_id', 'items.1.asset_id'];
                break;
            case 'too_many_rows':
                $payload['items'] = array_map(fn (): array => ['asset_id' => (string) Str::uuid7(), 'unit_price' => '1.00', 'quantity' => 1], range(1, 101));
                $expected = ['items'];
                break;
            case 'insidental_no_problem':
                $payload['po_type'] = 'insidental';
                $offer = $this->pdf();
                $expected = ['problem_description'];
                break;
            case 'insidental_no_offer':
                $payload['po_type'] = 'insidental';
                $payload['problem_description'] = 'Pompa rusak.';
                $expected = ['offer'];
                break;
            case 'routine_with_offer':
                $offer = $this->pdf();
                $expected = ['offer'];
                break;
        }

        $response = $this->submit($payload, $offer)->assertUnprocessable();

        $this->assertEqualsCanonicalizing($expected, array_keys($response->json('errors')), $case);
        $this->assertSame(0, PurchaseOrder::query()->count());
        $this->assertSame(0, PoNumberCounter::query()->count(), 'Isian salah ditolak sebelum nomor atau penghitung disentuh.');
        $this->assertSame([], Storage::disk(PurchaseOrderFiles::disk())->allFiles(), 'Berkas ditolak tidak boleh tersimpan.');
    }

    public function test_s5_a_mitra_that_is_not_a_usable_vendor_is_refused_on_the_mitra_key(): void
    {
        $asset = $this->poAsset();
        $supplier = Partner::factory()->create(['role' => Partner::ROLE_SUPPLIER, 'is_active' => true]);
        $inactive = Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'is_active' => false]);
        $discarded = Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'is_active' => true]);
        $discarded->discard();
        $both = Partner::factory()->create(['role' => Partner::ROLE_BOTH, 'is_active' => true]);

        foreach ([$supplier->id, $inactive->id, $discarded->id, (string) Str::uuid7()] as $mitraId) {
            $response = $this->submit($this->poPayload([$asset], ['mitra_id' => $mitraId]))->assertUnprocessable();
            $this->assertSame(['mitra_id'], array_keys($response->json('errors')));
            $this->assertSame(PurchaseOrderException::messageFor(PurchaseOrderException::REASON_MITRA_UNAVAILABLE), $response->json('errors.mitra_id.0'));
        }

        $this->assertSame(0, PurchaseOrder::query()->count());

        // Kontrol positif: peran Keduanya sah.
        $this->submit($this->poPayload([$asset], ['mitra_id' => $both->id]))->assertCreated();
    }

    public function test_s5_an_asset_of_another_tenant_or_a_missing_one_gives_the_same_answer_and_leaks_nothing(): void
    {
        $mine = $this->poAsset();
        $foreign = $this->poAsset($this->other);
        $payloadOf = fn (string $assetId): array => $this->poPayload([$mine], ['items' => [
            ['asset_id' => $mine->id, 'unit_price' => '1.00', 'quantity' => 1],
            ['asset_id' => $assetId, 'unit_price' => '1.00', 'quantity' => 1],
        ]]);

        $foreignResponse = $this->submit($payloadOf($foreign->id))->assertUnprocessable();
        $missingResponse = $this->submit($payloadOf((string) Str::uuid7()))->assertUnprocessable();

        $this->assertSame(['items'], array_keys($foreignResponse->json('errors')));
        $this->assertSame($missingResponse->json('errors'), $foreignResponse->json('errors'), 'Tenant lain dan tidak ada harus tak dapat dibedakan.');
        $this->assertStringNotContainsString($foreign->asset_number, $foreignResponse->getContent());
        $this->assertStringNotContainsString($foreign->id, $foreignResponse->getContent());
        $this->assertSame(0, PurchaseOrder::query()->count());
    }

    public function test_s5_an_asset_held_by_a_process_status_is_refused_and_an_asset_already_in_an_active_order_conflicts(): void
    {
        $removed = $this->poAsset(statusCode: 'DIHAPUS');
        $response = $this->submit($this->poPayload([$removed]))->assertUnprocessable();
        $this->assertSame(['items'], array_keys($response->json('errors')));
        $this->assertSame(PurchaseOrderException::messageFor(PurchaseOrderException::REASON_ASSET_LOCKED), $response->json('errors.items.0'));

        $claimed = $this->poAsset();
        $this->makeActivePo([$claimed]);
        $before = PurchaseOrder::query()->count();

        $this->submit($this->poPayload([$claimed]))->assertConflict()
            ->assertJsonPath('reason', PurchaseOrderException::REASON_ASSET_IN_ACTIVE_PO);
        $this->assertSame($before, PurchaseOrder::query()->count());

        // Aset sedang dipinjam atau berstatus kustom boleh masuk Draft (D-2): kontrol positif.
        $loaned = $this->poAsset(overrides: ['is_on_loan' => true]);
        $this->submit($this->poPayload([$loaned]))->assertCreated();
        $this->assertPurchaseOrderInvariant();
    }

    public function test_s5_a_valid_routine_draft_is_created_with_number_items_event_and_no_claims(): void
    {
        $a = $this->poAsset();
        $b = $this->poAsset();
        $user = $this->poUser();

        $response = $this->submit($this->poPayload([$a, $b], ['note' => '  Servis tahunan  ']), user: $user)->assertCreated();

        $this->assertSame(['id', 'po_number', 'po_type', 'status', 'revision'], array_keys($response->json()));
        $this->assertSame('SY/PO/R/0001/2026', $response->json('po_number'));
        $this->assertSame(['rutin', 'draft', 1], [$response->json('po_type'), $response->json('status'), $response->json('revision')]);

        $order = PurchaseOrder::query()->sole();
        $this->assertSame([$this->tenant->id, $this->vendor->id, 'Servis tahunan', null, 2026, 1], [$order->tenant_id, $order->mitra_id, $order->note, $order->offer_path, $order->number_year, $order->number_sequence]);
        $this->assertSame($user->id, $order->created_by);
        $this->assertSame(2, $order->items()->count());
        $this->assertSame(0, $order->items()->whereNotNull('active_asset_id')->count(), 'Draft tidak mengklaim aset.');
        $this->assertNull(DB::table('assets')->where('id', $a->id)->value('active_purchase_order_id'));

        $event = PurchaseOrderStatusEvent::query()->sole();
        $this->assertSame([null, PurchaseOrderStatus::Draft, $user->id, $order->id], [$event->from_status, $event->to_status, $event->actor_user_id, $event->purchase_order_id]);
        $this->assertSame(1, PoNumberCounter::query()->sole()->last_number);
        $this->assertPurchaseOrderInvariant();
    }

    public function test_s5_an_incidental_draft_stores_the_offer_on_the_private_disk_and_numbers_separately(): void
    {
        $this->submit($this->poPayload([$this->poAsset()]))->assertCreated();

        $response = $this->submit(
            $this->poPayload([$this->poAsset()], ['po_type' => 'insidental', 'problem_description' => 'Genset mati.']),
            $this->pdf(),
        )->assertCreated();

        $this->assertSame('SY/PO/I/0001/2026', $response->json('po_number'));
        $order = PurchaseOrder::query()->where('po_type', 'insidental')->sole();
        $this->assertSame('Genset mati.', $order->problem_description);
        $this->assertTrue(PurchaseOrderFiles::belongsToTenant($order->offer_path, $this->tenant->id));
        $this->assertTrue(Storage::disk(PurchaseOrderFiles::disk())->exists($order->offer_path));
        $this->assertArrayNotHasKey('offer_path', $response->json(), 'Jalur berkas tidak ikut jawaban.');
        $this->assertFalse(Storage::disk('public')->exists($order->offer_path), 'Berkas tidak boleh berada di disk publik.');
    }

    public function test_s6_the_line_total_is_computed_in_cents_without_floats(): void
    {
        $a = $this->poAsset();
        $b = $this->poAsset();

        $this->submit($this->poPayload([$a, $b], ['items' => [
            ['asset_id' => $a->id, 'unit_price' => '1500000.50', 'quantity' => 3],
            ['asset_id' => $b->id, 'unit_price' => '0.10', 'quantity' => 7, 'note' => 'sepuluh sen'],
        ]]))->assertCreated();

        $rows = PurchaseOrderItem::query()->get()->keyBy('asset_id');
        $this->assertSame('4500001.50', $rows[$a->id]->total_price);
        $this->assertSame('1500000.50', $rows[$a->id]->unit_price);
        $this->assertSame('0.70', $rows[$b->id]->total_price);
        $this->assertSame('sepuluh sen', $rows[$b->id]->note);
        $this->assertSame(3, (int) $rows[$a->id]->quantity);
    }

    public function test_s6_the_money_helpers_never_pass_through_a_float(): void
    {
        // CATATAN: rencana menulis 4501501.50 untuk 1500000.50 x 3; hasil yang benar 4500001.50.
        foreach ([['1500000.50', 3, '4500001.50'], ['0.10', 7, '0.70'], ['19.99', 3, '59.97'], ['999999999999.99', 9999, '9998999999999900.01'], ['0', 5, '0.00'], ['12', 2, '24.00']] as [$price, $qty, $total]) {
            $this->assertSame($total, PurchaseOrderRules::lineTotal($price, $qty), "{$price} x {$qty}");
        }

        $this->assertSame(150000050, PurchaseOrderRules::cents('1500000.50'));
        $this->assertSame(5, PurchaseOrderRules::cents('0.05'));
        $this->assertSame('0.05', PurchaseOrderRules::fromCents(5));
    }

    public function test_review_a_draft_that_fails_after_the_number_was_issued_leaves_the_counter_the_rows_and_the_file_untouched(): void
    {
        $asset = $this->poAsset();
        $this->poWriter()->create($this->poPayload([$this->poAsset()]), null, $this->poUser());
        $this->assertSame(1, PoNumberCounter::query()->sole()->last_number);

        // Gagal SESUDAH penghitung naik, PO, dan baris tersimpan: event pertama dibuat gagal.
        Event::listen('eloquent.creating: '.PurchaseOrderStatusEvent::class, function (): void {
            throw new RuntimeException('Event gagal ditulis.');
        });

        try {
            $this->poWriter()->create($this->poPayload([$asset], ['po_type' => 'insidental', 'problem_description' => 'Rusak.']), $this->pdf(), $this->poUser());
            $this->fail('Penulisan seharusnya gagal.');
        } catch (RuntimeException $e) {
            $this->assertSame('Event gagal ditulis.', $e->getMessage());
        } finally {
            Event::forget('eloquent.creating: '.PurchaseOrderStatusEvent::class);
        }

        $this->assertSame(1, PurchaseOrder::query()->count(), 'Rollback membuang PO dan barisnya.');
        $this->assertSame(1, DB::table('purchase_order_items')->count());
        $this->assertSame(1, PoNumberCounter::query()->where('po_type', 'rutin')->sole()->last_number);
        $this->assertSame(0, (int) PoNumberCounter::query()->where('po_type', 'insidental')->value('last_number'), 'Penghitung Insidental kembali ke 0 (barisnya sudah disiapkan di luar transaksi).');
        $this->assertSame([], Storage::disk(PurchaseOrderFiles::disk())->allFiles(), 'Berkas penawaran dibuang bila penulisan gagal.');

        $ok = $this->poWriter()->create($this->poPayload([$asset], ['po_type' => 'insidental', 'problem_description' => 'Rusak.']), $this->pdf(), $this->poUser());
        $this->assertSame('SY/PO/I/0001/2026', $ok->po_number, 'Nomor yang gugur diterbitkan ulang.');
    }

    public function test_review_the_writer_rejects_input_the_form_request_would_have_caught(): void
    {
        $asset = $this->poAsset();

        foreach ([
            ['items' => []],
            ['items' => [['asset_id' => $asset->id, 'unit_price' => '1,5', 'quantity' => 1]]],
            ['items' => [['asset_id' => $asset->id, 'unit_price' => '1.00', 'quantity' => 0]]],
            ['items' => [['asset_id' => $asset->id, 'unit_price' => '1.00', 'quantity' => 1], ['asset_id' => strtoupper($asset->id), 'unit_price' => '1.00', 'quantity' => 1]]],
            ['po_type' => 'insidental'],
            ['po_type' => 'tidak-ada'],
        ] as $label => $override) {
            try {
                $this->poWriter()->create($this->poPayload([$asset], $override), null, $this->poUser());
                $this->fail("Kasus {$label} seharusnya ditolak.");
            } catch (PurchaseOrderException $e) {
                $this->assertSame(PurchaseOrderException::REASON_INVALID_INPUT, $e->reason, "Kasus {$label}");
            }
        }

        $this->assertSame(0, PurchaseOrder::query()->count());
        $this->assertInstanceOf(Tenant::class, $this->tenant);
        $this->assertInstanceOf(Asset::class, $asset);
    }
}
