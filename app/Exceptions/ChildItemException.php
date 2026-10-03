<?php

namespace App\Exceptions;

use DomainException;
use Illuminate\Validation\ValidationException;

/**
 * Penolakan perubahan Item Anak yang melanggar aturan model atau aturan
 * penulisnya (BR-34, BR-35, BR-63..BR-68, checkpoint 4.5a dan 4.5b).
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

    public const REASON_COMPONENT_LOCKED = 'component_locked';

    public const REASON_UNIT_UNAVAILABLE = 'unit_unavailable';

    public const REASON_QUANTITY_INVALID = 'quantity_invalid';

    public const REASON_STATUS_UNAVAILABLE = 'status_unavailable';

    public const REASON_SAME_STATUS = 'same_status';

    public const REASON_TARGET_UNAVAILABLE = 'target_unavailable';

    public const REASON_TARGET_OWNED_BY_PROCESS = 'target_owned_by_process';

    public const REASON_STALE_STATUS = 'stale_status';

    public const REASON_NOTE_REQUIRED = 'note_required';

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
        return new self('Item Anak tidak dapat dihapus permanen: riwayatnya hanya-tambah (BR-65). Tipe A dinonaktifkan lewat `is_active`.');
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

    /**
     * @param  string  $type  tipe baris yang salah untuk jalur ini
     * @param  string|null  $field  kolom formulir yang menampung galatnya (bawaan `type`)
     */
    public static function typeUnsupported(string $type, ?string $field = null): self
    {
        return new self("Item Anak Tipe [{$type}] tidak didukung jalur ini: penuntasan hanya Tipe A, perubahan status hanya Tipe B.", self::REASON_TYPE_UNSUPPORTED, $field);
    }

    public static function componentLocked(string $status): self
    {
        return new self("Komponen berstatus [{$status}], yang dipegang proses resminya; komponen tidak dapat diubah manual (BR-68).", self::REASON_COMPONENT_LOCKED);
    }

    public static function unitUnavailable(): self
    {
        return new self('Satuan Hitung tidak ditemukan, tidak aktif, atau sudah dibuang; tidak dapat dipilih untuk komponen.', self::REASON_UNIT_UNAVAILABLE);
    }

    public static function quantityInvalid(): self
    {
        return new self('Jumlah komponen harus bilangan bulat 1 sampai 999.', self::REASON_QUANTITY_INVALID);
    }

    public static function statusUnavailable(): self
    {
        return new self('Status komponen tidak ditemukan, tidak aktif, atau sudah dibuang; tidak dapat dipilih.', self::REASON_STATUS_UNAVAILABLE);
    }

    public static function sameStatus(string $name): self
    {
        return new self("Komponen sudah berstatus [{$name}]; pilih status yang berbeda.", self::REASON_SAME_STATUS);
    }

    public static function targetUnavailable(string $name): self
    {
        return new self("Status [{$name}] tidak aktif atau sudah dibuang, tidak dapat dipilih.", self::REASON_TARGET_UNAVAILABLE);
    }

    /**
     * @param  string  $field  kolom formulir yang menampung galatnya
     */
    public static function targetOwnedByProcess(string $name, string $field = 'status_id'): self
    {
        return new self("Status [{$name}] hanya dipasang oleh proses resminya (audit, penghapusan, hibah, atau penggantian), tidak dapat dipilih manual.", self::REASON_TARGET_OWNED_BY_PROCESS, $field);
    }

    public static function staleStatus(string $expected, ?string $actual): self
    {
        return new self("Status komponen yang dilihat pemanggil [{$expected}] bukan status terkini [".($actual ?? 'kosong').']; kemungkinan sudah diubah oleh permintaan lain.', self::REASON_STALE_STATUS);
    }

    public static function noteRequired(): self
    {
        return new self('Catatan wajib diisi untuk perubahan status komponen manual.', self::REASON_NOTE_REQUIRED);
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
        return $this->errorField ?? match ($this->reason) {
            self::REASON_TYPE_UNSUPPORTED => 'type',
            self::REASON_UNIT_UNAVAILABLE => 'master_unit_id',
            self::REASON_QUANTITY_INVALID => 'quantity',
            self::REASON_STATUS_UNAVAILABLE => 'master_status_id',
            self::REASON_SAME_STATUS, self::REASON_TARGET_UNAVAILABLE, self::REASON_TARGET_OWNED_BY_PROCESS => 'status_id',
            // Status yang dilihat pengguna sudah basi: galat tingkat form (assertive), seperti stale_period 4.5a.
            self::REASON_STALE_STATUS => 'expected_status_id',
            self::REASON_NOTE_REQUIRED => 'note',
            self::REASON_ALREADY_SETTLED, self::REASON_PAID_IN_FUTURE => 'paid_date',
            self::REASON_STALE_PERIOD => 'period_due_date',
            self::REASON_DUE_DATE_LOCKED => 'due_date',
            self::REASON_INVALID_INTERVAL => 'interval_value',
            self::REASON_BASIS_REQUIRED => 'interval_basis',
            self::REASON_INACTIVE => 'paid_date',
            self::REASON_DATE_OUT_OF_RANGE => 'due_date',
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
