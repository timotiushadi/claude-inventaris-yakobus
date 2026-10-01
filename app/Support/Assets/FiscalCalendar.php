<?php

namespace App\Support\Assets;

/**
 * Satu rumah bagi zona waktu kalender gereja. Aplikasi berjalan di UTC,
 * sedangkan tahun buku dan "hari ini" untuk tenggat mengikuti kalender WIB
 * (ADR-0007 D-02). Jangan menulis string zona ini di tempat lain.
 */
final class FiscalCalendar
{
    public const TIMEZONE = 'Asia/Jakarta';
}
