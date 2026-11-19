<?php

namespace Tests\Support;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\PurchaseOrders\PurchaseOrderRules;

/**
 * Subkelas test untuk inti {@see PurchaseOrderLifecycle} (checkpoint 6.5a, K-3): inti `protected` dipakai test lewat
 * kelas ini (preseden subkelas anonim `AssetMover`) untuk transisi yang pintu publiknya belum ada (Dalam Pengerjaan;
 * sejak 6.11a Selesai dan Ditutup punya pintu sungguhan, `complete()` dan `close()`, dan Selesai/Ditutup lewat probe tetap melewati
 * penjaga inti: Selesai butuh crosscheck lolos, Ditutup butuh Draft Konfirmasi dan jalur scan) dan untuk keadaan yang sengaja tidak lewat pintu (himpunan baris basi). Sejak 6.6a pengait
 * `guardTransition()` ada DI INTI, jadi jalan probe ke Terbit tetap melewati validasi bisnis; Terbit lewat probe tanpa
 * berkas ber-TTD kecuali `$signedPath` diberikan. Satu-satunya jalan membuat PO aktif di test larangan: klaimnya
 * sungguhan (kolom baris dan penanda aset), bukan `statusOnlyForMapTests()`.
 */
class PurchaseOrderLifecycleProbe extends PurchaseOrderLifecycle
{
    public function move(PurchaseOrder $order, PurchaseOrderStatus $to, User $by, ?int $expectedRevision = null, ?string $note = null, ?string $documentPath = null): PurchaseOrder
    {
        return $this->transition($order, $to, $expectedRevision ?? $order->revision, $by, $note, null, $documentPath);
    }

    /**
     * Inti terkunci dengan himpunan aset yang diberikan pemanggil (uji `po_changed` dan jalur tanpa baca di luar).
     * Id baris PO dan `mitra_id` dibaca dari database apa adanya kecuali diberikan (bacaan basi buatan test). AWAS:
     * bacaan `pluck`/`value` ini, bila dipanggil di dalam transaksi pemanggil, membentuk snapshot SEBELUM kunci aset
     * (G-235); test MySQL M91-M93 WAJIB memanggil pintu `issue()` TANPA transaksi luar, bukan method ini.
     *
     * @param  list<string>  $assetIds
     * @param  list<string>|null  $staleItemIds  id baris PO basi; null = dibaca dari database
     */
    public function moveLocked(string $orderId, PurchaseOrderStatus $to, int $expectedRevision, User $by, array $assetIds, ?string $note = null, ?array $staleItemIds = null, ?string $staleMitraId = null): PurchaseOrder
    {
        $itemIds = $staleItemIds ?? PurchaseOrderRules::sortedAssetIds(PurchaseOrderItem::query()->where('purchase_order_id', $orderId)->pluck('id')->all());
        $mitraId = $staleMitraId ?? PurchaseOrder::query()->whereKey($orderId)->value('mitra_id');

        return $this->transitionLocked($orderId, $to, $expectedRevision, $by, $note, null, $assetIds, $itemIds, is_string($mitraId) ? $mitraId : null);
    }
}
