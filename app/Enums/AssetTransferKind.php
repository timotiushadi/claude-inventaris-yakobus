<?php

namespace App\Enums;

/**
 * Jenis baris riwayat pemindahan (G-78). Daftar tetap yang mengikuti aturan,
 * jadi enum PHP, bukan tabel master. Bentuk "sementara" bukan di sini: itu
 * Peminjaman (`asset_loans`, BR-131, BR-132).
 */
enum AssetTransferKind: string
{
    case Permanen = 'permanen';
    case Massal = 'massal';
}
