<?php

namespace App\Exceptions;

use DomainException;

/**
 * Penolakan perubahan Custom Field yang merusak data aset: tipe data field
 * yang sudah dipakai aset (keputusan 3.3b-C).
 */
class CustomFieldException extends DomainException
{
    public static function typeLocked(string $name): self
    {
        return new self("Tipe data Custom Field [{$name}] sudah dipakai aset dan tidak dapat diubah (3.3b-C).");
    }
}
