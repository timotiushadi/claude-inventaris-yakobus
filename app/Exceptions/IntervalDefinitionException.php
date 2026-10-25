<?php

namespace App\Exceptions;

use App\Support\Scheduling\DueDateCalculator;
use DomainException;

/**
 * Definisi interval yang tidak sah, dilempar mesin interval bersama
 * ({@see DueDateCalculator::normalizeDefinition()}).
 *
 * Kelas ini sengaja netral: mesin dipakai Item Anak Tipe A (BR-35) dan Jadwal
 * Pemeliharaan (BR-169), dan teks galat keduanya berbeda (Tipe A menyebut
 * "tanggal bayar"). Tiap penulis menangkapnya lalu memetakan {@see self::$reason}
 * ke pengecualian domainnya sendiri, jadi pesan dan kode alasan yang dilihat
 * pengguna tetap milik penulis itu.
 */
class IntervalDefinitionException extends DomainException
{
    public const REASON_INVALID_INTERVAL = 'invalid_interval';

    public const REASON_BASIS_REQUIRED = 'basis_required';

    public function __construct(string $message, public readonly string $reason)
    {
        parent::__construct($message);
    }

    public static function invalidInterval(): self
    {
        return new self('Nilai interval harus 1 sampai 100 untuk semua jenis interval selain "sekali saja".', self::REASON_INVALID_INTERVAL);
    }

    public static function basisRequired(): self
    {
        return new self('Basis hitung wajib untuk semua jenis interval selain "sekali saja".', self::REASON_BASIS_REQUIRED);
    }
}
