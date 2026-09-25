<?php

namespace App\Exceptions;

use DomainException;

/**
 * Penolakan perubahan struktur Master Lokasi yang merusak aturan FR-03/
 * BR-162 (checkpoint 3.6): kode hanya milik levelnya masing-masing, dan
 * Ruangan tidak dapat dipindah ke Lokasi Utama induk lain begitu dibuat.
 */
class LocationStructureException extends DomainException
{
    public static function parentRequiredForRoom(string $name): self
    {
        return new self("Ruangan [{$name}] wajib memiliki Lokasi Utama induk (FR-03).");
    }

    public static function parentForbiddenForMainLocation(string $name): self
    {
        return new self("Lokasi Utama [{$name}] tidak memiliki induk -- hanya Ruangan yang berada di bawah Lokasi Utama.");
    }

    public static function parentMustBeMainLocation(string $name): self
    {
        return new self("Induk Ruangan [{$name}] harus berupa Lokasi Utama, bukan Ruangan lain.");
    }

    public static function parentFixed(string $name): self
    {
        return new self("Ruangan [{$name}] tidak dapat dipindah ke Lokasi Utama induk lain.");
    }

    public static function levelFixed(string $name): self
    {
        return new self("Level Lokasi [{$name}] tidak dapat diubah setelah dibuat.");
    }
}
