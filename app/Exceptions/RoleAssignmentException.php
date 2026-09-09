<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Dilempar saat pemberian atau pencabutan role diminta pada keadaan yang tidak
 * mungkin — memberi role kedua di tenant yang sama, atau mencabut sesuatu yang
 * memang tidak ada.
 *
 * Sama seperti TenantContextMissingException, ini menandai cacat pemrograman,
 * bukan penolakan wewenang, jadi bukan turunan HttpException dan tidak berakhir
 * 403. Layar kelola pengguna (SCR-M04) bertugas mencegah keadaan ini muncul,
 * bukan menangkap pengecualiannya.
 */
class RoleAssignmentException extends RuntimeException
{
    public static function alreadyGranted(string $userId, string $tenantId): self
    {
        return new self(
            "Pengguna [{$userId}] sudah memegang role di tenant [{$tenantId}]. Satu pengguna "
            .'memegang tepat satu role per tenant (ADR-0002); pakai changeRole() untuk '
            .'menggantinya, bukan grant() untuk kedua kalinya.'
        );
    }

    public static function notGranted(string $userId, string $tenantId): self
    {
        return new self(
            "Pengguna [{$userId}] tidak memegang role apa pun di tenant [{$tenantId}], jadi "
            .'tidak ada yang dapat dicabut atau diganti.'
        );
    }
}
