<?php

namespace App\Enums;

use App\Models\VendorWorkItem;

/**
 * Keadaan pekerjaan vendor atas satu aset PO (ADR-0013 butir 14-19, checkpoint 6.8b): belum dimulai (tanpa baris kerja), berjalan
 * (baris kerja belum selesai), atau selesai. SATU sumber keadaan untuk daftar H02, hasil pindai H03, dan layar H04; klien hanya
 * menampilkan nilai ini.
 */
enum VendorWorkState: string
{
    case NotStarted = 'not_started';
    case InProgress = 'in_progress';
    case Finished = 'finished';

    public static function of(?VendorWorkItem $item): self
    {
        if ($item === null) {
            return self::NotStarted;
        }

        return $item->finished_at === null ? self::InProgress : self::Finished;
    }
}
