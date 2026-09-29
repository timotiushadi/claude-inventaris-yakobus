<?php

namespace App\Exceptions;

use DomainException;

/**
 * Penolakan mengubah atau menghapus baris riwayat yang hanya-tambah
 * (BR-20, S-04, checkpoint 4.4a).
 */
class AppendOnlyRecordException extends DomainException
{
    public static function updateRejected(string $model): self
    {
        return new self("Baris riwayat [{$model}] hanya boleh ditambah dan tidak dapat diubah (BR-20). Koreksi dicatat sebagai baris baru.");
    }

    public static function deleteRejected(string $model): self
    {
        return new self("Baris riwayat [{$model}] hanya boleh ditambah dan tidak dapat dihapus (BR-20).");
    }
}
