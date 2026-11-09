<?php

namespace App\Support\Portal;

use App\Models\PurchaseOrder;
use App\Models\WorkSession;

/**
 * Kunjungan portal yang lolos validasi ulang (checkpoint 6.7b): sesi kerja dan PO-nya, dipasang `ValidatePortalSession`
 * sebagai atribut permintaan. Bukan `Authenticatable` dan tidak pernah dikirim ke klien apa adanya (payload berdaftar putih).
 */
final readonly class PortalVisit
{
    /** Kunci atribut permintaan. */
    public const ATTRIBUTE = 'portal.visit';

    public function __construct(public WorkSession $session, public PurchaseOrder $order) {}
}
