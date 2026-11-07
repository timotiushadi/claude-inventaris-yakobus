<?php

namespace App\Enums;

/**
 * Keadaan Sesi Kerja Vendor yang DIHITUNG saat dibaca (ADR-0013 butir 5, G-199), bukan disimpan. Satu-satunya
 * penilai per baris: `WorkSessionTiming::evaluate()`; per kueri: `WorkSessionBuilder::open()` / `expired()`.
 *
 *  - Open: terbuka, sisa lebih dari 7 hari;
 *  - Expiring: terbuka, sisa 1 sampai 7 hari (peringatan H-7);
 *  - Expired: belum ditutup tetapi sudah lewat batas 60 hari (penutupan `otomatis` belum ditulis);
 *  - Closed: `closed_at` terisi (alasan di `closed_reason`).
 */
enum WorkSessionState: string
{
    case Open = 'open';
    case Expiring = 'expiring';
    case Expired = 'expired';
    case Closed = 'closed';
}
