<?php

namespace App\Exceptions;

use App\Support\Portal\PortalPaths;
use App\Support\PurchaseOrders\Payments\PurchaseOrderPaymentRecorder;
use App\Support\PurchaseOrders\PurchaseOrderRules;
use DomainException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pembayaran PO (FR-13, G-196, Q-G6, Q-G7, checkpoint 6.11c). Dua jenis, sepola {@see VendorProposalException}:
 *  - Penjaga model (tanpa `reason`): jalur kode yang salah (penulis keliru, bukan keadaan pengguna); tetap tercatat sebagai galat.
 *  - Penolakan penulis {@see PurchaseOrderPaymentRecorder} (dengan `reason`): {@see self::CONFLICT_REASONS} = data usang atau keadaan
 *    berubah (Inertia 302 + toast info, JSON 409) dan {@see self::VALIDATION_REASONS} = isian tidak sah (Inertia 302 + `errors.*`,
 *    JSON 422 `{message, reason, errors}`).
 * Pesan pengecualian (Indonesia) hanya untuk log dan pengembang; teks pengguna dari `ui.purchase_order_payment.*` menurut `reason`.
 * Pesan TIDAK memuat catatan, alasan, atau jalur berkas.
 */
class PurchaseOrderPaymentException extends DomainException
{
    /** Hitungan baris pembayaran yang dikirim klien tidak sama dengan yang tersimpan (DA-6.11c-2). */
    public const REASON_STALE_PAYMENTS = 'stale_payments';

    /** Baris asal sudah punya baris pembatalan (Q-G7). */
    public const REASON_ALREADY_VOIDED = 'already_voided';

    /** Status PO tidak mengizinkan pencatatan (Q-G8: hanya Terbit, Dalam Pengerjaan, Selesai, Ditutup). */
    public const REASON_PAYMENT_NOT_ALLOWED = 'payment_not_allowed';

    /** Nominal bukan string desimal > 0 yang sah. */
    public const REASON_AMOUNT_INVALID = 'amount_invalid';

    /** Terbayar + nominal > total PO (Q-G6). */
    public const REASON_OVERPAYMENT = 'overpayment';

    /** Tanggal bayar tidak sah, di luar rentang, atau melewati hari ini WIB (DA-6.11c-3). */
    public const REASON_PAID_ON_INVALID = 'paid_on_invalid';

    public const REASON_NOTE_TOO_LONG = 'note_too_long';

    public const REASON_VOID_REASON_REQUIRED = 'void_reason_required';

    public const REASON_VOID_REASON_TOO_LONG = 'void_reason_too_long';

    /** Baris yang hendak dibatalkan adalah baris pembatalan (DA-6.11c-1: tanpa buka ulang). */
    public const REASON_NOT_VOIDABLE = 'not_voidable';

    /** Batas panjang catatan pembayaran dan alasan pembatalan. */
    public const NOTE_MAX = 1000;

    /** Penolakan berupa keadaan berubah (Inertia 302 + toast info, JSON 409). */
    public const CONFLICT_REASONS = [
        self::REASON_STALE_PAYMENTS,
        self::REASON_ALREADY_VOIDED,
        self::REASON_PAYMENT_NOT_ALLOWED,
    ];

    /** Penolakan isian, beserta isian yang dikenai galat. */
    public const VALIDATION_FIELDS = [
        self::REASON_AMOUNT_INVALID => 'amount',
        self::REASON_OVERPAYMENT => 'amount',
        self::REASON_PAID_ON_INVALID => 'paid_on',
        self::REASON_NOTE_TOO_LONG => 'note',
        self::REASON_VOID_REASON_REQUIRED => 'reason',
        self::REASON_VOID_REASON_TOO_LONG => 'reason',
        self::REASON_NOT_VOIDABLE => 'payment',
    ];

    /** Penolakan isian (kunci {@see self::VALIDATION_FIELDS}). */
    public const VALIDATION_REASONS = [
        self::REASON_AMOUNT_INVALID,
        self::REASON_OVERPAYMENT,
        self::REASON_PAID_ON_INVALID,
        self::REASON_NOTE_TOO_LONG,
        self::REASON_VOID_REASON_REQUIRED,
        self::REASON_VOID_REASON_TOO_LONG,
        self::REASON_NOT_VOIDABLE,
    ];

    /**
     * @param  string|null  $reason  salah satu konstanta REASON_*; null bila jalur kode yang salah (penjaga model)
     * @param  string|null  $remaining  sisa tagihan "x.yy" (hanya `overpayment`); dipakai untuk teks pengguna
     */
    public function __construct(string $message, public readonly ?string $reason = null, public readonly ?string $remaining = null)
    {
        parent::__construct($message);
    }

    public static function stalePayments(string $orderId): self
    {
        return new self("Hitungan baris pembayaran PO [{$orderId}] sudah berubah sejak halaman dibuka.", self::REASON_STALE_PAYMENTS);
    }

    public static function alreadyVoided(string $paymentId): self
    {
        return new self("Pembayaran [{$paymentId}] sudah dibatalkan; satu baris asal paling banyak satu pembatalan.", self::REASON_ALREADY_VOIDED);
    }

