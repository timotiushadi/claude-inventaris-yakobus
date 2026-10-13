<?php

namespace App\Enums;

use App\Support\Transfers\GiftValuationResolver;

/**
 * Kebijakan nilai aset hasil hibah antar tenant (ADR-0012 Klarifikasi butir d, G-97, G-168 butir 5),
 * checkpoint 5.6b. Dibaca HANYA oleh {@see GiftValuationResolver} dari
 * `config('inventory.gift_valuation_policy')` (env `GIFT_VALUATION_POLICY`).
 *
 * `OriginalCost` = OPSI A (berlaku sementara): salin nilai perolehan, tanggal perolehan, dan umur
 * ekonomis ASLI. `BookValue` = OPSI B (belum final; konfirmasi akhir Bendahara ditunggu): nilai buku
 * akuntansi saat hibah menjadi nilai perolehan baru, tanggal perolehan = tanggal finalisasi, umur =
 * sisa umur. Nama = default arsitek (belum dikonfirmasi pemilik).
 */
enum GiftValuationPolicy: string
{
    case OriginalCost = 'original_cost';
    case BookValue = 'book_value';
}
