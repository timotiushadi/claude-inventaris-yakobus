<?php

namespace App\Enums;

/**
 * Tipe data Custom Field (FR-02, keputusan 3.3-B): Teks, Angka, Tanggal,
 * Ya/Tidak, dan Pilihan. Daftar tetap di kode; label layar ada di
 * `lang/id/ui.php` (`master_data.custom_fields.types`).
 */
enum CustomFieldType: string
{
    case Text = 'text';
    case Number = 'number';
    case Date = 'date';
    case Boolean = 'boolean';
    case Choice = 'choice';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $type): string => $type->value, self::cases());
    }
}
