<?php

namespace App\Enums;

/**
 * Basis hitung tenggat berikutnya Tipe A (BR-35): `DueDate` = dari tenggat
 * lama (siklus tidak bergeser walau telat), `PaidDate` = dari tanggal
 * penuntasan aktual.
 */
enum IntervalBasis: string
{
    case DueDate = 'due';
    case PaidDate = 'paid';
}
