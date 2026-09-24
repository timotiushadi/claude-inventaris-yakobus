<?php

namespace App\Exceptions;

use DomainException;

/**
 * Penolakan mengubah bagian status bawaan yang dikunci (keputusan 3.2-D1):
 * ketiga penanda perilaku dan keadaan aktifnya. Nama tetap boleh diubah.
 */
class BuiltInStatusException extends DomainException
{
    public static function flagsLocked(string $code): self
    {
        return new self("Penanda perilaku status bawaan [{$code}] dikunci dan tidak dapat diubah (keputusan 3.2-D1).");
    }

    public static function alwaysActive(string $code): self
    {
        return new self("Status bawaan [{$code}] selalu aktif dan tidak dapat dinonaktifkan (keputusan 3.2-D1).");
    }
}
