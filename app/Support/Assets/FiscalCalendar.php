<?php

namespace App\Support\Assets;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;

/**
 * Satu rumah bagi zona waktu kalender gereja. Aplikasi berjalan di UTC,
 * sedangkan tahun buku dan "hari ini" untuk tenggat mengikuti kalender WIB
 * (ADR-0007 D-02). Jangan menulis string zona ini di tempat lain.
 */
final class FiscalCalendar
{
    public const TIMEZONE = 'Asia/Jakarta';

    /** Batas bawah tanggal yang masuk akal (eksklusif, jadi 1 Januari 2000 yang pertama); mencegah tahun 0001. */
    public const DATE_AFTER = '1999-12-31';

    /** Batas atas teknis (eksklusif, jadi 31 Desember 2099 yang terakhir); perhitungan tanggal tidak meluap. */
    public const DATE_BEFORE = '2100-01-01';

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

    /**
     * Apakah tanggal `Y-m-d` berada di rentang yang didukung (2000-01-01 sampai
     * 2099-12-31). Satu-satunya aturan rentang; {@see ChildItems\ChildItemRules}
     * memakai konstanta yang sama.
     */
    public static function isWithinSupportedRange(string $date): bool
    {
        return $date > self::DATE_AFTER && $date < self::DATE_BEFORE;
    }

    /**
     * Mengurai `Y-m-d` yang ketat (tanggal kalender nyata, tanpa limpahan seperti
     * 2026-02-30) sebagai tengah malam WIB, atau null bila bentuknya salah.
     */
    public static function parseStrictDate(string $date): ?CarbonImmutable
    {
        try {
            $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $date, self::TIMEZONE);
        } catch (InvalidFormatException) {
            return null;
        }

        return $parsed->format('Y-m-d') === $date ? $parsed : null;
    }
}
