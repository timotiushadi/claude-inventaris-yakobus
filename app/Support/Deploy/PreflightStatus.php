<?php

namespace App\Support\Deploy;

/**
 * Hasil satu butir `deploy:preflight` (jalur D, D.3). Hanya `Fail` yang menggagalkan perintah: `Warn`
 * mengingatkan tanpa menghentikan deploy, `Skipped` berarti butir tidak berlaku, `Info` hanya dicetak.
 */
enum PreflightStatus: string
{
    case Ok = 'OK';
    case Fail = 'GAGAL';
    case Warn = 'PERINGATAN';
    case Skipped = 'DILEWATI';
    case Info = 'INFO';
}
