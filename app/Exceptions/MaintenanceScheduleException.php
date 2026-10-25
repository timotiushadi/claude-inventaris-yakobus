<?php

namespace App\Exceptions;

use DomainException;
use Illuminate\Validation\ValidationException;

/**
 * Penolakan perubahan Jadwal Pemeliharaan yang melanggar aturan model atau
 * aturan penulisnya (DD-47, BR-169, checkpoint 6.2a).
 *
 * Pesan pengecualian (Indonesia) hanya untuk log dan pengembang. Yang tampil
 * ke pengguna adalah teks dari `lang/id/validation.php` yang dipilih lewat
 * {@see self::$reason}; jangan pernah menampilkan `getMessage()` ke layar
 * (ADR-0010). Pengecualian penjaga model (tanpa `reason`) menandai jalur kode
 * yang salah, bukan isian pengguna.
 */
class MaintenanceScheduleException extends DomainException
{
    public const REASON_ASSET_LOCKED = 'asset_locked';

    public const REASON_INVALID_INTERVAL = 'invalid_interval';

    public const REASON_BASIS_REQUIRED = 'basis_required';

    public const REASON_DATE_OUT_OF_RANGE = 'date_out_of_range';

    public const REASON_LAST_IN_FUTURE = 'last_in_future';

    public const REASON_CONFLICT = 'conflict';

    public const REASON_DUE_NOT_AFTER_LAST = 'due_not_after_last';

    /**
     * @param  string|null  $reason  salah satu konstanta REASON_*; null bila
     *                               bukan penolakan yang bisa ditampilkan ke pengguna
     */
    public function __construct(string $message, public readonly ?string $reason = null, protected ?string $errorField = null)
    {
        parent::__construct($message);
    }

    public static function immutableColumn(string $column): self
    {
        return new self("Kolom [{$column}] Jadwal Pemeliharaan tidak boleh berubah setelah dibuat: jadwal melekat pada satu aset selamanya.");
    }

    public static function guardedColumn(string $column): self
    {
        return new self("Kolom [{$column}] Jadwal Pemeliharaan hanya boleh berubah lewat penulis resminya; tidak ada edit langsung.");
    }

    public static function tenantMismatch(): self
    {
        return new self('Tenant Jadwal Pemeliharaan harus sama dengan tenant aset induknya (ADR-0001).');
    }

    public static function cannotDelete(): self
    {
        return new self('Jadwal Pemeliharaan tidak dapat dihapus permanen; nonaktifkan lewat `is_active`.');
    }

    public static function upsertRejected(): self
    {
        return new self('Upsert massal Jadwal Pemeliharaan ditolak: ia melewati pemeriksaan tenant dan penjaga kolom saat baris dibuat.');
    }

    public static function unknownUnlockColumn(string $column): self
    {
        return new self("Kolom [{$column}] bukan kolom terjaga Jadwal Pemeliharaan; hanya kolom terjaga yang dapat dibuka lewat unlocking().");
    }

    public static function assetLocked(string $status): self
    {
        return new self("Aset berstatus [{$status}], yang dipegang proses resminya; jadwal pemeliharaan tidak dapat diubah (hanya dibaca).", self::REASON_ASSET_LOCKED);
    }

    public static function invalidInterval(): self
    {
        return new self('Nilai interval harus 1 sampai 100 untuk semua jenis interval selain "sekali saja".', self::REASON_INVALID_INTERVAL);
    }

    public static function basisRequired(): self
    {
        return new self('Basis hitung wajib untuk semua jenis interval selain "sekali saja".', self::REASON_BASIS_REQUIRED);
    }

    /**
     * @param  string  $field  kolom formulir yang menampung galatnya
     */
    public static function dateOutOfRange(string $field): self
    {
        return new self('Tanggal berada di luar rentang yang didukung (1 Januari 2000 sampai 31 Desember 2099).', self::REASON_DATE_OUT_OF_RANGE, $field);
    }

    public static function lastInFuture(): self
    {
        return new self('Tanggal pemeliharaan terakhir tidak boleh melewati hari ini (WIB).', self::REASON_LAST_IN_FUTURE);
    }

    public static function dueNotAfterLast(): self
    {
        return new self('Tenggat pemeliharaan berikutnya harus setelah tanggal pemeliharaan terakhir (G-223).', self::REASON_DUE_NOT_AFTER_LAST, 'next_due_at');
    }

    /**
     * Dua penyimpan berlomba membuat jadwal pertama aset yang sama (UNIQUE `asset_id`).
     */
    public static function conflict(): self
    {
        return new self('Jadwal pemeliharaan aset ini sudah dibuat oleh permintaan lain (UNIQUE asset_id); muat ulang.', self::REASON_CONFLICT);
    }

    /**
     * Kolom formulir yang menampung galatnya.
     */
    public function field(): string
    {
        return $this->errorField ?? match ($this->reason) {
            self::REASON_INVALID_INTERVAL => 'interval_value',
            self::REASON_BASIS_REQUIRED => 'interval_basis',
            self::REASON_DATE_OUT_OF_RANGE => 'next_due_at',
            self::REASON_LAST_IN_FUTURE => 'last_maintained_at',
            self::REASON_CONFLICT => 'asset',
            default => 'asset',
        };
    }

    /**
     * Kunci teks di `lang/id/validation.php` untuk ditampilkan ke pengguna.
     */
    public function translationKey(): string
    {
        return $this->reason === null
            ? 'validation.custom.maintenance_schedule.rejected'
            : "validation.custom.maintenance_schedule.{$this->reason}";
    }

    /**
     * Galat validasi untuk layar; pesan pengecualian hanya untuk log.
     */
    public function toValidationException(): ValidationException
    {
        return ValidationException::withMessages([$this->field() => __($this->translationKey())]);
    }
}
