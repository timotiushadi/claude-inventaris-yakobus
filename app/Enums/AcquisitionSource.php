<?php

namespace App\Enums;

use App\Support\Assets\AssetFinalizer;

/**
 * Sumber perolehan aset (`assets.acquisition_source`, DD-12, FR-05, ADR-0012 butir 2; G-81),
 * checkpoint 5.6b. Daftar tetap yang mengikuti aturan, bukan pilihan Admin, jadi enum PHP
 * (keputusan 3.3a-G), menggantikan konstanta `Asset::ACQUISITION_*` dan ENUM database.
 *
 * `hibah_antar_tenant` HANYA lahir dari Terima Hibah ({@see AssetFinalizer}
 * untuk draft hibah): petugas tidak dapat memilihnya di wizard, Edit Aset, maupun impor
 * ({@see self::manual()}), dan aset yang sudah bersumber hibah tidak dapat diganti sumbernya.
 */
enum AcquisitionSource: string
{
    case Pembelian = 'pembelian';
    case Donasi = 'donasi';
    case HibahAntarTenant = 'hibah_antar_tenant';

    /**
     * Sumber yang boleh dipilih petugas (wizard, Edit Aset, Impor Excel).
     *
     * @return list<string>
     */
    public static function manual(): array
    {
        return [self::Pembelian->value, self::Donasi->value];
    }

    /**
     * Seluruh nilai sah, untuk filter baca (mis. Daftar Aset).
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $source): string => $source->value, self::cases());
    }
}
