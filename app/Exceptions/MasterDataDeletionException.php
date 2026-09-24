<?php

namespace App\Exceptions;

use DomainException;

/**
 * Penolakan membuang baris master (BR-08, BR-09).
 *
 * Master tidak pernah dihapus permanen, dan baris yang masih dipakai tidak
 * boleh dibuang -- yang boleh hanya dinonaktifkan. Keduanya dijaga di event
 * model, bukan hanya di controller, supaya jalur hapus mana pun ikut tertahan.
 */
class MasterDataDeletionException extends DomainException
{
    public static function inUse(string $table, string $id): self
    {
        return new self(
            "Baris [{$id}] pada [{$table}] masih dipakai sehingga tidak dapat dibuang. "
            .'Nonaktifkan saja bila tidak ingin dipakai lagi (BR-09).'
        );
    }

    public static function permanentDeleteForbidden(string $table): self
    {
        return new self(
            "Baris master pada [{$table}] tidak boleh dihapus permanen; "
            .'gunakan buang (deleted_at) atau nonaktifkan (BR-08).'
        );
    }
}
