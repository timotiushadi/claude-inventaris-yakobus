<?php

namespace App\Exceptions;

use App\Contracts\MasterData\AssetUsageProvider;
use RuntimeException;

/**
 * Dilempar saat resolusi {@see AssetUsageProvider} gagal -- keputusan K-2
 * Fase 3, pola ADR-0004: fail closed, bukan fail silent. Mirror
 * {@see DashboardDataSourceException} untuk `ASSET_USAGE_DATA_SOURCE`.
 *
 * Sejak checkpoint 4.5c fixture dipensiunkan, jadi satu-satunya nilai sah
 * `domain`.
 */
class AssetUsageDataSourceException extends RuntimeException
{
    public static function forMissingValue(): self
    {
        return new self(
            'ASSET_USAGE_DATA_SOURCE belum diset. Isi dengan "domain" '
            .'(ADR-0004) -- tidak ada nilai bawaan yang dipilih diam-diam.'
        );
    }

    public static function forUnknownValue(string $value): self
    {
        return new self(
            "ASSET_USAGE_DATA_SOURCE berisi nilai tidak dikenal: \"{$value}\". "
            .'Nilai yang sah hanya "domain" (ADR-0004; fixture dipensiunkan di checkpoint 4.5c).'
        );
    }
}
