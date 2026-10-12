<?php

namespace App\Enums;

/**
 * Jenis catatan Buku Perpindahan Antar Tenant (BR-175, DD-50, ADR-0012). Daftar tetap
 * yang mengikuti aturan, jadi enum PHP, bukan tabel master. "Pengembalian Pinjam" BUKAN
 * jenis: pengembalian adalah langkah pada catatan Pinjam yang sama (G-154).
 */
enum InterTenantTransferType: string
{
    case Pinjam = 'pinjam';
    case Hibah = 'hibah';
}
