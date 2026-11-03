<?php

namespace Tests\Support;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;

/**
 * Subkelas test untuk inti {@see PurchaseOrderLifecycle} (checkpoint 6.5a, K-3): pintu publik `issue`/`cancel` baru
 * lahir di 6.6, jadi test memanggil inti `protected` lewat kelas ini (preseden subkelas anonim `AssetMover`). Satu-satunya
 * jalan membuat PO aktif di test larangan: klaimnya sungguhan (kolom baris dan penanda aset), bukan `statusOnlyForMapTests()`.
 */
class PurchaseOrderLifecycleProbe extends PurchaseOrderLifecycle
{
    public function move(PurchaseOrder $order, PurchaseOrderStatus $to, User $by, ?int $expectedRevision = null, ?string $note = null): PurchaseOrder
    {
        return $this->transition($order, $to, $expectedRevision ?? $order->revision, $by, $note);
    }

    /**
     * Inti terkunci dengan himpunan aset yang diberikan pemanggil (uji `po_changed` dan jalur tanpa baca di luar).
     *
     * @param  list<string>  $assetIds
     */
    public function moveLocked(string $orderId, PurchaseOrderStatus $to, int $expectedRevision, User $by, array $assetIds, ?string $note = null): PurchaseOrder
    {
        return $this->transitionLocked($orderId, $to, $expectedRevision, $by, $note, null, $assetIds);
    }
}
