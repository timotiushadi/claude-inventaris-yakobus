<?php

namespace Tests\Support;

use App\Models\Asset;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\WorkSession;
use App\Support\PurchaseOrders\PurchaseOrderRules;
use App\Support\WorkSessions\WorkSessionManager;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Peniru URUTAN KUNCI "Mulai vendor" (6.8, ADR-0013 butir 18) -- BUKAN penulis vendor sungguhan (belum ada sampai 6.8): aset
 * (eksklusif, terurut) -> PO (eksklusif) -> baris PO (eksklusif, kunci utama, terurut) -> sesi (eksklusif, kunci utama, PALING
 * AKHIR) -> periksa ulang -> {@see WorkSessionManager::recordFirstWork()}. Dipakai M111 untuk membuktikan Batal PO lawan tulisan
 * vendor tidak saling deadlock. MENUNGGU 6.8: ulangi bukti dengan penulis vendor sungguhan.
 */
final class VendorStartOrderProbe
{
    public function start(string $orderId, string $sessionId): void
    {
        // Id dibaca TANPA kunci di luar transaksi (seperti pintu Lifecycle).
        $itemRows = PurchaseOrderItem::query()->where('purchase_order_id', $orderId)->get(['id', 'asset_id']);
        $assetIds = PurchaseOrderRules::sortedAssetIds($itemRows->pluck('asset_id')->all());
        $itemIds = PurchaseOrderRules::sortedAssetIds($itemRows->pluck('id')->all());

        DB::transaction(function () use ($orderId, $sessionId, $assetIds, $itemIds): void {
            foreach ($assetIds as $assetId) {
                Asset::query()->lockForUpdate()->findOrFail($assetId);
            }

            PurchaseOrder::query()->lockForUpdate()->findOrFail($orderId);

            foreach ($itemIds as $itemId) {
                PurchaseOrderItem::query()->lockForUpdate()->findOrFail($itemId);
            }

            // Sesi dikunci PALING AKHIR lewat kunci utama; tulisan memeriksa ulang sesi terbuka sesudah kunci.
            $session = WorkSession::query()->lockForUpdate()->findOrFail($sessionId);

            app(WorkSessionManager::class)->recordFirstWork($session, CarbonImmutable::now('UTC'));
        }, 1);
    }
}
