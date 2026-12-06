<?php

namespace App\Support\DemoData;

use Carbon\CarbonImmutable;

/**
 * Keadaan satu jalan `demo:seed` yang dibagi seluruh tahap: "hari ini" menurut kalender WIB, DIBEKUKAN SEKALI
 * saat jalan dimulai (G-360 Q10). Semua tanggal bisnis data contoh dihitung dari sini; tanggal tidak pernah
 * dihitung ulang di tengah jalan, jadi jalan yang melewati tengah malam tidak memecah bulan atau hari.
 *
 * Hanya tanggal bisnis yang dapat mundur: cap waktu sistem (`created_at`) tidak dapat dipalsukan lewat
 * penulis resmi dan memang tidak dipalsukan.
 */
final class DemoRun
{
    public function __construct(public readonly CarbonImmutable $today) {}

    /**
     * Tanggal `Y-m-d` berselisih `$days` hari dari hari ini WIB (negatif = lalu).
     */
    public function date(int $days): string
    {
        return $this->today->addDays($days)->format('Y-m-d');
    }

    /**
     * Tanggal jatuh tempo "bulan ini": hari ini + `$daysAhead`, paling lambat hari terakhir bulan WIB berjalan.
     * Selalu tidak sebelum hari ini (bukan terlambat) dan di bulan yang sama dengan hari ini, juga pada hari
     * terakhir bulan. Dibandingkan sebagai string `Y-m-d` (bukan cast tanggal). Katalog memakai
     * {@see DemoCatalog::THIS_MONTH_DAYS_AHEAD}.
     */
    public function dateWithinMonth(int $daysAhead): string
    {
        return min($this->date($daysAhead), $this->today->endOfMonth()->format('Y-m-d'));
    }
}
