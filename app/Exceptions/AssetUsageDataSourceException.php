<?php

namespace App\Exceptions;

use App\Contracts\MasterData\AssetUsageProvider;
use RuntimeException;

/**
 * Dilempar saat resolusi {@see AssetUsageProvider} gagal -- keputusan K-2
 * Fase 3, pola ADR-0004: fail closed, bukan fail silent. Mirror
 * {@see DashboardDataSourceException} untuk `ASSET_USAGE_DATA_SOURCE`.
 */
class AssetUsageDataSourceException extends RuntimeException
{
    public static function forMissingValue(): self
    {
        return new self(
            'ASSET_USAGE_DATA_SOURCE belum diset. Isi dengan "fixture" atau "domain" '
            .'(ADR-0004) -- tidak ada nilai bawaan yang dipilih diam-diam.'
        );
    }

    public static function forUnknownValue(string $value): self
    {
        return new self(
            "ASSET_USAGE_DATA_SOURCE berisi nilai tidak dikenal: \"{$value}\". "
            .'Nilai yang sah hanya "fixture" atau "domain" (ADR-0004).'
        );
    }

    public static function forUnimplementedDomainProvider(): self
    {
        return new self(
            'ASSET_USAGE_DATA_SOURCE=domain dipilih, tapi implementasi domain '
            .'provider belum ada -- tabel aset baru lahir di Fase 4. Tetap pakai '
            .'"fixture" sampai tabel aset berdiri (ADR-0004).'
        );
    }
}
