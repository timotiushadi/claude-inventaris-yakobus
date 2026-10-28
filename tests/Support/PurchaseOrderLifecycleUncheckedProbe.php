<?php

namespace Tests\Support;

use App\Models\PurchaseOrder;

/**
 * Probe yang MEMATIKAN pemeriksaan kolom penanda aset (M87, checkpoint 6.5a): membuktikan bahwa UNIQUE
 * `poi_active_asset_unique` benar-benar lapis terakhir dan galatnya dipetakan ke `asset_in_active_po` lewat PESAN ASLI
 * database (MySQL maupun SQLite), bukan hanya lewat pemeriksaan kolom.
 */
class PurchaseOrderLifecycleUncheckedProbe extends PurchaseOrderLifecycleProbe
{
    protected function assertClaimable(PurchaseOrder $order, array $assets): void
    {
        // sengaja kosong
    }
}
