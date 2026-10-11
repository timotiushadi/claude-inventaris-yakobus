<?php

namespace App\Enums;

/**
 * Keadaan sebuah peminjaman pada hari ini (WIB), checkpoint 5.4b (G-85):
 * berjalan, terlambat (rencana kembali sudah lewat, belum dikembalikan), atau
 * sudah dikembalikan. Tidak disimpan; dihitung `LoanTiming` saat dibaca.
 */
enum LoanState: string
{
    case Running = 'running';
    case Overdue = 'overdue';
    case Returned = 'returned';
}
