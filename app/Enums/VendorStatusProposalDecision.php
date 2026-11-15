<?php

namespace App\Enums;

/**
 * Keputusan atas usulan status vendor (ADR-0013 butir 14-19, BR-43, checkpoint 6.9a), disimpan di
 * `vendor_status_proposals.decision` (string 20). Hanya `Menunggu` -> `Disetujui` | `Ditolak`, sekali; keadaan akhir tidak
 * berubah lagi.
 */
enum VendorStatusProposalDecision: string
{
    case Menunggu = 'menunggu';
    case Disetujui = 'disetujui';
    case Ditolak = 'ditolak';

    public function isFinal(): bool
    {
        return $this !== self::Menunggu;
    }
}
