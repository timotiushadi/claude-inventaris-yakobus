<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Penolakan `InitialAccountProvisioner` (jalur D, checkpoint D.2, G-356): Admin pertama dan akun latihan staging.
 *
 * Penolakan di sini selalu sampai SEBELUM tulisan pertama (atau menggulung seluruh transaksi), jadi tidak
 * ada akun separuh jadi. Pesan tidak pernah memuat kata sandi, hash, atau token; isinya hanya kode tenant,
 * email akun latihan, dan syarat sandi. `reason` membawa kode mesin untuk pemanggil dan test.
 */
class InitialAccountException extends RuntimeException
{
    public const REASON_INVALID_INPUT = 'invalid_input';

    public const REASON_WEAK_PASSWORD = 'weak_password';

    public const REASON_UNKNOWN_TENANT = 'unknown_tenant';

    public const REASON_ADMIN_EXISTS = 'admin_exists';

    public const REASON_EMAIL_TAKEN = 'email_taken';

    public const REASON_ROLE_MISSING = 'role_missing';

    public const REASON_DEMO_DISABLED = 'demo_disabled';

    public const REASON_DEMO_CONFLICT = 'demo_conflict';

    public function __construct(string $message, public readonly string $reason)
    {
        parent::__construct($message);
    }

    /**
     * @param  list<string>  $messages
     */
    public static function invalidInput(array $messages): self
    {
        return new self('Isian tidak sah: '.implode(' ', $messages), self::REASON_INVALID_INPUT);
    }

    /**
     * @param  list<string>  $requirements  teks syarat yang berlaku, sudah diterjemahkan
     */
    public static function weakPassword(array $requirements): self
    {
        return new self('Kata sandi tidak memenuhi syarat: '.implode('; ', $requirements).'.', self::REASON_WEAK_PASSWORD);
    }

    /**
     * @param  list<string>  $codes
     */
    public static function unknownTenants(array $codes): self
    {
        return new self('Kode tenant tidak dikenal atau tidak aktif: '.implode(', ', $codes).'. Tidak ada yang ditulis.', self::REASON_UNKNOWN_TENANT);
    }

    public static function noActiveTenant(): self
    {
        return new self('Tidak ada tenant aktif. Jalankan `php artisan db:seed` lebih dulu. Tidak ada yang ditulis.', self::REASON_UNKNOWN_TENANT);
    }

    /**
     * @param  list<string>  $tenantCodes
     */
    public static function adminExists(array $tenantCodes): self
    {
        return new self(
            'Admin aktif sudah ada di tenant: '.implode(', ', $tenantCodes).'. Perintah ini untuk Admin PERTAMA; '
            .'tambahkan --allow-additional-admin bila Admin tambahan memang diperlukan. Tidak ada yang ditulis.',
            self::REASON_ADMIN_EXISTS,
        );
    }

    public static function emailTaken(): self
    {
        return new self('Email itu sudah terdaftar (termasuk akun yang dihapus). Kata sandi akun yang ada TIDAK diubah. Tidak ada yang ditulis.', self::REASON_EMAIL_TAKEN);
    }

    public static function roleMissing(string $code): self
    {
        return new self("Role [{$code}] belum ada. Jalankan `php artisan db:seed` lebih dulu. Tidak ada yang ditulis.", self::REASON_ROLE_MISSING);
    }

    public static function demoDisabled(): self
    {
        return new self(
            'Akun latihan hanya untuk staging: butuh INVENTORY_DEMO_ACCOUNTS=true DAN APP_ENV staging atau local. Tidak ada yang ditulis.',
            self::REASON_DEMO_DISABLED,
        );
    }

    /**
     * @param  list<string>  $lines  satu baris per akun yang menyimpang
     */
    public static function demoConflict(array $lines): self
    {
        return new self(
            'Akun latihan sudah ada tetapi berbeda dari pemetaan baku; tidak ada yang diubah. '.implode(' ', $lines),
            self::REASON_DEMO_CONFLICT,
        );
    }
}
