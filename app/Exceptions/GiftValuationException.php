<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Galat keras kebijakan nilai aset hibah (checkpoint 5.6b, G-97): fail closed, bukan fail silent,
 * sepola {@see AssetUsageDataSourceException}. Bukan penolakan yang ditampilkan ke pengguna: konfigurasi
 * salah atau potret nilai yang tidak dapat dihitung adalah kesalahan pemasangan/data, jadi selalu dicatat
 * lewat `report()`; pengguna hanya mendapat toast jelas di tombol Terima dan Finalkan (bukan 500).
 */
class GiftValuationException extends RuntimeException
{
    public static function forUnknownPolicy(string $value): self
    {
        return new self(
            "GIFT_VALUATION_POLICY berisi nilai tidak dikenal: \"{$value}\". "
            .'Nilai yang sah hanya "original_cost" (opsi A) atau "book_value" (opsi B); tidak ada nilai yang ditebak diam-diam (G-97).'
        );
    }

    public static function forIncompleteAcquisitionDate(string $transferId): self
    {
        return new self(
            "Potret nilai hibah [{$transferId}] tidak memuat tanggal perolehan lengkap (hari, bulan, tahun); sisa umur opsi B tidak dapat dihitung. "
            .'Pengaju hibah seharusnya sudah menolak aset seperti ini (acquisition_date_incomplete).'
        );
    }

    public static function forUnknownTaxGroup(string $transferId, string $code): self
    {
        return new self("Potret nilai hibah [{$transferId}] berisi kelompok pajak tidak dikenal: \"{$code}\"; nilai pajak aset tidak dapat dipastikan.");
    }

    public static function forMissingSnapshot(string $transferId): self
    {
        return new self(
            "Catatan Buku hibah [{$transferId}] tidak punya potret nilai (inter_tenant_grant_valuations); aset hasil hibah tidak dapat dinilai. "
            .'Potret ditulis tenant asal saat BA final, jadi catatan Ditutup di Asal tanpa potret berarti data rusak.'
        );
    }
}
