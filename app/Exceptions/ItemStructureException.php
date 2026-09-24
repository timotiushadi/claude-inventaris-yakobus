<?php

namespace App\Exceptions;

use DomainException;

/**
 * Penolakan perubahan struktur Jenis Barang yang merusak rujukan aset:
 * Jenis Barang hanya menempel pada Sub-kategori (level 2) dan tidak dapat
 * dipindah ke Sub-kategori lain (FR-01, BR-01).
 */
class ItemStructureException extends DomainException
{
    public static function subcategoryOnly(string $name): self
    {
        return new self("Jenis Barang [{$name}] hanya dapat menempel pada Sub-kategori (level 2).");
    }

    public static function categoryFixed(string $name): self
    {
        return new self("Jenis Barang [{$name}] tidak dapat dipindah ke Sub-kategori lain.");
    }
}
