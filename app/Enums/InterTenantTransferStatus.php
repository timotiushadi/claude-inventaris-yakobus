<?php

namespace App\Enums;

use App\Support\Transfers\TransferLedgerState;

/**
 * Status tersimpan catatan Buku Perpindahan Antar Tenant, sekaligus nama langkah di
 * `inter_tenant_transfer_steps` (ADR-0012 butir 7 dan 8, G-160). Status induk selalu
 * sama dengan langkah terakhir. "Tertahan" SENGAJA tidak ada di sini: ia tampilan
 * turunan ({@see TransferLedgerState}), bukan nilai yang
 * disimpan. Pinjam memakai diajukan, berjalan, dikembalikan, selesai; tiga lainnya
 * dipakai Hibah (checkpoint 5.6a/5.6b).
 */
enum InterTenantTransferStatus: string
{
    case Diajukan = 'diajukan';
    case Berjalan = 'berjalan';
    case Dikembalikan = 'dikembalikan';
    case DitutupDiAsal = 'ditutup_di_asal';
    case TerbitDiTujuan = 'terbit_di_tujuan';
    case Selesai = 'selesai';

    /**
     * Peringkat tunggal untuk mengurutkan langkah yang cap waktunya sama (langkah ditulis berpasangan):
     * monoton untuk Pinjam (1, 2, 3, 6) maupun Hibah (1, 4, 5, 6). Dipakai {@see InterTenantTransfer::steps()}.
     */
    public function sequenceRank(): int
    {
        return match ($this) {
            self::Diajukan => 1,
            self::Berjalan => 2,
            self::Dikembalikan => 3,
            self::DitutupDiAsal => 4,
            self::TerbitDiTujuan => 5,
            self::Selesai => 6,
        };
    }

    /**
     * Urutan langkah Pinjam (1 = awal), 0 untuk langkah yang bukan milik Pinjam.
     * Dipakai menentukan "langkah terakhir" tanpa mengandalkan cap waktu yang bisa
     * sama (langkah ditulis berpasangan dalam satu transaksi).
     */
    public function pinjamRank(): int
    {
        return match ($this) {
            self::Diajukan => 1,
            self::Berjalan => 2,
            self::Dikembalikan => 3,
            self::Selesai => 4,
            default => 0,
        };
    }
}