    public static function paymentNotAllowed(string $orderId): self
    {
        return new self("Status PO [{$orderId}] tidak mengizinkan pencatatan atau pembatalan pembayaran.", self::REASON_PAYMENT_NOT_ALLOWED);
    }

    public static function amountInvalid(): self
    {
        return new self('Nominal pembayaran harus string desimal lebih dari nol (paling banyak 12 digit bulat dan 2 desimal).', self::REASON_AMOUNT_INVALID);
    }

    /**
     * @param  string  $remaining  sisa tagihan "x.yy" saat penolakan (total PO dikurangi terbayar)
     */
    public static function overpayment(string $remaining): self
    {
        // Nominal TIDAK masuk pesan (getMessage() dicatat log); sisa tagihan hanya di properti `remaining` untuk teks pengguna (MINOR-4).
        return new self('Nominal melebihi sisa tagihan PO.', self::REASON_OVERPAYMENT, $remaining);
    }

    public static function paidOnInvalid(): self
    {
        return new self('Tanggal bayar harus Y-m-d yang sah, tahun 2000 sampai 2099, dan tidak melewati hari ini (WIB).', self::REASON_PAID_ON_INVALID);
    }

    public static function noteTooLong(): self
    {
        return new self('Catatan pembayaran melebihi '.self::NOTE_MAX.' karakter.', self::REASON_NOTE_TOO_LONG);
    }

    public static function voidReasonRequired(): self
    {
        return new self('Alasan pembatalan pembayaran wajib diisi.', self::REASON_VOID_REASON_REQUIRED);
    }

    public static function voidReasonTooLong(): self
    {
        return new self('Alasan pembatalan pembayaran melebihi '.self::NOTE_MAX.' karakter.', self::REASON_VOID_REASON_TOO_LONG);
    }

    public static function notVoidable(string $paymentId): self
    {
        return new self("Baris [{$paymentId}] adalah baris pembatalan dan tidak dapat dibatalkan lagi (Q-G7).", self::REASON_NOT_VOIDABLE);
    }

    public static function tenantMismatch(): self
    {
        return new self('Tenant pembayaran harus sama dengan tenant PO (ADR-0001).');
    }

    public static function invalidShape(string $detail): self
    {
        return new self("Bentuk baris pembayaran tidak sah: {$detail}.");
    }

    public static function voidTargetMismatch(): self
    {
        return new self('Baris pembatalan harus menunjuk baris pembayaran milik PO dan tenant yang sama, dan baris asal tidak boleh baris pembatalan.');
    }

    /**
     * Teks pengguna untuk penolakan isian (`ui.purchase_order_payment.errors.{reason}`); `overpayment` memuat sisa tagihan dalam Rupiah.
     */
    public function userMessage(): string
    {
        $key = 'ui.purchase_order_payment.errors.'.$this->reason;

        return match ($this->reason) {
            self::REASON_OVERPAYMENT => __($key, ['remaining' => PurchaseOrderRules::formatRupiah($this->remaining ?? '0.00')]),
            self::REASON_NOTE_TOO_LONG, self::REASON_VOID_REASON_TOO_LONG => __($key, ['max' => self::NOTE_MAX]),
            default => __($key),
        };
    }

    /**
     * Isian yang dikenai galat bagi penolakan isian; null selain itu.
     */
    public function field(): ?string
    {
        return $this->reason === null ? null : (self::VALIDATION_FIELDS[$this->reason] ?? null);
    }

    /**
     * Penolakan yang ditangani dengan benar bukan galat: satu baris INFO berisi `reason` saja (tanpa catatan, alasan, atau nominal),
     * lalu `true`. Tanpa `reason` (penjaga model) `false` supaya tetap tercatat sebagai galat.
     */
    public function report(): bool
    {
        if ($this->reason === null) {
            return false;
        }

        Log::info($this->getMessage(), ['reason' => $this->reason]);

        return true;
    }

    /**
     * Konflik: JSON 409 `{message, reason}`, Inertia toast info lalu kembali. Isian tidak sah: Inertia 302 kembali + `errors.{isian}`,
     * JSON 422 `{message, reason, errors}`. Tanpa `reason` tidak dirender khusus.
     */
    public function render(Request $request): ?Response
    {
        // Jalur Portal Vendor: pengecualian ini tidak pernah merender dirinya di portal (pola MAJOR-1 opsi A).
        if (PortalPaths::matches($request)) {
            return null;
        }

        if ($this->reason === null) {
            return null;
        }

        $json = $request->expectsJson() && ! $request->header('X-Inertia');
        $field = $this->field();

        if ($field !== null) {
            $message = $this->userMessage();

            if ($json) {
                return response()->json(['message' => $message, 'reason' => $this->reason, 'errors' => [$field => [$message]]], 422);
            }

            return app(ExceptionHandler::class)->render($request, ValidationException::withMessages([$field => $message]));
        }

        $message = __('ui.purchase_order_payment.flash.'.$this->reason);

        if ($json) {
            return response()->json(['message' => $message, 'reason' => $this->reason], 409);
        }

        Inertia::flash('toast', ['type' => 'info', 'message' => $message]);

        return back();
    }
}
