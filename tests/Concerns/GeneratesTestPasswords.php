<?php

namespace Tests\Concerns;

/**
 * Kata sandi test yang SELALU acak (jalur D, checkpoint D.2): tidak ada literal yang menyerupai sandi sungguhan
 * di repo, test, log, atau laporan, dan sandi yang unik membuat pemeriksaan "sandi tidak bocor ke keluaran atau log"
 * bermakna (tidak mungkin kebetulan sama dengan teks lain).
 */
trait GeneratesTestPasswords
{
    /**
     * Kata sandi kuat (>= 12, huruf besar-kecil, angka, simbol) yang unik per pemanggilan.
     */
    protected function strongPassword(): string
    {
        return 'Kq7!'.bin2hex(random_bytes(10)).'Zp';
    }

    /**
     * Kata sandi latihan acak yang memenuhi `Password::default()` (>= 8 karakter) tetapi sengaja TIDAK kuat.
     */
    protected function demoPassword(): string
    {
        return 'lt'.bin2hex(random_bytes(5));
    }
}
