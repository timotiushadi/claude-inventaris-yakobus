<?php

namespace App\Enums;

use App\Support\PurchaseOrders\PurchaseOrderLifecycle;

/**
 * Status tersimpan Purchase Order (FR-13, BR-137, G-192), checkpoint 6.5a. Peta transisi ada di
 * SATU tempat, di sini (pola {@see InterTenantTransferStatus}): hanya {@see PurchaseOrderLifecycle}
 * yang menulis `purchase_orders.status`, dan ia bertanya ke {@see self::allowedNext()}.
 *
 * Aktif (G-192) = Terbit, Dalam Pengerjaan, Selesai: aset di PO aktif tidak boleh dipindah, dipinjam,
 * dihibahkan, diubah statusnya secara manual, atau dicatat pemeliharaannya (K-2). Draft belum
 * mengikat aset; Ditutup dan Dibatalkan melepasnya.
 *
 * Peta (TEPAT tujuh pasangan; yang lain `transition_not_allowed`): draft -> terbit (6.6, unggah
 * scan ber-TTD); draft | terbit | dalam_pengerjaan -> dibatalkan (6.6, `po.cancel`); terbit ->
 * dalam_pengerjaan (6.8, sistem); dalam_pengerjaan -> selesai (6.11, sistem); selesai -> ditutup
 * (6.11). "selesai -> dalam_pengerjaan" sengaja tidak ada: dokumen tidak menjawab.
 */
enum PurchaseOrderStatus: string
{
    case Draft = 'draft';
    case Terbit = 'terbit';
    case DalamPengerjaan = 'dalam_pengerjaan';
    case Selesai = 'selesai';
    case Ditutup = 'ditutup';
    case Dibatalkan = 'dibatalkan';

    /**
     * Apakah PO berstatus ini mengikat asetnya (G-192)?
     */
    public function isActive(): bool
    {
        return match ($this) {
            self::Terbit, self::DalamPengerjaan, self::Selesai => true,
            default => false,
        };
    }

    /**
     * Status yang boleh menyusul status ini (peta transisi, satu-satunya tempat).
     *
     * @return list<self>
     */
    public function allowedNext(): array
    {
        return match ($this) {
            self::Draft => [self::Terbit, self::Dibatalkan],
            self::Terbit => [self::DalamPengerjaan, self::Dibatalkan],
            self::DalamPengerjaan => [self::Selesai, self::Dibatalkan],
            self::Selesai => [self::Ditutup],
            self::Ditutup, self::Dibatalkan => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedNext(), true);
    }
}
