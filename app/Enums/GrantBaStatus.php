<?php

namespace App\Enums;

/**
 * Status Berita Acara Hibah pada catatan Buku jenis Hibah (`ba_status`, BR-154, G-94):
 * `draft` sejak diajukan (BA dicetak), `final` sesudah scan ber-TTD diunggah (langkah
 * Ditutup di Asal). Kosong untuk Pinjam. Daftar tetap yang mengikuti aturan, jadi enum PHP.
 */
enum GrantBaStatus: string
{
    case Draft = 'draft';
    case Final = 'final';
}
