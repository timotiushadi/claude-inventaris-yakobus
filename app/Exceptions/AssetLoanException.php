<?php

namespace App\Exceptions;

use DomainException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Penolakan peminjaman dan pengembalian aset (BR-131..BR-135, BR-148, G-85..G-87,
 * checkpoint 5.4a).
 *
 * Pesan pengecualian (Indonesia) hanya untuk log dan pengembang. Yang tampil
 * ke pengguna adalah teks dari `lang/id/validation.php` yang dipilih lewat
 * {@see self::$reason}; jangan pernah menampilkan `getMessage()` ke layar
 * (ADR-0010). Pengecualian tanpa `reason` pertanda jalur kode yang salah
 * (penjaga model dan builder, atau pemanggil yang keliru), bukan isian pengguna:
 * ia tidak dirender khusus dan dicatat sebagai galat biasa.
 *
 * Dua perlakuan, sepola {@see AssetTransferException} (G-100): kelompok konflik
 * ({@see self::CONFLICT_REASONS}: data sudah berubah di bawah pengguna) dijawab
 * 409 untuk JSON dan toast info untuk Inertia; larangan dan isian salah dijawab
 * galat validasi 422 pada kolom yang relevan. Keduanya penolakan yang ditangani
 * dengan benar, bukan galat sistem.
 */
class AssetLoanException extends DomainException
{
    public const REASON_ALREADY_ON_LOAN = 'already_on_loan';

    public const REASON_ALREADY_RETURNED = 'already_returned';

    public const REASON_STATUS_LOCKED = 'status_locked';

    public const REASON_IN_ACTIVE_PURCHASE_ORDER = 'in_active_purchase_order';

    /** Pesannya identik untuk tidak ada / milik tenant lain / nonaktif / dibuang (ADR-0001). */
    public const REASON_BORROWER_UNAVAILABLE = 'borrower_unavailable';

    /** Peminjam Internal yang tenant sasarannya nonaktif/terhapus lunak (G-168 butir 1); hanya pencatatan, bukan pengembalian. */
    public const REASON_INTERNAL_TENANT_INACTIVE = 'internal_tenant_inactive';

    public const REASON_LOAN_DATE_IN_FUTURE = 'loan_date_in_future';

    public const REASON_PLANNED_BEFORE_LOAN = 'planned_before_loan';

    public const REASON_RETURN_IN_FUTURE = 'return_in_future';

    public const REASON_RETURN_BEFORE_LOAN = 'return_before_loan';

    public const REASON_DATE_OUT_OF_RANGE = 'date_out_of_range';

    /**
     * Penolakan yang berupa konflik data basi, bukan isian salah (409 / toast info).
     */
    public const CONFLICT_REASONS = [
        self::REASON_ALREADY_ON_LOAN,
        self::REASON_ALREADY_RETURNED,
    ];

    /**
     * @param  string|null  $reason  salah satu konstanta REASON_*; null bila
     *                               bukan penolakan yang bisa ditampilkan ke pengguna
     * @param  string|null  $assetId  aset yang ditolak; dipakai log dan pengalihan ke Detail Aset
     * @param  string|null  $loanId  baris peminjaman yang hendak dikembalikan
     * @param  string|null  $field  kolom formulir pembawa galat (khusus `date_out_of_range`)
     */
    public function __construct(
        string $message,
        public readonly ?string $reason = null,
        public readonly ?string $assetId = null,
        public readonly ?string $loanId = null,
        public readonly ?string $field = null,
    ) {
        parent::__construct($message);
    }

    public static function alreadyOnLoan(string $assetId): self
    {
        return new self("Aset [{$assetId}] sudah tercatat sedang dipinjam (BR-131, G-86).", self::REASON_ALREADY_ON_LOAN, $assetId);
    }

    public static function alreadyReturned(string $assetId, string $loanId): self
    {
        return new self("Peminjaman [{$loanId}] aset [{$assetId}] sudah dikembalikan; pengembalian dicatat sekali (BR-133).", self::REASON_ALREADY_RETURNED, $assetId, $loanId);
    }

    public static function statusLocked(string $assetId): self
    {
        return new self("Aset [{$assetId}] berstatus yang mengunci transaksi; tidak dapat dipinjamkan (G-86).", self::REASON_STATUS_LOCKED, $assetId);
    }

