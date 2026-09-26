<?php

namespace App\Contracts\Invoice;

use App\Support\Invoice\GeminiInvoiceReader;
use App\Support\Invoice\InvoiceReading;

/**
 * Pembaca teks invoice (FR-05 tahap 2, ADR-0011), checkpoint 4.2b. Hanya
 * membaca teks dari gambar atau PDF; tidak memilah baris mana yang jadi aset
 * (itu tetap petugas di SCR-C08) dan tidak menyimpan hasil mentahnya (BR-117).
 *
 * Kegagalan apa pun (kunci kosong, jaringan, kuota habis, balasan tidak
 * terbaca) mengembalikan `null`, bukan melempar: alur jatuh ke isian manual
 * (BR-118, ADR-0011 butir 6). Implementasi sekarang: {@see GeminiInvoiceReader}.
 */
interface InvoiceReader
{
    /**
     * @param  string  $contents  isi berkas mentah (bukan base64)
     * @param  string  $mimeType  image/jpeg, image/png, atau application/pdf
     */
    public function read(string $contents, string $mimeType): ?InvoiceReading;
}
