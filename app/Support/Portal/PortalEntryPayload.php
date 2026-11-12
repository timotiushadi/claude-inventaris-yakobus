<?php

namespace App\Support\Portal;

use App\Models\Partner;

/**
 * Payload SCR-H01 berdaftar putih (ADR-0013 butir 14): HANYA nama Mitra, nomor PO, dan `can_enter`. Tanpa nama/kode tenant, id apa pun,
 * sidik, SPK, atau pelaku. Satu-satunya pembangun prop halaman `portal/entry`.
 */
final class PortalEntryPayload
{
    /**
     * @return array{mitra_name: string, po_number: string, can_enter: bool}
     */
    public static function for(PortalVisit $visit): array
    {
        $name = Partner::query()->withTrashed()->whereKey($visit->order->mitra_id)->value('name');

        return [
            'mitra_name' => is_string($name) ? $name : '',
            'po_number' => $visit->order->po_number,
            // Kunjungan yang tiba di sini sudah lolos validasi sesi, jadi masuk ke daftar pekerjaan selalu boleh (6.8b).
            'can_enter' => true,
        ];
    }
}
