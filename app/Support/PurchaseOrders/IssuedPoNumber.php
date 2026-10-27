<?php

namespace App\Support\PurchaseOrders;

/**
 * Nomor PO yang baru diterbitkan {@see PoNumberIssuer::issue()}: teks nomor lengkap beserta dua bagian
 * pemecahnya yang disimpan di kolom `number_year` dan `number_sequence` (UNIQUE per jenis dan tahun).
 */
final readonly class IssuedPoNumber
{
    public function __construct(
        public string $poNumber,
        public int $year,
        public int $sequence,
    ) {}
}