    public static function inActivePurchaseOrder(string $assetId): self
    {
        return new self("Aset [{$assetId}] berada dalam Purchase Order aktif; tidak dapat dipinjamkan (BR-137, G-71, G-86).", self::REASON_IN_ACTIVE_PURCHASE_ORDER, $assetId);
    }

    public static function borrowerUnavailable(string $assetId, string $borrowerId): self
    {
        return new self("Peminjam [{$borrowerId}] untuk aset [{$assetId}] tidak ada, bukan milik tenant aset, nonaktif, atau sudah dibuang (BR-148).", self::REASON_BORROWER_UNAVAILABLE, $assetId);
    }

    public static function internalTenantInactive(string $assetId, string $borrowerId): self
    {
        return new self("Peminjam Internal [{$borrowerId}] untuk aset [{$assetId}] menunjuk tenant sasaran yang nonaktif atau terhapus; peminjaman baru ditolak (G-168 butir 1).", self::REASON_INTERNAL_TENANT_INACTIVE, $assetId);
    }

    public static function loanDateInFuture(string $assetId): self
    {
        return new self("Tanggal pinjam aset [{$assetId}] melewati hari ini menurut kalender WIB (G-87).", self::REASON_LOAN_DATE_IN_FUTURE, $assetId);
    }

    public static function plannedBeforeLoan(string $assetId): self
    {
        return new self("Tanggal rencana kembali aset [{$assetId}] sebelum tanggal pinjam (BR-131, G-87).", self::REASON_PLANNED_BEFORE_LOAN, $assetId);
    }

    public static function returnInFuture(string $assetId, string $loanId): self
    {
        return new self("Tanggal kembali peminjaman [{$loanId}] melewati hari ini menurut kalender WIB (G-87).", self::REASON_RETURN_IN_FUTURE, $assetId, $loanId);
    }

    public static function returnBeforeLoan(string $assetId, string $loanId): self
    {
        return new self("Tanggal kembali peminjaman [{$loanId}] sebelum tanggal pinjam (G-87).", self::REASON_RETURN_BEFORE_LOAN, $assetId, $loanId);
    }

    /**
     * Tanggal bukan `Y-m-d` yang ketat, bukan tanggal kalender nyata, atau di luar
     * 2000-01-01 sampai 2099-12-31 (FiscalCalendar). Kolom pembawanya ikut dibawa.
     */
    public static function dateOutOfRange(string $field, ?string $assetId = null, ?string $loanId = null): self
    {
        return new self("Tanggal pada kolom [{$field}] bukan tanggal kalender yang sah atau di luar rentang 2000-01-01 sampai 2099-12-31.", self::REASON_DATE_OUT_OF_RANGE, $assetId, $loanId, $field);
    }

    public static function tenantMismatch(): self
    {
        return new self('Tenant peminjaman harus sama dengan tenant aset dan tenant Peminjam (ADR-0001).');
    }

    public static function definitionImmutable(string $column): self
    {
        return new self("Kolom [{$column}] peminjaman tidak dapat diubah setelah dicatat (BR-20); hanya kolom pengembalian yang diisi, sekali.");
    }

    public static function guardedColumn(string $column): self
    {
        return new self("Kolom [{$column}] peminjaman hanya boleh diisi lewat AssetLoanReturner (BR-133); tidak ada edit langsung.");
    }

    public static function alreadyClosed(): self
    {
        return new self('Peminjaman ini sudah dikembalikan; kolom pengembalian diisi sekali dan tidak dapat diubah.');
    }

    public static function noReturnColumnChanged(): self
    {
        return new self('Pembaruan peminjaman tanpa kolom pengembalian ditolak (termasuk touch).');
    }

    public static function unknownUnlockColumn(string $column): self
    {
        return new self("Kolom [{$column}] bukan kolom pengembalian peminjaman; tidak dapat dibuka.");
    }

    public static function generatedColumn(string $column): self
    {
        return new self("Kolom [{$column}] adalah kolom turunan database dan tidak boleh ditulis.");
    }

    public static function cannotDelete(): self
    {
        return new self('Peminjaman tidak dapat dihapus (BR-20); catatan hanya-tambah.');
    }

