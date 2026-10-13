<?php

namespace App\Exceptions;

use App\Support\Transfers\InterTenantGrantor;
use DomainException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Penolakan proses Hibah Antar Tenant sisi asal (BR-145, BR-154, BR-175, ADR-0012, G-171
 * sampai G-173), checkpoint 5.6a. Sepola {@see AssetLoanException}: pesan pengecualian
 * (Indonesia) hanya untuk log dan pengembang; teks untuk pengguna dipilih lewat {@see self::$reason}
 * dari `lang/id/validation.php` (`custom.inter_tenant_grant.*`) dan `lang/id/ui.php`
 * (`inter_tenant_grant.flash.*`). Pengecualian tanpa `reason` pertanda jalur kode yang salah.
 *
 * Dua perlakuan: KONFLIK ({@see self::CONFLICT_REASONS}: data sudah berubah di bawah pengguna)
 * dijawab 409 untuk JSON dan toast info untuk Inertia; larangan dan isian salah dijawab galat
 * validasi 422 pada kolom yang relevan. Keduanya penolakan yang ditangani dengan benar.
 */
class InterTenantGrantException extends DomainException
{
    /** Hibah aktif lain untuk aset yang sama (juga hasil UNIQUE `open_grant_asset_id`, lapis terakhir). */
    public const REASON_GRANT_ALREADY_OPEN = 'grant_already_open';

    /** BA final sudah diunggah / catatan sudah lewat Diajukan. */
    public const REASON_GRANT_ALREADY_CLOSED = 'grant_already_closed';

    public const REASON_GRANT_ALREADY_CANCELLED = 'grant_already_cancelled';

    /** Aset berstatus Dihapus, Nonaktif (Diganti), atau Dalam Proses Penghapusan. */
    public const REASON_STATUS_NOT_GRANTABLE = 'status_not_grantable';

    public const REASON_ALREADY_GRANTED = 'already_granted';

    public const REASON_ON_LOAN = 'on_loan';

    public const REASON_IN_ACTIVE_PURCHASE_ORDER = 'in_active_purchase_order';

    /** Tenant tujuan nonaktif/terhapus lunak/tidak ada; hanya saat diajukan. */
    public const REASON_TARGET_TENANT_UNAVAILABLE = 'target_tenant_unavailable';

    public const REASON_SAME_TENANT = 'same_tenant';

    /** Tanggal perolehan tidak lengkap (mis. aset impor hanya tahun). */
    public const REASON_ACQUISITION_DATE_INCOMPLETE = 'acquisition_date_incomplete';

    public const REASON_BA_NUMBER_REQUIRED = 'ba_number_required';

    public const REASON_DOCUMENT_REQUIRED = 'document_required';

    public const REASON_CANCEL_REASON_REQUIRED = 'cancel_reason_required';

    /** Alasan batal terlalu panjang (maks {@see self::CANCEL_REASON_MAX}). */
    public const REASON_CANCEL_REASON_TOO_LONG = 'cancel_reason_too_long';

    public const CANCEL_REASON_MAX = 1000;

    /**
     * Sisi TUJUAN (Terima Hibah, checkpoint 5.6b): catatan belum atau tidak lagi menunggu diterima
     * (masih Diajukan, atau Dibatalkan). Konflik data basi.
     */
    public const REASON_NOT_AWAITING_RECEIPT = 'grant_not_awaiting_receipt';

    /** Hibah sudah diterima (Selesai), juga hasil UNIQUE `to_asset_id`/langkah `terbit_di_tujuan` (lapis terakhir). */
    public const REASON_ALREADY_RECEIVED = 'grant_already_received';

    /** Tenant penerima (tenant aktif) sedang nonaktif: hibah menunggu (G-171 butir 9). */
    public const REASON_RECEIVER_TENANT_INACTIVE = 'receiver_tenant_inactive';

