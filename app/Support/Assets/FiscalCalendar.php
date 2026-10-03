<?php

namespace App\Support\Assets;

use Carbon\CarbonImmutable;

/**
 * Satu rumah bagi zona waktu kalender gereja. Aplikasi berjalan di UTC,
 * sedangkan tahun buku dan "hari ini" untuk tenggat mengikuti kalender WIB
 * (ADR-0007 D-02). Jangan menulis string zona ini di tempat lain.
 */
final class FiscalCalendar
{
    public const TIMEZONE = 'Asia/Jakarta';

    /**
     * Saat ini menurut kalender WIB.
     */
    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE);
    }

    /**
     * Tanggal murni `Y-m-d` sebagai tengah malam WIB.
     */
    public static function parseDate(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, self::TIMEZONE);
    }

    /**
     * Hari ini menurut kalender WIB (tanggal murni, jam 00:00 WIB).
     */
    public static function today(): CarbonImmutable
    {
        return self::now()->startOfDay();
    }
}
