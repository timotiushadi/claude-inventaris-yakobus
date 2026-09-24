<?php

namespace App\Exceptions;

use App\Models\Concerns\RecordsSharedMasterWrites;
use RuntimeException;

/**
 * Penulisan tabel data induk bersama oleh pengguna tanpa tenant aktif.
 *
 * BR-180 menuntut tenant asal tercatat di setiap penulisan. Tanpa tenant
 * aktif, jejak itu tidak bisa dibentuk -- penulisan ditolak, tidak dicatat
 * dengan tenant kosong. Dilempar oleh {@see RecordsSharedMasterWrites}.
 */
class SharedMasterWriteException extends RuntimeException
{
    public static function missingTenant(string $table): self
    {
        return new self(
            "Penulisan ke tabel bersama [{$table}] oleh pengguna membutuhkan tenant aktif "
            .'supaya tenant asal tercatat (BR-180).'
        );
    }
}