    /**
     * Alasan dari {@see InterTenantGrantor::blockingReason()}: aturan
     * larangan tentang aset dan tujuan, bukan isian.
     */
    public const BLOCKING_REASONS = [
        self::REASON_GRANT_ALREADY_OPEN,
        self::REASON_STATUS_NOT_GRANTABLE,
        self::REASON_ALREADY_GRANTED,
        self::REASON_ON_LOAN,
        self::REASON_IN_ACTIVE_PURCHASE_ORDER,
        self::REASON_TARGET_TENANT_UNAVAILABLE,
        self::REASON_SAME_TENANT,
        self::REASON_ACQUISITION_DATE_INCOMPLETE,
    ];

    /**
     * Penolakan yang berupa konflik data basi (409 / toast info).
     */
    public const CONFLICT_REASONS = [
        self::REASON_GRANT_ALREADY_OPEN,
        self::REASON_GRANT_ALREADY_CLOSED,
        self::REASON_GRANT_ALREADY_CANCELLED,
        self::REASON_NOT_AWAITING_RECEIPT,
        self::REASON_ALREADY_RECEIVED,
    ];

    /**
     * @param  string|null  $reason  salah satu konstanta REASON_*; null bila bukan penolakan yang bisa ditampilkan
     * @param  string|null  $assetId  aset yang ditolak
     * @param  string|null  $transferId  catatan Buku yang dituju
     */
    public function __construct(
        string $message,
        public readonly ?string $reason = null,
        public readonly ?string $assetId = null,
        public readonly ?string $transferId = null,
    ) {
        parent::__construct($message);
    }

    /**
     * Pengecualian untuk salah satu alasan larangan dari `blockingReason()`.
     */
    public static function forBlockingReason(string $reason, string $assetId, ?string $transferId = null): self
    {
        if (! in_array($reason, self::BLOCKING_REASONS, true)) {
            return new self("Alasan larangan hibah [{$reason}] tidak dikenal untuk aset [{$assetId}].", null, $assetId, $transferId);
        }

        return new self("Aset [{$assetId}] tidak dapat dihibahkan: {$reason} (ADR-0012, G-171).", $reason, $assetId, $transferId);
    }

    public static function grantAlreadyOpen(string $assetId): self
    {
        return new self("Aset [{$assetId}] sudah punya hibah aktif; satu aset paling banyak satu hibah aktif (G-172).", self::REASON_GRANT_ALREADY_OPEN, $assetId);
    }

    public static function alreadyClosed(string $transferId): self
    {
        return new self("Catatan Buku [{$transferId}] sudah lewat tahap Diajukan (BA final sudah diunggah); tidak dapat diproses lagi.", self::REASON_GRANT_ALREADY_CLOSED, null, $transferId);
    }

    public static function alreadyCancelled(string $transferId): self
    {
        return new self("Catatan Buku [{$transferId}] sudah dibatalkan; tidak dapat diproses lagi.", self::REASON_GRANT_ALREADY_CANCELLED, null, $transferId);
    }

    public static function notAwaitingReceipt(string $transferId): self
    {
        return new self("Catatan Buku [{$transferId}] tidak sedang menunggu diterima (hanya status Ditutup di Asal yang dapat diterima).", self::REASON_NOT_AWAITING_RECEIPT, null, $transferId);
    }

    public static function alreadyReceived(string $transferId): self
    {
        return new self("Catatan Buku [{$transferId}] sudah diterima (Selesai); tidak dapat diterima lagi.", self::REASON_ALREADY_RECEIVED, null, $transferId);
    }

    public static function receiverTenantInactive(string $transferId): self
    {
        return new self("Tenant tujuan catatan [{$transferId}] sedang nonaktif; hibah menunggu sampai tenant aktif lagi (G-171 butir 9).", self::REASON_RECEIVER_TENANT_INACTIVE, null, $transferId);
    }

