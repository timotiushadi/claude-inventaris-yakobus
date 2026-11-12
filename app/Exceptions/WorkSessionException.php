<?php

namespace App\Exceptions;

use App\Support\Portal\PortalPaths;
use DomainException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Penolakan penulis Sesi Kerja Vendor (ADR-0013, G-198..G-202, checkpoint 6.7a).
 *
 * Pesan pengecualian (Indonesia) hanya untuk log dan pengembang; teks untuk pengguna dipilih lewat
 * {@see self::$reason} dari `ui.work_session.errors.*` (ADR-0010). Pengecualian tanpa `reason` adalah jalur kode yang
 * salah (penjaga model atau builder, pemanggil keliru), bukan isian pengguna: ia tidak dirender khusus dan dicatat
 * sebagai galat biasa. KONTEKS LOG TIDAK PERNAH MEMUAT TOKEN (ADR-0013 butir 4, 11): hanya id sesi dan id PO.
 *
 * Dua perlakuan sepola {@see AssetLoanException}: konflik ({@see self::CONFLICT_REASONS}, data sudah berubah di bawah
 * pengguna) dijawab 409 JSON `{message, reason}`; larangan dijawab galat validasi 422. Rute 6.7a menjawab JSON untuk permintaan `Accept: application/json`; tanpa header itu validasi 422 menjadi redirect (tanpa token di mana pun).
 */
class WorkSessionException extends DomainException
{
    public const REASON_PO_STATUS_NOT_ALLOWED = 'po_status_not_allowed';

    public const REASON_SESSION_ALREADY_OPEN = 'session_already_open';

    public const REASON_SESSION_CLOSED = 'session_closed';

    /** Mitra bukan Vendor/Keduanya, nonaktif, atau dibuang (Q9: hanya untuk sesi BARU); 422. */
    public const REASON_MITRA_UNAVAILABLE = 'mitra_unavailable';

    /**
     * Penolakan berupa konflik data basi (409).
     */
    public const CONFLICT_REASONS = [
        self::REASON_PO_STATUS_NOT_ALLOWED,
        self::REASON_SESSION_ALREADY_OPEN,
        self::REASON_SESSION_CLOSED,
    ];

    /**
     * @param  string|null  $reason  salah satu konstanta REASON_*; null bila bukan penolakan yang tampil ke pengguna
     * @param  string|null  $purchaseOrderId  PO terkait (untuk log)
     * @param  string|null  $workSessionId  sesi terkait (untuk log)
     */
    public function __construct(
        string $message,
        public readonly ?string $reason = null,
        public readonly ?string $purchaseOrderId = null,
        public readonly ?string $workSessionId = null,
    ) {
        parent::__construct($message);
    }

    public static function poStatusNotAllowed(string $purchaseOrderId, string $status): self
    {
        return new self("PO [{$purchaseOrderId}] berstatus [{$status}]; sesi kerja vendor hanya untuk Terbit atau Dalam Pengerjaan (DA-13-1).", self::REASON_PO_STATUS_NOT_ALLOWED, $purchaseOrderId);
    }

    public static function sessionAlreadyOpen(string $purchaseOrderId): self
    {
        return new self("PO [{$purchaseOrderId}] sudah punya sesi kerja vendor yang terbuka (G-202).", self::REASON_SESSION_ALREADY_OPEN, $purchaseOrderId);
    }

    public static function sessionClosed(string $workSessionId, ?string $purchaseOrderId = null): self
    {
        return new self("Sesi kerja [{$workSessionId}] sudah ditutup; penutupan bersifat akhir (BR-47).", self::REASON_SESSION_CLOSED, $purchaseOrderId, $workSessionId);
    }

    public static function mitraUnavailable(string $purchaseOrderId, string $mitraId): self
    {
        return new self("Mitra [{$mitraId}] pada PO [{$purchaseOrderId}] tidak layak menerima sesi baru: bukan Vendor/Keduanya, nonaktif, atau dibuang (Q9).", self::REASON_MITRA_UNAVAILABLE, $purchaseOrderId);
    }

