<?php

namespace App\Enums;

/**
 * Asal penolakan OTOMATIS usulan status vendor (checkpoint 6.9b-1, keputusan pemilik 15-16 November 2026), disimpan di
 * `vendor_status_proposals.auto_rejection` (string 20; NULL = bukan penolakan otomatis). Hanya terisi bersama
 * `decision = ditolak`. `PoDitutup` disiapkan sekarang dan baru dipakai checkpoint 6.11 (PO Ditutup).
 */
enum VendorProposalAutoRejection: string
{
    case PoDibatalkan = 'po_dibatalkan';
    case PoDitutup = 'po_ditutup';
}
