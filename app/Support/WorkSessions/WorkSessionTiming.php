<?php

namespace App\Support\WorkSessions;

use App\Enums\WorkSessionState;
use App\Models\Builders\WorkSessionBuilder;
use App\Models\WorkSession;
use App\Support\Assets\FiscalCalendar;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * SATU-SATUNYA penilai batas waktu Sesi Kerja Vendor per baris (ADR-0013 butir 5, G-199, DA-13-3, checkpoint 6.7a).
 * Fungsi murni, tanpa database. Kembarannya di sisi kueri: {@see WorkSessionBuilder::open()} dan `expired()`; kesepakatan
 * keduanya diuji (W6). JANGAN menulis rumus ketiga (di payload, controller, middleware, atau klien).
 *
 * Aturan (kalender WIB, hanya tanggal): jangkar D = tanggal WIB dari `first_work_at`, atau dari `created_at` bila belum
 * ada pengerjaan. Batas = D + 60 hari, berlaku mulai 00:00 WIB. Sesi HABIS bila hari ini >= D + 60 (perbandingan STRING
 * `Y-m-d`, bukan cast date). `Expiring` bila sisa 1 sampai 7 hari. `closed_at` terisi = `Closed`, apa pun jam dan tanggalnya.
 * Aktivitas tidak memulai ulang hitungan.
 */
final class WorkSessionTiming
{
    /** Umur sesi dalam hari kalender WIB sejak jangkar (G-199). */
    public const LIFETIME_DAYS = 60;

    /** Peringatan H-7: sisa hari paling banyak yang disebut `Expiring`. */
    public const WARNING_DAYS = 7;

    public static function evaluate(WorkSession $session, CarbonInterface $now): WorkSessionTimingResult
    {
        $usesFirstWork = $session->first_work_at !== null;
        $anchorDate = self::anchorDate($session);
        $deadline = self::utcMidnight($anchorDate)->addDays(self::LIFETIME_DAYS);
        $today = self::utcMidnight(self::wibDate($now));
        $remaining = (int) $today->diffInDays($deadline, false);
        $anchor = $usesFirstWork ? 'first_work' : 'opened';
        $age = max(0, (int) self::utcMidnight($anchorDate)->diffInDays($today, false));

        if ($session->closed_at !== null) {
            return new WorkSessionTimingResult(WorkSessionState::Closed, $deadline->format('Y-m-d'), null, $age, $anchor);
        }

        // Perbandingan STRING Y-m-d (pola LoanTiming): habis bila hari ini >= batas.
        if ($today->format('Y-m-d') >= $deadline->format('Y-m-d')) {
            return new WorkSessionTimingResult(WorkSessionState::Expired, $deadline->format('Y-m-d'), 0, $age, $anchor);
        }

        $state = $remaining <= self::WARNING_DAYS ? WorkSessionState::Expiring : WorkSessionState::Open;

        return new WorkSessionTimingResult($state, $deadline->format('Y-m-d'), $remaining, $age, $anchor);
    }

    /**
     * Saat batas dimulai (00:00 WIB tanggal D + 60) sebagai instan UTC. Dipakai penutup `otomatis` untuk `closed_at`.
     */
    public static function deadlineInstant(WorkSession $session): CarbonImmutable
    {
        return FiscalCalendar::parseDate(self::anchorDate($session))->addDays(self::LIFETIME_DAYS)->utc();
    }

    /**
     * Tanggal WIB jangkar (`first_work_at`, atau `created_at` bila belum ada pengerjaan). Satu-satunya sumber jangkar:
     * dipakai {@see self::evaluate()} dan {@see self::deadlineInstant()}.
     */
    private static function anchorDate(WorkSession $session): string
    {
        return self::wibDate($session->first_work_at ?? $session->created_at);
    }

    /**
     * Instan UTC paling awal jangkar yang masih terbuka pada `$now`: awal hari WIB (hari ini - 59). Jangkar sebelum
     * instan ini sudah habis. Satu-satunya rumus batas untuk kueri ({@see WorkSessionBuilder}).
     */
    public static function oldestOpenAnchor(CarbonInterface $now): CarbonImmutable
    {
        return FiscalCalendar::parseDate(self::wibDate($now))->subDays(self::LIFETIME_DAYS - 1)->utc();
    }

    private static function wibDate(CarbonInterface $moment): string
    {
        return CarbonImmutable::instance($moment)->setTimezone(FiscalCalendar::TIMEZONE)->format('Y-m-d');
    }

    private static function utcMidnight(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, 'UTC');
    }
}
