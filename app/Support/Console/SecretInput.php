<?php

namespace App\Support\Console;

use App\Exceptions\SecretInputException;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Satu-satunya pembaca kata sandi untuk perintah konsol akun (jalur D, checkpoint D.2, G-356, Q1).
 *
 * Kata sandi TIDAK PERNAH lewat argumen atau opsi baris perintah (terbaca di daftar proses dan riwayat
 * shell). Dua jalan saja:
 *  - interaktif: `secret()` (ketikan tidak tampak), diminta dua kali dan harus sama, HANYA bila STDIN sebuah
 *    terminal ({@see self::hasTerminal()}); `secret()` Laravel memangkas spasi di awal dan akhir ketikan,
 *    jadi sandi bersepasi tepi hanya dapat dibuat lewat `--password-stdin`;
 *  - `--password-stdin`: baris PERTAMA STDIN; hanya satu akhiran baris (`\n` atau `\r\n`) yang dibuang,
 *    spasi di awal dan di akhir tetap bagian kata sandi.
 *
 * Kelas ini sengaja kecil dan dapat diganti di test lewat container (`app()->instance(SecretInput::class,
 * ...)`): pembacaan mentah ada di {@see self::readLine()} (protected) supaya test memeriksa pemotongan
 * akhiran baris pada kode sungguhan, bukan pada tiruannya. Tidak menulis log, tidak menyimpan hasil.
 */
class SecretInput
{
    public const PROMPT_PASSWORD = 'Kata sandi';

    public const PROMPT_CONFIRMATION = 'Ulangi kata sandi';

    /**
     * Baris pertama STDIN tanpa akhiran baris, atau null bila STDIN kosong atau tertutup.
     */
    public function fromStdin(): ?string
    {
        $line = $this->readLine();

        if ($line === null) {
            return null;
        }

        if (str_ends_with($line, "\r\n")) {
            return substr($line, 0, -2);
        }

        if (str_ends_with($line, "\n")) {
            return substr($line, 0, -1);
        }

        return $line;
    }

    /**
     * Kata sandi sesuai mode: STDIN, atau interaktif (dua kali bila `$confirm`).
     *
     * @throws SecretInputException tanpa terminal interaktif dan tanpa `--password-stdin`, STDIN kosong,
     *                              isian kosong, dua isian berbeda, atau terminal tidak dapat menyembunyikan ketikan
     */
    public function obtain(Command $command, bool $fromStdin, bool $interactive, bool $confirm = true): string
    {
        if ($fromStdin) {
            $password = $this->fromStdin();

            if ($password === null || $password === '') {
                throw SecretInputException::emptyStdin();
            }

            return $password;
        }

        if (! $interactive) {
            throw SecretInputException::nonInteractive();
        }

        // Symfony 7 tidak lagi mematikan mode interaktif otomatis saat STDIN bukan terminal (pipa, SSH tanpa
        // TTY, CI): tanpa pemeriksaan ini `secret()` menggantung atau membaca sandi dari pipa tanpa disembunyikan.
        if (! $this->hasTerminal()) {
            throw SecretInputException::noTerminal();
        }

        $first = $this->prompt($command, self::PROMPT_PASSWORD);

        if ($first === '') {
            throw SecretInputException::empty();
        }

        if ($confirm && ! hash_equals($first, $this->prompt($command, self::PROMPT_CONFIRMATION))) {
            throw SecretInputException::mismatch();
        }

        return $first;
    }

    /**
     * Satu isian tersembunyi. Tanpa cadangan ke ketikan terlihat (`$fallback = false`): bila terminal tidak
     * dapat menyembunyikan, perintah berhenti dan operator memakai `--password-stdin`.
     */
    protected function prompt(Command $command, string $question): string
    {
        try {
            return (string) $command->secret($question, false);
        } catch (RuntimeException) {
            throw SecretInputException::cannotHide();
        }
    }

    /**
     * Apakah STDIN sebuah terminal (TTY), tempat `secret()` dapat menyembunyikan ketikan. Dapat diganti di test.
     */
    protected function hasTerminal(): bool
    {
        return defined('STDIN') && stream_isatty(STDIN);
    }

    /**
     * Satu baris mentah dari STDIN, akhiran baris DIPERTAHANKAN; null bila tidak ada.
     */
    protected function readLine(): ?string
    {
        $line = fgets(STDIN);

        return $line === false ? null : $line;
    }
}