    public static function notInTransaction(string $method): self
    {
        return new self("[{$method}] hanya boleh dipanggil di dalam transaksi dengan sesi yang sudah terkunci (ADR-0013 butir 18).");
    }

    public static function tokenHashInvalid(): self
    {
        return new self('Sidik token harus 64 karakter heksadesimal huruf kecil (SHA-256); teks token tidak pernah disimpan (ADR-0013 butir 4).');
    }

    public static function definitionImmutable(string $column): self
    {
        return new self("Kolom [{$column}] sesi kerja tidak dapat diubah setelah sesi dibuat.");
    }

    public static function guardedColumn(string $column): self
    {
        return new self("Kolom [{$column}] sesi kerja hanya boleh berubah lewat WorkSessionManager (ADR-0013 butir 18).");
    }

    public static function alreadyClosed(): self
    {
        return new self('Sesi kerja sudah ditutup; tidak ada kolom yang boleh berubah lagi dan sesi tidak dapat dibuka ulang (BR-47).');
    }

    public static function alreadyStarted(): self
    {
        return new self('first_work_at hanya diisi SEKALI (ADR-0013 butir 18); nilai yang sudah terisi tidak boleh ditulis ulang.');
    }

    public static function closeIncomplete(): self
    {
        return new self('Penutupan sesi wajib mengisi closed_at dan closed_reason bersama dan mengosongkan open_purchase_order_id.');
    }

    public static function slotInvalid(): self
    {
        return new self('open_purchase_order_id harus sama dengan purchase_order_id saat sesi dibuat dan hanya boleh berubah menjadi kosong saat ditutup.');
    }

    public static function unknownUnlockColumn(string $column): self
    {
        return new self("Kolom [{$column}] sesi kerja bukan kolom terjaga; tidak dapat dibuka.");
    }

    public static function tenantMismatch(): self
    {
        return new self('Tenant sesi kerja harus sama dengan tenant PO (ADR-0001).');
    }

    public static function cannotDelete(): self
    {
        return new self('Sesi kerja tidak dapat dihapus; ditutup, bukan dihapus (BR-47).');
    }

    public static function bulkWriteRejected(): self
    {
        return new self('Ubah/hapus massal sesi kerja ditolak; gunakan WorkSessionManager.');
    }

    /**
     * Teks untuk pengguna dari satu alasan.
     */
    public static function messageFor(string $reason): string
    {
        return __("ui.work_session.errors.{$reason}");
    }

    /**
     * Galat validasi (422) dengan pesan pengguna.
     */
    public function toValidationException(): ValidationException
    {
        return ValidationException::withMessages(['work_session' => self::messageFor((string) $this->reason)]);
    }

    /**
     * Penolakan yang ditangani dengan benar bukan galat: satu baris INFO tanpa token, lalu `true` (sudah ditangani).
     * Tanpa `reason`, `false` agar tetap tercatat sebagai galat.
     */
    public function report(): bool
    {
        if ($this->reason === null) {
            return false;
        }

        Log::info($this->getMessage(), ['reason' => $this->reason, 'purchase_order_id' => $this->purchaseOrderId, 'work_session_id' => $this->workSessionId]);

        return true;
    }

    /**
     * Konflik = 409 JSON `{message, reason}`; larangan = galat validasi 422 lewat handler. Tanpa `reason` = null.
     */
    public function render(Request $request): ?Response
    {
        // Jalur Portal Vendor (6.8b, MAJOR-1): pengecualian ini tidak pernah merender dirinya di portal (teks `ui`, pengalihan
        // `back()` dengan input lama ke cookie sesi portal); `PortalErrorRenderer` menjawabnya 500 `server_error`. Penulis memakai
        // `PortalWriteResponder`, yang memetakan alasan sesuai kontrak.
        if (PortalPaths::matches($request)) {
            return null;
        }

        if ($this->reason === null) {
            return null;
        }

        if (! in_array($this->reason, self::CONFLICT_REASONS, true)) {
            return app(ExceptionHandler::class)->render($request, $this->toValidationException());
        }

        return response()->json(['message' => self::messageFor($this->reason), 'reason' => $this->reason], 409);
    }
}
