<?php

namespace App\Exceptions;

use DomainException;

/**
 * Penolakan perubahan status aset (BR-19, BR-20, BR-165, checkpoint 4.4a).
 *
 * Pesan pengecualian (Indonesia, boleh memuat nomor BR) hanya untuk log dan
 * pengembang. Yang tampil ke pengguna adalah teks dari `lang/id/validation.php`
 * yang dipetakan lewat {@see self::$reason}; jangan pernah menampilkan
 * `getMessage()` ke layar (ADR-0010).
 */
class AssetStatusException extends DomainException
{
    public const REASON_SAME_STATUS = 'same_status';

    public const REASON_TARGET_INACTIVE = 'target_inactive';

    public const REASON_OWNED_BY_PROCESS_TARGET = 'owned_by_process_target';

    public const REASON_OWNED_BY_PROCESS_SOURCE = 'owned_by_process_source';

    public const REASON_NOTE_REQUIRED = 'note_required';

    /** Aset dalam PO aktif (BR-137, K-2): status tidak boleh diubah MANUAL; hanya jalur manual yang diperiksa. */
    public const REASON_IN_ACTIVE_PURCHASE_ORDER = 'in_active_purchase_order';

    /**
     * @param  string|null  $reason  salah satu konstanta REASON_*; null bila
     *                               bukan penolakan yang bisa ditampilkan ke pengguna
     */
    public function __construct(string $message, public readonly ?string $reason = null)
    {
        parent::__construct($message);
    }

    public static function sameStatus(string $name): self
    {
        return new self("Aset sudah berstatus [{$name}]; pilih status yang berbeda.", self::REASON_SAME_STATUS);
    }

    public static function targetUnavailable(string $name): self
    {
        return new self("Status [{$name}] tidak aktif atau sudah dibuang, tidak dapat dipilih.", self::REASON_TARGET_INACTIVE);
    }

    public static function targetOwnedByProcess(string $name): self
    {
        return new self("Status [{$name}] hanya dipasang oleh proses resminya (audit, penghapusan, hibah, atau penggantian), tidak dapat dipilih manual.", self::REASON_OWNED_BY_PROCESS_TARGET);
    }

    public static function sourceOwnedByProcess(string $name): self
    {
        return new self("Aset berstatus [{$name}], yang dipegang proses resminya; status tidak dapat diubah manual dari sini (BR-165).", self::REASON_OWNED_BY_PROCESS_SOURCE);
    }

    public static function inActivePurchaseOrder(string $assetId): self
    {
        return new self("Aset [{$assetId}] berada dalam Purchase Order aktif; status tidak dapat diubah manual (BR-137, G-71).", self::REASON_IN_ACTIVE_PURCHASE_ORDER);
    }

    /**
     * Teks untuk pengguna dari satu alasan larangan (sama dengan pesan galat 422); dipakai layar yang
     * menampilkan alasan sebelum pengguna mencoba.
     */
    public static function messageFor(string $reason): string
    {
        return __("validation.custom.status_id.{$reason}");
    }

    public static function noteRequired(): self
    {
        return new self('Catatan wajib diisi untuk perubahan status manual.', self::REASON_NOTE_REQUIRED);
    }

    public static function guardedColumn(string $column): self
    {
        return new self("Kolom [{$column}] aset hanya boleh berubah lewat proses transaksi resminya (BR-19); tidak ada edit langsung.");
    }

    /**
     * Kolom formulir yang menampung galatnya.
     */
    public function field(): string
    {
        return $this->reason === self::REASON_NOTE_REQUIRED ? 'note' : 'status_id';
    }

    /**
     * Kunci teks di `lang/id/validation.php` untuk ditampilkan ke pengguna.
     */
    public function translationKey(): string
    {
        return $this->reason === null
            ? 'validation.custom.status_id.rejected'
            : "validation.custom.{$this->field()}.{$this->reason}";
    }
}
