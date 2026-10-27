<?php

namespace App\Enums;

/**
 * Jenis Purchase Order (FR-13, BR-51, PRD-01 FR-04): Rutin berasal dari rekomendasi jadwal
 * (Jalur A), Insidental dari kerusakan tak terjadwal (Jalur B). Jenis tidak dapat diubah setelah
 * Draft disimpan: nomor PO memuat huruf jenisnya (`SY/PO/R/0001/2026`, G-194).
 */
enum PurchaseOrderType: string
{
    case Rutin = 'rutin';
    case Insidental = 'insidental';

    /**
     * Huruf jenis pada nomor PO (G-194): R untuk Rutin, I untuk Insidental.
     */
    public function numberLetter(): string
    {
        return match ($this) {
            self::Rutin => 'R',
            self::Insidental => 'I',
        };
    }
}