    public static function notDestinationTenant(string $transferId): self
    {
        return new self("Tenant aktif bukan tenant tujuan catatan [{$transferId}]; proses sisi tujuan ditolak (ADR-0012 butir 5).", null, null, $transferId);
    }

    public static function baNumberRequired(string $transferId): self
    {
        return new self("Nomor BA wajib diisi untuk catatan [{$transferId}].", self::REASON_BA_NUMBER_REQUIRED, null, $transferId);
    }

    public static function documentRequired(string $transferId): self
    {
        return new self("Berkas BA final wajib untuk catatan [{$transferId}].", self::REASON_DOCUMENT_REQUIRED, null, $transferId);
    }

    public static function cancelReasonRequired(string $transferId): self
    {
        return new self("Alasan batal wajib untuk catatan [{$transferId}].", self::REASON_CANCEL_REASON_REQUIRED, null, $transferId);
    }

    public static function cancelReasonTooLong(string $transferId): self
    {
        return new self('Alasan batal melebihi '.self::CANCEL_REASON_MAX." karakter untuk catatan [{$transferId}].", self::REASON_CANCEL_REASON_TOO_LONG, null, $transferId);
    }

    public static function notAGrant(string $transferId): self
    {
        return new self("Catatan Buku [{$transferId}] bukan Hibah; Grantor hanya memproses Hibah.", null, null, $transferId);
    }

    public static function notOriginTenant(string $transferId): self
    {
        return new self("Tenant aktif bukan tenant asal catatan [{$transferId}]; proses sisi asal ditolak (ADR-0012 butir 5).", null, null, $transferId);
    }

    /**
     * Teks untuk pengguna dari satu alasan.
     */
    public static function messageFor(string $reason): string
    {
        return __("validation.custom.inter_tenant_grant.{$reason}");
    }

    /**
     * Kolom formulir yang menampung galatnya.
     */
    public function field(): string
    {
        return match ($this->reason) {
            self::REASON_TARGET_TENANT_UNAVAILABLE, self::REASON_SAME_TENANT => 'to_tenant_id',
            self::REASON_BA_NUMBER_REQUIRED => 'ba_number',
            self::REASON_DOCUMENT_REQUIRED => 'document',
            self::REASON_CANCEL_REASON_REQUIRED, self::REASON_CANCEL_REASON_TOO_LONG => 'cancel_reason',
            self::REASON_RECEIVER_TENANT_INACTIVE => 'incoming',
            default => 'asset',
        };
    }

    public function translationKey(): string
    {
        return $this->reason === null
            ? 'validation.custom.inter_tenant_grant.rejected'
            : "validation.custom.inter_tenant_grant.{$this->reason}";
    }

    public function toValidationException(): ValidationException
    {
        return ValidationException::withMessages([$this->field() => __($this->translationKey())]);
    }

    /**
     * Penolakan yang ditangani dengan benar bukan galat: INFO, lalu `true` ("sudah ditangani").
     * Tanpa `reason`, `false` agar tetap tercatat sebagai galat.
     */
    public function report(): bool
    {
        if ($this->reason === null) {
            return false;
        }

        Log::info($this->getMessage(), ['reason' => $this->reason, 'asset_id' => $this->assetId, 'transfer_id' => $this->transferId]);

        return true;
    }

    /**
     * Konflik: JSON 409; Inertia toast info dan kembali. Larangan dan isian salah: galat
     * validasi lewat handler.
     */
    public function render(Request $request): ?Response
    {
        if ($this->reason === null) {
            return null;
        }

        if (! in_array($this->reason, self::CONFLICT_REASONS, true)) {
            return app(ExceptionHandler::class)->render($request, $this->toValidationException());
        }

        $message = __('ui.inter_tenant_grant.flash.'.$this->reason);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'reason' => $this->reason], 409);
        }

        Inertia::flash('toast', ['type' => 'info', 'message' => $message]);

        return back(fallback: route('transfer-ledger.index'));
    }
}
