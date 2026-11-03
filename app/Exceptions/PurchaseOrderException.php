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
 * Penolakan Purchase Order (FR-13, BR-51, BR-137, G-192..G-195), checkpoint 6.5a.
 *
 * Pesan pengecualian (Indonesia) hanya untuk log dan pengembang. Yang tampil ke pengguna adalah
 * teks dari `lang/id/validation.php` yang dipilih lewat {@see self::$reason}; jangan pernah
 * menampilkan `getMessage()` ke layar (ADR-0010). Pengecualian tanpa `reason` pertanda jalur kode
 * yang salah (penjaga model dan builder, atau pemanggil yang keliru): tidak dirender khusus dan
 * dicatat sebagai galat biasa.
 *
 * Dua perlakuan, sepola {@see AssetLoanException}: kelompok konflik ({@see self::CONFLICT_REASONS}:
 * data sudah berubah di bawah pengguna) dijawab 409 untuk JSON dan toast info untuk Inertia; larangan
 * dan isian salah dijawab galat validasi 422. Keduanya penolakan yang ditangani dengan benar.
 */
class PurchaseOrderException extends DomainException
{
    /** Nomor urut tahun itu sudah mencapai 9999 (G-194); penghitung tidak bergerak. */
    public const REASON_SEQUENCE_EXHAUSTED = 'sequence_exhausted';

    /** Pasangan status asal-tujuan di luar peta transisi `PurchaseOrderStatus::allowedNext()`. */
    public const REASON_TRANSITION_NOT_ALLOWED = 'transition_not_allowed';

    /** Salah satu aset sudah diklaim PO aktif lain (G-195); SELURUH PO ditolak, tanpa klaim sebagian. */
    public const REASON_ASSET_IN_ACTIVE_PO = 'asset_in_active_po';

    /** Himpunan baris PO berubah di bawah pemanggil sejak dibaca (snapshot sesudah kunci PO). */
    public const REASON_PO_CHANGED = 'po_changed';

    /** `expected_revision` tidak sama dengan revisi tersimpan (G-70 butir 3). */
    public const REASON_STALE_REVISION = 'stale_revision';

    /** PO sudah tidak Draft; isinya membeku (G-195, "Terbit membeku"). */
    public const REASON_NOT_DRAFT = 'not_draft';

    /** Mitra belum dipilih, bukan Vendor/Keduanya, nonaktif, atau sudah dibuang (D-3). */
    public const REASON_MITRA_UNAVAILABLE = 'mitra_unavailable';

    /** Aset tidak ditemukan di tenant aktif (tenant lain dan tidak ada tidak dibedakan, ADR-0001). */
    public const REASON_ASSET_UNAVAILABLE = 'asset_unavailable';

    /** Aset berstatus milik proses (Dihapus, Hilang, Dihibahkan, dst.) tidak boleh masuk PO (D-2). */
    public const REASON_ASSET_LOCKED = 'asset_locked';

    /** Isian yang seharusnya sudah ditolak FormRequest (jumlah baris, duplikat, harga, jumlah, jenis). */
    public const REASON_INVALID_INPUT = 'invalid_input';

    /**
     * Penolakan yang berupa konflik data basi, bukan isian salah (409 / toast info).
     */
    public const CONFLICT_REASONS = [
        self::REASON_ASSET_IN_ACTIVE_PO,
        self::REASON_PO_CHANGED,
        self::REASON_STALE_REVISION,
        self::REASON_NOT_DRAFT,
    ];

    /**
     * @param  string|null  $reason  salah satu konstanta REASON_*; null bila bukan penolakan yang bisa ditampilkan
     * @param  string|null  $purchaseOrderId  PO yang ditolak (log)
     * @param  string|null  $assetId  aset yang menyebabkan penolakan (log)
     */
    public function __construct(
        string $message,
        public readonly ?string $reason = null,
        public readonly ?string $purchaseOrderId = null,
        public readonly ?string $assetId = null,
    ) {
        parent::__construct($message);
    }

