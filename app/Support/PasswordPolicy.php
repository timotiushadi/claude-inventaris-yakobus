<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/**
 * Satu sumber syarat kata sandi -- dipakai AppServiceProvider::boot() (aturan
 * validasi sesungguhnya, lewat Password::defaults()) dan SecurityController
 * (teks syarat yang dilihat pengguna di SCR-A05, checkpoint 2.8). Keduanya
 * WAJIB baca dari sini, bukan mendefinisikan syaratnya sendiri-sendiri --
 * kalau tidak, teks yang ditampilkan bisa mencong dari aturan yang sungguh
 * ditegakkan server.
 *
 * Teksnya sendiri tetap tinggal di lang/id/ui.php (ADR-0010); kelas ini hanya
 * menjawab syarat MANA yang berlaku sekarang, sebagai kunci teks + placeholder
 * untuk useTranslation().
 */
class PasswordPolicy
{
    /**
     * Sama seperti closure Password::defaults() di AppServiceProvider --
     * null di luar production berarti Password::default() bawaan Laravel
     * (minimal 8 karakter, tanpa syarat lain) yang berlaku.
     */
    public static function rule(): ?Password
    {
        return app()->isProduction()
            ? Password::min(12)->mixedCase()->letters()->numbers()->symbols()->uncompromised()
            : null;
    }

    /**
     * @return list<array{key: string, replacements?: array<string, int>}>
     */
    public static function requirementLines(): array
    {
        if (! app()->isProduction()) {
            return [
                ['key' => 'requirement_min_length', 'replacements' => ['min' => 8]],
            ];
        }

        return [
            ['key' => 'requirement_min_length', 'replacements' => ['min' => 12]],
            ['key' => 'requirement_mixed_case'],
            ['key' => 'requirement_letters_numbers'],
            ['key' => 'requirement_symbols'],
            ['key' => 'requirement_uncompromised'],
        ];
    }
}
