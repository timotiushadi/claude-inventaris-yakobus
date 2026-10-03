<?php

namespace App\Enums;

/**
 * Pola interval Tipe A (BR-35): setiap N hari/minggu/bulan/tahun, tanggal
 * tetap tiap bulan, tanggal tetap tiap tahun, atau sekali saja. Rumus hitungnya
 * ada di `DueDateCalculator`.
 */
enum IntervalType: string
{
    case Day = 'day';
    case Week = 'week';
    case Month = 'month';
    case Year = 'year';
    case FixedMonthly = 'fixed_monthly';
    case FixedYearly = 'fixed_yearly';
    case Once = 'once';
}
