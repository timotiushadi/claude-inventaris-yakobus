<?php

namespace App\Enums;

use App\Support\Maintenance\MaintenanceDueTiming;

/**
 * Keadaan jatuh tempo sebuah Jadwal Pemeliharaan Aset pada hari ini (WIB), checkpoint 6.4a
 * (G-204, K-1 sampai K-3). Tidak disimpan dan tidak ada penjadwal; dihitung saat dibaca oleh
 * {@see MaintenanceDueTiming} (per baris) dan scope `AssetMaintenanceScheduleBuilder` (per kueri).
 *
 * - `Overdue`: jadwal aktif, tenggat SEBELUM hari ini.
 * - `Due`: tenggat TEPAT hari ini (belum terlambat).
 * - `Upcoming`: tenggat sesudah hari ini sampai hari terakhir bulan WIB berjalan.
 * - `Later`: tenggat di bulan berikutnya atau sesudahnya.
 * - `None`: tidak ada jadwal, jadwal nonaktif, tenggat kosong, atau aset berstatus milik proses.
 */
enum MaintenanceDueState: string
{
    case Overdue = 'overdue';
    case Due = 'due';
    case Upcoming = 'upcoming';
    case Later = 'later';
    case None = 'none';
}
