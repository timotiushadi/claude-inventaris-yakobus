<?php

namespace App\Support\Deploy;

/**
 * Satu baris keluaran `deploy:preflight`. `$detail` hanya boleh memuat nilai yang aman dicetak (versi
 * server, nama koneksi, angka setelan): TIDAK PERNAH kata sandi basis data, `APP_KEY`, atau pesan galat
 * driver (log deploy di repo publik terbuka bagi siapa saja).
 */
final readonly class PreflightCheck
{
    public function __construct(
        public string $key,
        public string $label,
        public PreflightStatus $status,
        public string $detail = '',
    ) {}
}
