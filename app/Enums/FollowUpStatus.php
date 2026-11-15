<?php

namespace App\Enums;

/**
 * Status baris Daftar Tindak Lanjut (BR-45, FR-15, checkpoint 6.9a), disimpan di `follow_up_items.status` (string 20).
 * Dibuat `Terbuka` oleh pemutus usulan; `Ditutup` hanya oleh penutup di 6.10.
 */
enum FollowUpStatus: string
{
    case Terbuka = 'terbuka';
    case Ditutup = 'ditutup';
}
