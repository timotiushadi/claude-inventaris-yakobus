<?php

namespace Tests\Support;

use App\Enums\PurchaseOrderStatus;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\User;

/**
 * Probe yang MELEPAS pengait `guardTransition()` (checkpoint 6.6a): menghasilkan keadaan yang tidak lagi bisa dicapai
 * lewat pintu resmi (PO aktif yang mengklaim aset yang SUDAH dipinjam atau punya hibah Diajukan, karena Terbit menolaknya),
 * untuk test yang membuktikan perilaku penulis LAIN pada keadaan itu (pengembalian selalu boleh, BA final ditolak). Jangan
 * dipakai di test Terbit/Batal itu sendiri.
 */
class PurchaseOrderLifecycleUnguardedProbe extends PurchaseOrderLifecycleProbe
{
    protected function guardTransition(PurchaseOrder $order, PurchaseOrderStatus $to, array $assets, array $statuses, ?Partner $mitra, User $by): void
    {
        // sengaja kosong
    }
}