    public static function sequenceExhausted(string $type, int $year): self
    {
        return new self("Nomor urut PO [{$type}] tahun {$year} sudah mencapai 9999; tidak dapat menerbitkan nomor baru (G-194).", self::REASON_SEQUENCE_EXHAUSTED);
    }

    public static function transitionNotAllowed(string $purchaseOrderId, string $from, string $to): self
    {
        return new self("PO [{$purchaseOrderId}] tidak boleh berpindah dari [{$from}] ke [{$to}] (peta transisi PurchaseOrderStatus).", self::REASON_TRANSITION_NOT_ALLOWED, $purchaseOrderId);
    }

    public static function assetInActivePurchaseOrder(?string $purchaseOrderId, string $assetId): self
    {
        $subject = $purchaseOrderId === null ? 'Draft PO baru' : "PO [{$purchaseOrderId}]";

        return new self("Aset [{$assetId}] sudah berada dalam PO aktif lain; {$subject} ditolak seluruhnya (G-195).", self::REASON_ASSET_IN_ACTIVE_PO, $purchaseOrderId, $assetId);
    }

    public static function purchaseOrderChanged(string $purchaseOrderId): self
    {
        return new self("Baris PO [{$purchaseOrderId}] berubah sejak dibaca; transisi dibatalkan.", self::REASON_PO_CHANGED, $purchaseOrderId);
    }

    public static function staleRevision(string $purchaseOrderId): self
    {
        return new self("Revisi PO [{$purchaseOrderId}] tidak sama dengan yang diharapkan pemanggil (G-70 butir 3).", self::REASON_STALE_REVISION, $purchaseOrderId);
    }

    public static function notDraft(string $purchaseOrderId): self
    {
        return new self("PO [{$purchaseOrderId}] bukan Draft; isinya membeku (G-195).", self::REASON_NOT_DRAFT, $purchaseOrderId);
    }

    public static function mitraUnavailable(string $mitraId): self
    {
        return new self("Mitra [{$mitraId}] tidak ada, bukan Vendor/Keduanya, nonaktif, atau sudah dibuang (D-3).", self::REASON_MITRA_UNAVAILABLE);
    }

    public static function assetUnavailable(string $assetId): self
    {
        return new self("Aset [{$assetId}] tidak ditemukan di tenant aktif.", self::REASON_ASSET_UNAVAILABLE, null, $assetId);
    }

    public static function assetLocked(string $assetId): self
    {
        return new self("Aset [{$assetId}] berstatus milik proses; tidak boleh masuk PO (D-2).", self::REASON_ASSET_LOCKED, null, $assetId);
    }

    public static function invalidInput(string $why): self
    {
        return new self("Isian PO tidak sah: {$why}.", self::REASON_INVALID_INPUT);
    }

    public static function tenantMismatch(): self
    {
        return new self('Tenant PO, baris PO, event, dan aset harus sama (ADR-0001); Mitra adalah master bersama tanpa tenant.');
    }

    public static function statusMissing(): self
    {
        return new self('Status awal PO wajib diisi (Draft); atribut status kosong atau tidak dikenal.');
    }

    public static function guardedColumn(string $column): self
    {
        return new self("Kolom [{$column}] PO hanya boleh berubah lewat PurchaseOrderLifecycle atau PurchaseOrderWriter (BR-137); tidak ada edit langsung.");
    }

    public static function definitionImmutable(string $column): self
    {
        return new self("Kolom [{$column}] PO tidak dapat diubah (jenis, nomor, dan tenant beku sejak Draft disimpan).");
    }

    public static function frozenAfterDraft(string $purchaseOrderId): self
    {
        return new self("PO [{$purchaseOrderId}] bukan Draft; isinya membeku dan hanya status yang boleh berubah lewat PurchaseOrderLifecycle (G-195).");
    }

    public static function unknownUnlockColumn(string $column): self
    {
        return new self("Kolom [{$column}] bukan kolom terjaga; tidak dapat dibuka.");
    }

