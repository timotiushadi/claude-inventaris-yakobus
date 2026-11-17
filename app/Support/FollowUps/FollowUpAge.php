<?php

namespace App\Support\FollowUps;

use App\Enums\FollowUpStatus;
use App\Models\FollowUpItem;
use App\Support\Assets\FiscalCalendar;
use Carbon\CarbonImmutable;

/**
 * SATU-SATUNYA penghitung umur Tindak Lanjut terbuka (DA-6.10-11, checkpoint 6.10a): selisih hari KALENDER WIB antara tanggal masuk
 * (`created_at` dibaca sebagai waktu WIB) dan "hari ini" WIB. "Hari ini" dibekukan SEKALI per permintaan oleh pemanggil dan diteruskan;
 * kelas ini tidak membaca jam sendiri. Baris yang sudah ditutup tidak punya umur (null). Klien tidak pernah menghitung umur.
 */
final class FollowUpAge
{
    public static function days(FollowUpItem $item, CarbonImmutable $todayWib): ?int
    {
        if ($item->status !== FollowUpStatus::Terbuka) {
            return null;
        }

        $entered = CarbonImmutable::instance($item->created_at)->setTimezone(FiscalCalendar::TIMEZONE)->startOfDay();
        $today = $todayWib->setTimezone(FiscalCalendar::TIMEZONE)->startOfDay();

        return max(0, (int) $entered->diffInDays($today, false));
    }
}
