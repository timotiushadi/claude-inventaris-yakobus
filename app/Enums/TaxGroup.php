<?php

namespace App\Enums;

/**
 * Kelompok Pajak jalur penyusutan pajak (PRD-08, BR-106): I=4, II=8,
 * III=16, IV=20 tahun.
 *
 * Daftar tetap di kode, bukan tabel master (keputusan 3.2-A1): skema tidak
 * punya tabelnya, dan isinya mengikuti aturan pajak, bukan pilihan Admin.
 * Ditampilkan baca saja di SCR-L12.
 */
enum TaxGroup: string
{
    case I = 'I';
    case II = 'II';
    case III = 'III';
    case IV = 'IV';

    /**
     * Masa manfaat pajak dalam tahun.
     */
    public function usefulLifeYears(): int
    {
        return match ($this) {
            self::I => 4,
            self::II => 8,
            self::III => 16,
            self::IV => 20,
        };
    }

    /**
     * Daftar untuk layar: nilai dan masa manfaatnya.
     *
     * @return list<array{value: string, years: int}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $group): array => ['value' => $group->value, 'years' => $group->usefulLifeYears()],
            self::cases(),
        );
    }
}
