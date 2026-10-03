<?php

namespace App\Exceptions;

use DomainException;
use Illuminate\Validation\ValidationException;

/**
 * Penolakan perubahan Item Anak yang melanggar aturan model atau aturan
 * penulisnya (BR-34, BR-35, BR-65, BR-66, checkpoint 4.5a).
 *
 * Pesan pengecualian (Indonesia) hanya untuk log dan pengembang. Yang tampil
 * ke pengguna adalah teks dari `lang/id/validation.php` yang dipilih lewat
 * {@see self::$reason}; jangan pernah menampilkan `getMessage()` ke layar
 * (ADR-0010). Pengecualian penjaga model (tanpa `reason`) tidak punya teks
 * sendiri: ia pertanda jalur kode yang salah, bukan isian pengguna.
 */
class ChildItemException extends DomainException
{
    public const REASON_ASSET_LOCKED = 'asset_locked';

    public const REASON_TYPE_UNSUPPORTED = 'type_unsupported';

    public const REASON_ALREADY_SETTLED = 'already_settled';

    public const REASON_STALE_PERIOD = 'stale_period';

    public const REASON_PAID_IN_FUTURE = 'paid_in_future';

    public const REASON_DUE_DATE_LOCKED = 'due_date_locked';

    public const REASON_INVALID_INTERVAL = 'invalid_interval';

    public const REASON_BASIS_REQUIRED = 'basis_required';

    public const REASON_INACTIVE = 'inactive';

    public const REASON_DATE_OUT_OF_RANGE = 'date_out_of_range';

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
        return new self("Kolom [{$column}] Item Anak tidak boleh berubah setelah dibuat (BR-66): Item Anak melekat pada satu aset dan satu tipe selamanya.");
    }

    public static function guardedColumn(string $column): self
    {
        return new self("Kolom [{$column}] Item Anak hanya boleh berubah lewat penulis resminya (penuntasan Tipe A atau perubahan status Tipe B); tidak ada edit langsung.");
    }

    public static function tenantMismatch(): self
    {
        return new self('Tenant Item Anak harus sama dengan tenant aset induknya (ADR-0001).');
    }

    public static function cannotDelete(): self
    {
        return new self('Item Anak tidak dapat dihapus permanen: riwayatnya hanya-tambah (BR-65). Nonaktifkan lewat `is_active`.');
    }

    public static function upsertRejected(): self
    {
        return new self('Upsert massal Item Anak ditolak: ia melewati pemeriksaan tenant dan penjaga kolom saat baris dibuat.');
    }

    public static function historyMismatch(): self
    {
        return new self('Aset dan tenant baris riwayat harus sama dengan aset dan tenant Item Anak induknya (ADR-0001).');
    }

    public static function unknownUnlockColumn(string $column): self
    {
        return new self("Kolom [{$column}] bukan kolom terjaga Item Anak; hanya kolom terjaga yang dapat dibuka lewat unlocking().");
    }

    public static function assetLocked(string $status): self
    {
        return new self("Aset berstatus [{$status}], yang dipegang proses resminya; Item Anak tidak dapat ditambah, diubah, atau dituntaskan (hanya dibaca).", self::REASON_ASSET_LOCKED);
    }

    public static function typeUnsupported(string $type): self
    {
        return new self("Item Anak Tipe [{$type}] belum didukung di tahap ini; hanya Tipe A (checkpoint 4.5a).", self::REASON_TYPE_UNSUPPORTED);
    }

    public static function alreadySettled(): self
    {
        return new self('Item Anak ini sudah tuntas dan tidak punya tenggat aktif lagi (interval "sekali saja" yang sudah dituntaskan).', self::REASON_ALREADY_SETTLED);
    }

    public static function stalePeriod(string $sent, string $active): self
    {
        return new self("Periode yang dituntaskan [{$sent}] bukan tenggat aktif [{$active}]; kemungkinan sudah dituntaskan oleh permintaan lain.", self::REASON_STALE_PERIOD);
    }

    public static function paidInFuture(): self
    {
        return new self('Tanggal bayar tidak boleh melewati hari ini (WIB).', self::REASON_PAID_IN_FUTURE);
    }

    public static function dueDateLocked(): self
    {
        return new self('Tenggat pertama tidak dapat diubah setelah penuntasan pertama (BR-35: siklus berjalan dari tenggat itu).', self::REASON_DUE_DATE_LOCKED);
    }

    public static function invalidInterval(): self
    {
        return new self('Nilai interval harus 1 sampai 100 untuk semua jenis interval selain "sekali saja".', self::REASON_INVALID_INTERVAL);
    }

    public static function basisRequired(): self
    {
        return new self('Basis hitung (tenggat atau tanggal bayar) wajib untuk semua jenis interval selain "sekali saja".', self::REASON_BASIS_REQUIRED);
    }

    public static function inactive(): self
    {
        return new self('Item Anak nonaktif tidak dapat dituntaskan; aktifkan dulu (BR-65: nonaktif menghentikan pemantauan tenggat).', self::REASON_INACTIVE);
    }

    /**
     * @param  string  $field  kolom formulir yang menampung galatnya (paid_date atau due_date)
     */
    public static function dateOutOfRange(string $field): self
    {
        return new self('Tanggal hasil perhitungan berada di luar rentang yang didukung (1 Januari 2000 sampai 31 Desember 2099).', self::REASON_DATE_OUT_OF_RANGE, $field);
    }

    /**
     * Kolom formulir yang menampung galatnya.
     */
    public function field(): string
    {
        return match ($this->reason) {
            self::REASON_TYPE_UNSUPPORTED => 'type',
            self::REASON_ALREADY_SETTLED, self::REASON_PAID_IN_FUTURE => 'paid_date',
            self::REASON_STALE_PERIOD => 'period_due_date',
            self::REASON_DUE_DATE_LOCKED => 'due_date',
            self::REASON_INVALID_INTERVAL => 'interval_value',
            self::REASON_BASIS_REQUIRED => 'interval_basis',
            self::REASON_INACTIVE => 'paid_date',
            self::REASON_DATE_OUT_OF_RANGE => $this->errorField ?? 'due_date',
            default => 'asset',
        };
    }

    /**
     * Kunci teks di `lang/id/validation.php` untuk ditampilkan ke pengguna.
     */
    public function translationKey(): string
    {
        return $this->reason === null
            ? 'validation.custom.child_item.rejected'
            : "validation.custom.child_item.{$this->reason}";
    }

    /**
     * Galat validasi untuk layar; pesan pengecualian hanya untuk log.
     */
    public function toValidationException(): ValidationException
    {
        return ValidationException::withMessages([$this->field() => __($this->translationKey())]);
    }
}
