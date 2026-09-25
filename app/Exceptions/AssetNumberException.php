<?php

namespace App\Exceptions;

use DomainException;

/**
 * Penolakan penerbitan atau perubahan nomor aset (BR-03, BR-12, BR-13,
 * checkpoint 4.1).
 */
class AssetNumberException extends DomainException
{
    public static function notParentCategory(string $name): self
    {
        return new self("Nomor aset hanya dapat diterbitkan dari Kategori Induk yang berkode; [{$name}] bukan Kategori Induk berkode (BR-03).");
    }

    public static function sequenceExhausted(string $prefix): self
    {
        return new self("Nomor urut 6 digit untuk [{$prefix}] sudah habis (BR-12).");
    }

    public static function immutable(string $number): self
    {
        return new self("Nomor aset [{$number}] permanen dan tidak dapat diubah (BR-12).");
    }
}
