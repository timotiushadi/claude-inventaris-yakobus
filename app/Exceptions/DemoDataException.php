<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Penolakan `DemoDataSeeder` (jalur D, checkpoint D.3d, G-360): data contoh staging.
 *
 * Sampai di sini berarti penolakan itu SENGAJA dan pesannya aman dicetak: pesan hanya memuat kode tenant,
 * nama data contoh, dan alasan domain; tidak pernah rahasia, hash, atau pesan galat basis data (itu
 * ditangani perintah sebagai SQLSTATE saja). `reason` membawa kode mesin untuk pemanggil dan test;
 * `problems` memuat seluruh temuan fase periksa (satu baris per temuan) bila alasannya `check_failed`.
 */
class DemoDataException extends RuntimeException
{
    public const REASON_GATE_CLOSED = 'gate_closed';

    public const REASON_BUSY = 'busy';

    public const REASON_CHECK_FAILED = 'check_failed';

    public const REASON_STEP_FAILED = 'step_failed';

    /**
     * @param  list<string>  $problems
     */
    public function __construct(string $message, public readonly string $reason, public readonly array $problems = [])
    {
        parent::__construct($message);
    }

    public static function gateClosed(): self
    {
        return new self(
            'Data contoh hanya untuk staging: butuh INVENTORY_DEMO_ACCOUNTS=true DAN APP_ENV staging atau local. Tidak ada yang ditulis.',
            self::REASON_GATE_CLOSED,
        );
    }

    public static function busy(): self
    {
        return new self(
            'Perintah demo:seed sedang berjalan di proses lain (kunci demo:seed dipegang). Tunggu selesai lalu jalankan ulang. Tidak ada yang ditulis.',
            self::REASON_BUSY,
        );
    }

    /**
     * @param  list<string>  $problems
     */
    public static function checkFailed(array $problems): self
    {
        return new self(
            'Pemeriksaan sebelum menulis menemukan '.count($problems).' masalah. Tidak ada yang ditulis.',
            self::REASON_CHECK_FAILED,
            $problems,
        );
    }

    /**
     * Penulis resmi menolak satu data contoh. Yang sudah ter-commit tetap konsisten; menjalankan ulang
     * meneruskan dari keadaan sekarang.
     */
    public static function stepFailed(string $tenantCode, string $stage, string $subject, string $reason): self
    {
        return new self(
            "Gagal pada tahap {$stage} untuk {$subject} di tenant {$tenantCode}: {$reason}. Yang sudah tertulis tetap utuh; jalankan ulang setelah masalahnya dibereskan.",
            self::REASON_STEP_FAILED,
        );
    }
}