    public static function itemFrozen(string $column): self
    {
        return new self("Kolom [{$column}] baris PO hanya boleh berubah lewat penulis resminya (PurchaseOrderWriter / PurchaseOrderLifecycle).");
    }

    public static function cannotDelete(): self
    {
        return new self('PO tidak dapat dihapus (BR-20); hanya dibatalkan lewat PurchaseOrderLifecycle.');
    }

    public static function itemCannotDelete(): self
    {
        return new self('Baris PO hanya boleh dibuang oleh PurchaseOrderWriter saat mengganti isi Draft.');
    }

    public static function bulkWriteRejected(): self
    {
        return new self('Ubah/hapus massal PO ditolak; gunakan PurchaseOrderWriter atau PurchaseOrderLifecycle.');
    }

    public static function numberOutsideTransaction(): self
    {
        return new self('Nomor PO hanya boleh diterbitkan di dalam transaksi (penghitung dikunci FOR UPDATE, G-194).');
    }

    public static function notInTransaction(): self
    {
        return new self('Inti PurchaseOrderLifecycle hanya boleh berjalan di dalam transaksi (kunci aset EKSKLUSIF harus dipegang sampai commit dan menjadi pernyataan pertama transaksi, G-235, G-245).');
    }

    /**
    public static function signedScanAlreadySet(string $purchaseOrderId): self
    {
        return new self("PO [{$purchaseOrderId}] sudah punya berkas bertanda tangan; berkas tidak dapat diganti (ST-P5). Koreksi = Batalkan PO lalu buat Draft baru.");
    }

     * Teks untuk pengguna dari satu alasan; sama persis dengan pesan galat 422.
     */
    public static function messageFor(string $reason): string
    {
        return __("validation.custom.purchase_order.{$reason}");
    }

    /**
     * Kolom formulir yang menampung galatnya.
     */
    public function field(): string
    {
        return match ($this->reason) {
            self::REASON_SEQUENCE_EXHAUSTED => 'po_type',
            self::REASON_MITRA_UNAVAILABLE => 'mitra_id',
            self::REASON_ASSET_UNAVAILABLE, self::REASON_ASSET_LOCKED, self::REASON_ASSET_IN_ACTIVE_PO, self::REASON_INVALID_INPUT => 'items',
            default => 'purchase_order',
        };
    }

    /**
     * Kunci teks di `lang/id/validation.php` untuk ditampilkan ke pengguna.
     */
    public function translationKey(): string
    {
        return $this->reason === null
            ? 'validation.custom.purchase_order.rejected'
            : "validation.custom.purchase_order.{$this->reason}";
    }

    public function toValidationException(): ValidationException
    {
        return ValidationException::withMessages([$this->field() => __($this->translationKey())]);
    }

    /**
     * Penolakan yang ditangani dengan benar bukan galat: dicatat satu baris tingkat INFO, lalu
     * `true` (sudah ditangani). Tanpa `reason` (salah jalur kode) `false` supaya tetap tercatat
     * sebagai galat.
     */
    public function report(): bool
    {
        if ($this->reason === null) {
            return false;
        }

        Log::info($this->getMessage(), ['reason' => $this->reason, 'purchase_order_id' => $this->purchaseOrderId, 'asset_id' => $this->assetId]);

        return true;
    }

    /**
     * Konflik: JSON mendapat 409; Inertia mendapat toast info dan kembali. Larangan dan isian
     * salah: galat validasi lewat handler.
     */
    public function render(Request $request): ?Response
    {
        if ($this->reason === null) {
            return null;
        }

        if (! in_array($this->reason, self::CONFLICT_REASONS, true)) {
            return app(ExceptionHandler::class)->render($request, $this->toValidationException());
        }

        $message = __('ui.purchase_order.flash.'.$this->reason);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'reason' => $this->reason], 409);
        }

        Inertia::flash('toast', ['type' => 'info', 'message' => $message]);

        return back();
    }
}
