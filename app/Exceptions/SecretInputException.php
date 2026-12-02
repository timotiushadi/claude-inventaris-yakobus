<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Kata sandi untuk perintah konsol tidak dapat diperoleh dengan aman (jalur D, D.2, G-356, Q1). Pesan
 * tidak pernah memuat kata sandi.
 */
class SecretInputException extends RuntimeException
{
    public static function nonInteractive(): self
    {
        return new self(
            'Tanpa terminal interaktif, kata sandi wajib lewat --password-stdin (baris pertama STDIN). '
            .'Kata sandi tidak pernah diterima sebagai argumen atau opsi baris perintah.'
        );
    }

    public static function noTerminal(): self
    {
        return new self(
            'STDIN bukan terminal (mis. dialirkan lewat pipa atau SSH tanpa TTY), jadi kata sandi tidak dapat diketik dengan aman. '
            .'Pakai --password-stdin dengan pipa: printf \'%s\\n\' "$PW" | php artisan ... --password-stdin'
        );
    }

    public static function emptyStdin(): self
    {
        return new self('STDIN tidak berisi kata sandi (baris pertama kosong atau STDIN tertutup).');
    }

    public static function empty(): self
    {
        return new self('Kata sandi tidak boleh kosong.');
    }

    public static function mismatch(): self
    {
        return new self('Kedua isian kata sandi tidak sama. Tidak ada yang ditulis.');
    }

    public static function cannotHide(): self
    {
        return new self('Terminal ini tidak dapat menyembunyikan ketikan kata sandi. Pakai --password-stdin.');
    }
}
