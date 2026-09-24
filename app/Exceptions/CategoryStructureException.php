<?php

namespace App\Exceptions;

use DomainException;

/**
 * Penolakan perubahan struktur Master Kategori yang merusak rujukan aset:
 * kode Kategori Induk yang sudah terpakai (BR-03, UI Blueprint SCR-L02) dan
 * pemindahan Sub-kategori ke Kategori Induk lain.
 */
class CategoryStructureException extends DomainException
{
    public static function codeLocked(string $code): self
    {
        return new self("Kode kategori [{$code}] sudah terpakai pada nomor aset dan tidak dapat diubah (BR-03).");
    }

    public static function parentFixed(string $name): self
    {
        return new self("Sub-kategori [{$name}] tidak dapat dipindah ke Kategori Induk lain.");
    }

    public static function codeOnlyOnParent(string $name): self
    {
        return new self("Sub-kategori [{$name}] tidak memiliki kode; kode hanya milik Kategori Induk (BR-03).");
    }
}
