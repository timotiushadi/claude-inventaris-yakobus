<?php

namespace App\Enums;

/**
 * Keadaan tenggat Tipe A pada hari ini (WIB): tidak ada tenggat, aman,
 * mendekati (dalam `DueStatus::WARNING_DAYS` hari, termasuk hari ini), atau
 * sudah lewat.
 */
enum DueState: string
{
    case None = 'none';
    case Normal = 'normal';
    case Approaching = 'approaching';
    case Overdue = 'overdue';
}
