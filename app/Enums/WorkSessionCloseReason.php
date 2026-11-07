<?php

namespace App\Enums;

/**
 * Penyebab penutupan Sesi Kerja Vendor (ADR-0013 butir 6, G-199, G-200), tersimpan di `work_sessions.closed_reason`.
 * `Dikirim` baru ditulis 6.8 (tombol Kirim Hasil Sesi); 6.7a hanya menyediakannya sebagai nilai sah.
 */
enum WorkSessionCloseReason: string
{
    case Petugas = 'petugas';
    case Otomatis = 'otomatis';
    case PoDibatalkan = 'po_dibatalkan';
    case Dikirim = 'dikirim';
}
