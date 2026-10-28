<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Exceptions\PurchaseOrderException;
use App\Models\Asset;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderStatusEvent;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\TestCase;

/**
 * Checkpoint 6.5a, S7 -- Ubah Draft PO lewat `PUT purchase-orders/{purchaseOrder}`: `expected_revision` (G-70 butir 3),
 * hanya selama Draft ("Terbit membeku", G-195), jenis beku, penggantian baris (lama hilang, baru ada, revisi naik),
 * berkas penawaran dipertahankan atau diganti, dan atomik: kegagalan di tengah membuang semuanya.
 */
class PurchaseOrderDraftUpdateTest extends TestCase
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
    private function updateRequest(PurchaseOrder $order, array $payload, ?UploadedFile $offer = null): TestResponse
    {
        if ($offer !== null) {
            $payload['offer'] = $offer;
        }

        return $this->actingAs($this->poUser())
            ->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->put(route('purchase-orders.update', $order), $payload, ['Accept' => 'application/json']);
    }

    /**
     * @param  list<Asset>  $assets
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function updatePayload(array $assets, int $revision, array $overrides = []): array
    {
        $payload = $this->poPayload($assets, $overrides);
        unset($payload['po_type']);

        return ['expected_revision' => $revision, ...$payload];
    }

    /**
     * @return list<string>
     */
    private function assetIdsOf(PurchaseOrder $order): array
    {
        return PurchaseOrderItem::query()->where('purchase_order_id', $order->id)->pluck('asset_id')->sort()->values()->all();
    }

    public function test_s7_replacing_the_rows_removes_the_old_ones_adds_the_new_ones_and_bumps_the_revision(): void
    {
        [$a, $b, $c] = [$this->poAsset(), $this->poAsset(), $this->poAsset()];
        $order = $this->makeDraft([$a, $b]);
        $other = Partner::factory()->create(['role' => Partner::ROLE_BOTH, 'is_active' => true]);

        $response = $this->updateRequest($order, $this->updatePayload([$b, $c], 1, [
            'mitra_id' => $other->id,
            'note' => 'Diganti',
            'items' => [
                ['asset_id' => $b->id, 'unit_price' => '2500.50', 'quantity' => 2],
                ['asset_id' => $c->id, 'unit_price' => '10.00', 'quantity' => 1, 'note' => 'baru'],
            ],
        ]))->assertOk();

        $this->assertSame(['id', 'po_number', 'po_type', 'status', 'revision'], array_keys($response->json()));
        $this->assertSame(2, $response->json('revision'));
        $fresh = $order->fresh();
        $this->assertSame([PurchaseOrderStatus::Draft, 2, $other->id, 'Diganti', $order->po_number], [$fresh->status, $fresh->revision, $fresh->mitra_id, $fresh->note, $fresh->po_number]);
        $this->assertSame([$b->id, $c->id], $this->assetIdsOf($order));
        $this->assertSame('5001.00', $fresh->items()->where('asset_id', $b->id)->sole()->total_price);
        $this->assertSame('baru', $fresh->items()->where('asset_id', $c->id)->sole()->note);
        $this->assertSame(1, PurchaseOrderStatusEvent::query()->where('purchase_order_id', $order->id)->count(), 'Mengubah Draft tidak menulis event status.');
        $this->assertPurchaseOrderInvariant();
    }

    public function test_s7_a_wrong_expected_revision_conflicts_and_changes_nothing(): void
    {
        [$a, $b] = [$this->poAsset(), $this->poAsset()];
        $order = $this->makeDraft([$a]);

        $this->updateRequest($order, $this->updatePayload([$b], 5))->assertConflict()
            ->assertJsonPath('reason', PurchaseOrderException::REASON_STALE_REVISION);

        $this->assertSame([1, [$a->id]], [$order->fresh()->revision, $this->assetIdsOf($order)]);

        // Kontrol positif: revisi yang benar diterima.
        $this->updateRequest($order, $this->updatePayload([$b], 1))->assertOk();
        $this->assertSame([$b->id], $this->assetIdsOf($order));
    }

    public function test_s7_the_second_editor_with_the_old_revision_is_refused_after_the_first_saved(): void
    {
        [$a, $b, $c] = [$this->poAsset(), $this->poAsset(), $this->poAsset()];
        $order = $this->makeDraft([$a]);

        $this->updateRequest($order, $this->updatePayload([$b], 1))->assertOk();
        $this->updateRequest($order, $this->updatePayload([$c], 1))->assertConflict()->assertJsonPath('reason', PurchaseOrderException::REASON_STALE_REVISION);

        $this->assertSame([$b->id], $this->assetIdsOf($order));
    }

    public function test_s7_an_issued_order_is_frozen_and_reports_not_draft_even_with_its_own_claimed_assets(): void
    {
        [$a, $b] = [$this->poAsset(), $this->poAsset()];
        $order = $this->makeActivePo([$a]);
        $revision = $order->fresh()->revision;

        // Aset MILIK PO itu sendiri (sudah diklaim olehnya): tetap `not_draft`, bukan `asset_in_active_po`.
        $this->updateRequest($order, $this->updatePayload([$a], $revision))->assertConflict()
            ->assertJsonPath('reason', PurchaseOrderException::REASON_NOT_DRAFT);
        // Aset bebas: juga `not_draft`.
        $this->updateRequest($order, $this->updatePayload([$b], $revision))->assertConflict()
            ->assertJsonPath('reason', PurchaseOrderException::REASON_NOT_DRAFT);

        $this->assertSame([$a->id], $this->assetIdsOf($order));
        $this->assertSame(PurchaseOrderStatus::Terbit, $order->fresh()->status);
        $this->assertPurchaseOrderInvariant();
    }

    public function test_s7_not_draft_wins_over_an_asset_that_became_process_owned_after_the_order_was_issued(): void
    {
        $a = $this->poAsset();
        $order = $this->makeActivePo([$a]);
        $revision = $order->fresh()->revision;

        // Status milik proses dipasang proses resminya SESUDAH Terbit (jalur uji langsung lewat unlocking).
        $removed = $this->statusOf('DIHAPUS');
        Asset::unlocking(['master_status_id'], fn () => Asset::query()->findOrFail($a->id)->forceFill(['master_status_id' => $removed->id])->save());

        $this->updateRequest($order, $this->updatePayload([$a], $revision))->assertConflict()
            ->assertJsonPath('reason', PurchaseOrderException::REASON_NOT_DRAFT);

        $this->assertSame([$a->id], $this->assetIdsOf($order));
        $this->assertSame($revision, $order->fresh()->revision);
    }

    public function test_s7_not_draft_wins_over_a_mitra_that_was_deactivated_after_the_order_was_issued(): void
    {
        $a = $this->poAsset();
        $order = $this->makeActivePo([$a]);
        $revision = $order->fresh()->revision;

        $this->vendor->deactivate();

        $this->updateRequest($order, $this->updatePayload([$a], $revision))->assertConflict()
            ->assertJsonPath('reason', PurchaseOrderException::REASON_NOT_DRAFT);
        $this->assertSame($revision, $order->fresh()->revision);
    }

    public function test_s7_a_deactivated_mitra_is_still_refused_while_the_order_is_a_draft(): void
    {
        $a = $this->poAsset();
        $order = $this->makeDraft([$a]);
        $other = Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'is_active' => false]);

        $response = $this->updateRequest($order, $this->updatePayload([$a], 1, ['mitra_id' => $other->id]))->assertUnprocessable();
        $this->assertSame(['mitra_id'], array_keys($response->json('errors')));
        $this->assertSame(1, $order->fresh()->revision);
    }

    public function test_s7_the_type_cannot_be_sent_and_the_revision_is_required(): void
    {
        $a = $this->poAsset();
        $order = $this->makeDraft([$a]);

        $response = $this->updateRequest($order, [...$this->updatePayload([$a], 1), 'po_type' => 'insidental'])->assertUnprocessable();
        $this->assertSame(['po_type'], array_keys($response->json('errors')));

        $noRevision = $this->updatePayload([$a], 1);
        unset($noRevision['expected_revision']);
        $this->assertSame(['expected_revision'], array_keys($this->updateRequest($order, $noRevision)->assertUnprocessable()->json('errors')));

        $this->assertSame(1, $order->fresh()->revision);
    }

    public function test_s7_an_incidental_draft_keeps_its_offer_unless_replaced_and_the_old_file_goes_after_commit(): void
    {
        $a = $this->poAsset();
        $order = $this->poWriter()->create(
            $this->poPayload([$a], ['po_type' => 'insidental', 'problem_description' => 'Rusak.']),
            UploadedFile::fake()->create('lama.pdf', 50, 'application/pdf'),
            $this->poUser(),
        );
        $disk = Storage::disk(PurchaseOrderFiles::disk());
        $old = $order->offer_path;
        $this->assertTrue($disk->exists($old));

        // Tanpa berkas baru: berkas lama dipertahankan.
        $this->updateRequest($order, $this->updatePayload([$a], 1, ['problem_description' => 'Rusak berat.']))->assertOk();
        $this->assertSame([$old, 'Rusak berat.'], [$order->fresh()->offer_path, $order->fresh()->problem_description]);
        $this->assertTrue($disk->exists($old));

        // Dengan berkas baru: jalur berganti, berkas lama dibuang SESUDAH commit.
        $this->updateRequest($order, $this->updatePayload([$a], 2, ['problem_description' => 'Rusak berat.']), UploadedFile::fake()->create('baru.pdf', 60, 'application/pdf'))->assertOk();
        $new = $order->fresh()->offer_path;
        $this->assertNotSame($old, $new);
        $this->assertTrue($disk->exists($new));
        $this->assertFalse($disk->exists($old), 'Berkas lama yang diganti harus dibuang.');
        $this->assertCount(1, $disk->allFiles());

        // Insidental tanpa deskripsi ditolak; Rutin dengan berkas ditolak.
        $this->assertSame(['problem_description'], array_keys($this->updateRequest($order, $this->updatePayload([$a], 3, ['problem_description' => '']))->assertUnprocessable()->json('errors')));
        $routine = $this->makeDraft([$this->poAsset()]);
        $this->assertSame(['offer'], array_keys($this->updateRequest($routine, $this->updatePayload([$a], 1), UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'))->assertUnprocessable()->json('errors')));
    }

    public function test_s7_new_assets_are_checked_like_on_create_and_an_asset_in_another_active_order_conflicts_atomically(): void
    {
        [$a, $b, $c] = [$this->poAsset(), $this->poAsset(), $this->poAsset()];
        $order = $this->makeDraft([$a]);
        $this->makeActivePo([$c]);

        $this->updateRequest($order, $this->updatePayload([$a, $b, $c], 1))->assertConflict()
            ->assertJsonPath('reason', PurchaseOrderException::REASON_ASSET_IN_ACTIVE_PO);
        $this->assertSame([1, [$a->id]], [$order->fresh()->revision, $this->assetIdsOf($order)], 'Konflik tidak mengubah apa pun.');

        $removed = $this->poAsset(statusCode: 'DIHAPUS');
        $response = $this->updateRequest($order, $this->updatePayload([$removed], 1))->assertUnprocessable();
        $this->assertSame(['items'], array_keys($response->json('errors')));
        $this->assertSame(1, $order->fresh()->revision);
    }

    public function test_s7_a_failure_in_the_middle_restores_the_old_rows_the_revision_and_removes_the_new_file(): void
    {
        [$a, $b, $c] = [$this->poAsset(), $this->poAsset(), $this->poAsset()];
        $order = $this->poWriter()->create(
            $this->poPayload([$a], ['po_type' => 'insidental', 'problem_description' => 'Rusak.']),
            UploadedFile::fake()->create('lama.pdf', 50, 'application/pdf'),
            $this->poUser(),
        );
        $old = $order->offer_path;

        // Baris pertama baru tersisip, baris kedua gagal: baris lama sudah terhapus di dalam transaksi.
        $calls = 0;
        Event::listen('eloquent.creating: '.PurchaseOrderItem::class, function () use (&$calls): void {
            if (++$calls === 2) {
                throw new RuntimeException('Sisip baris kedua gagal.');
            }
        });

        try {
            $this->poWriter()->updateDraft(
                $order,
                $this->poPayload([$b, $c], ['po_type' => 'insidental', 'problem_description' => 'Baru.']),
                UploadedFile::fake()->create('baru.pdf', 60, 'application/pdf'),
                1,
                $this->poUser(),
            );
            $this->fail('Penulisan seharusnya gagal.');
        } catch (RuntimeException) {
            // diharapkan
        } finally {
            Event::forget('eloquent.creating: '.PurchaseOrderItem::class);
        }

        $this->assertSame([1, 'Rusak.', $old, [$a->id]], [$order->fresh()->revision, $order->fresh()->problem_description, $order->fresh()->offer_path, $this->assetIdsOf($order)]);
        $this->assertSame([$old], Storage::disk(PurchaseOrderFiles::disk())->allFiles(), 'Berkas baru dibuang, berkas lama utuh.');
        $this->assertPurchaseOrderInvariant();
    }
}
