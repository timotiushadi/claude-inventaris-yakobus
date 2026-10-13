<?php

namespace App\Enums;

use App\Models\InterTenantTransfer;
use App\Support\Transfers\TransferLedgerState;

/**
 * Status tersimpan catatan Buku Perpindahan Antar Tenant, sekaligus nama langkah di
 * `inter_tenant_transfer_steps` (ADR-0012 butir 7 dan 8, G-160). Status induk selalu
 * sama dengan langkah terakhir. "Tertahan" SENGAJA tidak ada di sini: ia tampilan
 * turunan ({@see TransferLedgerState}), bukan nilai yang
 * disimpan. Pinjam memakai diajukan, berjalan, dikembalikan, selesai; Hibah memakai
 * diajukan, ditutup_di_asal, terbit_di_tujuan, selesai, dan dibatalkan (status akhir
 * hibah yang dibatalkan, keputusan pemilik 12 Oktober 2026, G-168 butir 4).
 *
 * Satu tempat untuk tiga hal yang dipakai penjaga model dan penulis (checkpoint 5.6a,
 * G-171): urutan peringkat ({@see self::sequenceRank()}), sisi penulis tiap langkah
 * ({@see self::writerSide()}), dan peta transisi ({@see self::allowedNext()}).
 */
enum InterTenantTransferStatus: string
{
    case Diajukan = 'diajukan';
    case Berjalan = 'berjalan';
    case Dikembalikan = 'dikembalikan';
    case DitutupDiAsal = 'ditutup_di_asal';
    case TerbitDiTujuan = 'terbit_di_tujuan';
    case Selesai = 'selesai';
    case Dibatalkan = 'dibatalkan';

    /**
     * Peringkat tunggal untuk mengurutkan langkah yang cap waktunya sama (langkah ditulis berpasangan):
     * monoton untuk Pinjam (1, 2, 3, 6) maupun Hibah (1, 4, 5, 6, atau 1, 7). Dipakai
     * {@see InterTenantTransfer::steps()}; salinan literal SQL-nya
     * `InterTenantTransfer::STEP_RANK_SQL` dijaga test.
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
            self::Dibatalkan => 7,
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

    /**
     * Apakah langkah ini bagian dari alur jenis tersebut.
     */
    public function isStepOf(InterTenantTransferType $type): bool
    {
        return $this->writerSide($type) !== null;
    }

    /**
     * Tenant yang berwenang menulis langkah ini (ADR-0012 butir 5 dan 6; keputusan pemilik
     * 12 Okt 2026, G-171): Pinjam seluruhnya sisi ASAL. Hibah: diajukan, ditutup_di_asal,
     * dibatalkan = sisi ASAL; terbit_di_tujuan dan selesai = sisi TUJUAN (Terima Hibah
     * ditulis tenant tujuan). `null` bila langkah ini bukan bagian dari alur jenis itu.
     */
    public function writerSide(InterTenantTransferType $type): ?InterTenantTransferSide
    {
        return match ($type) {
            InterTenantTransferType::Pinjam => match ($this) {
                self::Diajukan, self::Berjalan, self::Dikembalikan, self::Selesai => InterTenantTransferSide::Asal,
                default => null,
            },
            InterTenantTransferType::Hibah => match ($this) {
                self::Diajukan, self::DitutupDiAsal, self::Dibatalkan => InterTenantTransferSide::Asal,
                self::TerbitDiTujuan, self::Selesai => InterTenantTransferSide::Tujuan,
                default => null,
            },
        };
    }

    /**
     * Status induk yang boleh menyusul status ini (peta transisi, satu-satunya tempat).
     * Hibah: diajukan -> ditutup_di_asal | dibatalkan; ditutup_di_asal -> selesai
     * (terbit_di_tujuan dan selesai ditulis berpasangan, jadi status induk melompat ke
     * selesai); terminal: selesai, dibatalkan. Pinjam: hanya maju (Dikembalikan dan
     * Selesai ditulis berpasangan, jadi berjalan -> selesai sah).
     *
     * @return list<self>
     */
    public function allowedNext(InterTenantTransferType $type): array
    {
        return match ($type) {
            InterTenantTransferType::Pinjam => match ($this) {
                self::Diajukan => [self::Berjalan, self::Dikembalikan, self::Selesai],
                self::Berjalan => [self::Dikembalikan, self::Selesai],
                self::Dikembalikan => [self::Selesai],
                default => [],
            },
            InterTenantTransferType::Hibah => match ($this) {
                self::Diajukan => [self::DitutupDiAsal, self::Dibatalkan],
                self::DitutupDiAsal => [self::Selesai],
                default => [],
            },
        };
    }

    /**
     * Apakah status ini sudah akhir untuk jenis tersebut (tidak ada langkah berikutnya).
     */
    public function isTerminal(InterTenantTransferType $type): bool
    {
        return $this->allowedNext($type) === [];
    }
}