    public static function bulkWriteRejected(): self
    {
        return new self('Ubah/hapus massal peminjaman ditolak; gunakan AssetLoanReturner.');
    }

    public static function emptyReturner(): self
    {
        return new self('Nama pengembali wajib diisi (setelah dipangkas); FormRequest seharusnya menolaknya lebih dulu.');
    }

    /**
     * Pengecualian untuk salah satu alasan dari `AssetLoanRecorder::blockingReason()`.
     */
    public static function forBlockingReason(string $reason, string $assetId): self
    {
        return match ($reason) {
            self::REASON_ALREADY_ON_LOAN => self::alreadyOnLoan($assetId),
            self::REASON_STATUS_LOCKED => self::statusLocked($assetId),
            self::REASON_IN_ACTIVE_PURCHASE_ORDER => self::inActivePurchaseOrder($assetId),
            default => new self("Alasan larangan [{$reason}] tidak dikenal untuk aset [{$assetId}].", null, $assetId),
        };
    }

    /**
     * Teks untuk pengguna dari satu alasan; sama persis dengan pesan galat 422,
     * dipakai layar yang menampilkan alasan sebelum pengguna mencoba.
     */
    public static function messageFor(string $reason): string
    {
        return __("validation.custom.asset_loan.{$reason}");
    }

    /**
     * Kolom formulir yang menampung galatnya.
     */
    public function field(): string
    {
        return match ($this->reason) {
            self::REASON_BORROWER_UNAVAILABLE, self::REASON_INTERNAL_TENANT_INACTIVE => 'borrower_id',
            self::REASON_LOAN_DATE_IN_FUTURE => 'loan_date',
            self::REASON_PLANNED_BEFORE_LOAN => 'planned_return_date',
            self::REASON_RETURN_IN_FUTURE, self::REASON_RETURN_BEFORE_LOAN => 'actual_return_date',
            self::REASON_DATE_OUT_OF_RANGE => $this->field ?? 'loan_date',
            default => 'asset',
        };
    }

    /**
     * Kunci teks di `lang/id/validation.php` untuk ditampilkan ke pengguna.
     */
    public function translationKey(): string
    {
        return $this->reason === null
            ? 'validation.custom.asset_loan.rejected'
            : "validation.custom.asset_loan.{$this->reason}";
    }

    /**
     * Galat validasi untuk layar; pesan pengecualian hanya untuk log.
     */
    public function toValidationException(): ValidationException
    {
        return ValidationException::withMessages([$this->field() => __($this->translationKey())]);
    }

    /**
     * Penolakan yang ditangani dengan benar bukan galat. Dicatat satu baris
     * tingkat INFO, lalu `true` dikembalikan: di Laravel `true` berarti
     * "sudah ditangani, jangan catat lagi", sedangkan `false` justru
     * melanjutkan ke pencatatan bawaan sebagai galat. Tanpa `reason` (salah
     * jalur kode) `false` dikembalikan supaya tetap tercatat sebagai galat.
     */
    public function report(): bool
    {
        if ($this->reason === null) {
            return false;
        }

        Log::info($this->getMessage(), ['reason' => $this->reason, 'asset_id' => $this->assetId, 'loan_id' => $this->loanId]);

        return true;
    }

    /**
     * Konflik ({@see self::CONFLICT_REASONS}): JSON mendapat 409 Conflict; Inertia
     * mendapat toast info dan kembali ke Detail Aset. Larangan dan isian salah:
     * galat validasi lewat handler (redirect kembali dengan galat untuk Inertia,
     * JSON 422 untuk API).
     */
    public function render(Request $request): ?Response
    {
        if ($this->reason === null) {
            return null;
        }

        if (! in_array($this->reason, self::CONFLICT_REASONS, true)) {
            return app(ExceptionHandler::class)->render($request, $this->toValidationException());
        }

        $message = __('ui.asset_loan.flash.'.$this->reason);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'reason' => $this->reason], 409);
        }

        Inertia::flash('toast', ['type' => 'info', 'message' => $message]);

        return $this->assetId !== null
            ? to_route('assets.show', $this->assetId)
            : back(fallback: route('assets.index'));
    }
}
