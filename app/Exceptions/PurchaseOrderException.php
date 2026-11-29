<?php

namespace App\Exceptions;

use App\Support\Portal\PortalPaths;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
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

    /** Aset sedang dipinjam (peminjaman terbuka atau `is_on_loan`); PO tidak boleh Terbit (DA-5). */
    public const REASON_ASSET_ON_LOAN = 'asset_on_loan';

    /** Aset punya hibah antar tenant yang masih berjalan; PO tidak boleh Terbit (DA-5). */
    public const REASON_ASSET_GRANT_OPEN = 'asset_grant_open';

    /** Berkas PO bertanda tangan tidak ada atau jalurnya bukan milik PO ini (6.6a). */
    public const REASON_SIGNED_SCAN_INVALID = 'signed_scan_invalid';

    /** Alasan batal kosong (Q5). */
    public const REASON_CANCEL_REASON_REQUIRED = 'cancel_reason_required';

    /** Alasan batal lebih dari {@see self::CANCEL_REASON_MAX} karakter (Q5). */
    public const REASON_CANCEL_REASON_TOO_LONG = 'cancel_reason_too_long';

    /** Panjang maksimum alasan batal (karakter, `mb_strlen` sesudah `trim`; pola InterTenantGrantException). */
    public const CANCEL_REASON_MAX = 1000;

    /** Selesai ditolak: kerja vendor belum cocok dengan isi PO atau ada aset yang kekurangan foto (BR-46, 6.11a). */
    public const REASON_CROSSCHECK_NOT_PASSED = 'crosscheck_not_passed';

    /** Selesai ditolak: PO masih punya Sesi Kerja Vendor yang terbuka (DA-6.11-1, 6.11a). */
    public const REASON_OPEN_SESSION = 'open_session';

    /** Terbitkan Draft Konfirmasi ditolak: PO bukan Selesai (6.11a). */
    public const REASON_CONFIRMATION_NOT_ALLOWED = 'confirmation_not_allowed';

    /** Draft Konfirmasi sudah pernah diterbitkan; tidak dapat diterbitkan lagi (isi-sekali, 6.11a). */
    public const REASON_CONFIRMATION_ALREADY_ISSUED = 'confirmation_already_issued';

    /** Tutup PO ditolak: Draft Konfirmasi belum diterbitkan (6.11a). */
    public const REASON_CONFIRMATION_NOT_ISSUED = 'confirmation_not_issued';

    /** Berkas Draft Konfirmasi bertanda tangan tidak ada atau jalurnya bukan milik PO ini (6.11a). */
    public const REASON_CONFIRMATION_SCAN_INVALID = 'confirmation_scan_invalid';

    /** Nama petugas M&E kosong (Q-G2 = A, 6.11a). */
    public const REASON_ME_NAME_REQUIRED = 'me_name_required';

    /** Nama petugas M&E lebih dari {@see self::ME_NAME_MAX} karakter (Q-G2 = A, 6.11a). */
    public const REASON_ME_NAME_TOO_LONG = 'me_name_too_long';

    /** Panjang maksimum nama petugas M&E (karakter, `mb_strlen` sesudah `trim`; kolom `confirmation_me_name` VARCHAR(100)). */
    public const ME_NAME_MAX = 100;

    /** Tutup PO ditolak: jadwal aset berubah sejak dialog dibuka, "Perbarui jadwal" dicentang (Q-I5 = A, 6.11e). */
    public const REASON_SCHEDULE_CHANGED = 'schedule_changed';

    /** Peta jadwal yang dikirim dialog Tutup salah bentuk (6.11e). */
    public const REASON_SCHEDULES_INVALID = 'schedules_invalid';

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
        self::REASON_TRANSITION_NOT_ALLOWED,
        self::REASON_CONFIRMATION_NOT_ALLOWED,
        self::REASON_CONFIRMATION_ALREADY_ISSUED,
        self::REASON_SCHEDULE_CHANGED,
    ];

    /**
     * @param  string|null  $reason  salah satu konstanta REASON_*; null bila bukan penolakan yang bisa ditampilkan
     * @param  string|null  $purchaseOrderId  PO yang ditolak (log)
     * @param  string|null  $assetId  aset yang menyebabkan penolakan (log)
     * @param  string|null  $assetNumber  nomor aset penghalang; bila ada, ikut disebut di teks untuk pengguna (DA-6)
     */
    public function __construct(
        string $message,
        public readonly ?string $reason = null,
        public readonly ?string $purchaseOrderId = null,
        public readonly ?string $assetId = null,
        public readonly ?string $assetNumber = null,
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

    public static function assetInActivePurchaseOrder(?string $purchaseOrderId, string $assetId, ?string $assetNumber = null): self
    {
        $subject = $purchaseOrderId === null ? 'Draft PO baru' : "PO [{$purchaseOrderId}]";

        return new self("Aset [{$assetId}] sudah berada dalam PO aktif lain; {$subject} ditolak seluruhnya (G-195).", self::REASON_ASSET_IN_ACTIVE_PO, $purchaseOrderId, $assetId, $assetNumber);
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

    public static function assetLocked(string $assetId, ?string $assetNumber = null, ?string $purchaseOrderId = null): self
    {
        return new self("Aset [{$assetId}] berstatus milik proses; tidak boleh masuk PO (D-2).", self::REASON_ASSET_LOCKED, $purchaseOrderId, $assetId, $assetNumber);
    }

    public static function assetOnLoan(string $purchaseOrderId, string $assetId, ?string $assetNumber = null): self
    {
        return new self("Aset [{$assetId}] sedang dipinjam; PO [{$purchaseOrderId}] tidak boleh Terbit (DA-5).", self::REASON_ASSET_ON_LOAN, $purchaseOrderId, $assetId, $assetNumber);
    }

    public static function assetGrantOpen(string $purchaseOrderId, string $assetId, ?string $assetNumber = null): self
    {
        return new self("Aset [{$assetId}] punya hibah antar tenant yang masih berjalan; PO [{$purchaseOrderId}] tidak boleh Terbit (DA-5).", self::REASON_ASSET_GRANT_OPEN, $purchaseOrderId, $assetId, $assetNumber);
    }

    public static function signedScanInvalid(string $purchaseOrderId): self
    {
        return new self("Berkas bertanda tangan PO [{$purchaseOrderId}] tidak ada atau jalurnya bukan milik PO ini.", self::REASON_SIGNED_SCAN_INVALID, $purchaseOrderId);
    }

    public static function cancelReasonRequired(string $purchaseOrderId): self
    {
        return new self("Alasan batal PO [{$purchaseOrderId}] wajib diisi (Q5).", self::REASON_CANCEL_REASON_REQUIRED, $purchaseOrderId);
    }

    public static function cancelReasonTooLong(string $purchaseOrderId): self
    {
        return new self("Alasan batal PO [{$purchaseOrderId}] melebihi ".self::CANCEL_REASON_MAX.' karakter (Q5).', self::REASON_CANCEL_REASON_TOO_LONG, $purchaseOrderId);
    }

    public static function crosscheckNotPassed(string $purchaseOrderId): self
    {
        return new self("PO [{$purchaseOrderId}] belum boleh Selesai: kerja vendor belum cocok dengan isi PO atau ada aset yang kekurangan foto (BR-46).", self::REASON_CROSSCHECK_NOT_PASSED, $purchaseOrderId);
    }

    public static function openSession(string $purchaseOrderId): self
    {
        return new self("PO [{$purchaseOrderId}] belum boleh Selesai: masih ada Sesi Kerja Vendor yang terbuka (DA-6.11-1).", self::REASON_OPEN_SESSION, $purchaseOrderId);
    }

    public static function confirmationNotAllowed(string $purchaseOrderId): self
    {
        return new self("Draft Konfirmasi PO [{$purchaseOrderId}] hanya dapat diterbitkan saat PO berstatus Selesai.", self::REASON_CONFIRMATION_NOT_ALLOWED, $purchaseOrderId);
    }

    public static function confirmationAlreadyIssued(string $purchaseOrderId): self
    {
        return new self("Draft Konfirmasi PO [{$purchaseOrderId}] sudah diterbitkan; penerbitan hanya sekali (6.11a).", self::REASON_CONFIRMATION_ALREADY_ISSUED, $purchaseOrderId);
    }

    public static function confirmationNotIssued(string $purchaseOrderId): self
    {
        return new self("PO [{$purchaseOrderId}] belum boleh Ditutup: Draft Konfirmasi belum diterbitkan.", self::REASON_CONFIRMATION_NOT_ISSUED, $purchaseOrderId);
    }

    public static function confirmationScanInvalid(string $purchaseOrderId): self
    {
        return new self("Berkas Draft Konfirmasi PO [{$purchaseOrderId}] tidak ada atau jalurnya bukan milik PO ini.", self::REASON_CONFIRMATION_SCAN_INVALID, $purchaseOrderId);
    }

    public static function meNameRequired(string $purchaseOrderId): self
    {
        return new self("Nama petugas M&E untuk Draft Konfirmasi PO [{$purchaseOrderId}] wajib diisi.", self::REASON_ME_NAME_REQUIRED, $purchaseOrderId);
    }

    public static function meNameTooLong(string $purchaseOrderId): self
    {
        return new self("Nama petugas M&E untuk Draft Konfirmasi PO [{$purchaseOrderId}] melebihi ".self::ME_NAME_MAX.' karakter.', self::REASON_ME_NAME_TOO_LONG, $purchaseOrderId);
    }

    public static function scheduleChanged(string $purchaseOrderId): self
    {
        return new self("Jadwal aset PO [{$purchaseOrderId}] berubah sejak dialog Tutup dibuka; PO tidak Ditutup (Q-I5).", self::REASON_SCHEDULE_CHANGED, $purchaseOrderId);
    }

    public static function schedulesInvalid(): self
    {
        return new self('Peta jadwal untuk Tutup PO salah bentuk: id aset (UUID) => tanggal Y-m-d.', self::REASON_SCHEDULES_INVALID);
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

    public static function signedScanAlreadySet(string $purchaseOrderId): self
    {
        return new self("PO [{$purchaseOrderId}] sudah punya berkas bertanda tangan; berkas tidak dapat diganti (ST-P5). Koreksi = Batalkan PO lalu buat Draft baru.");
    }

    public static function confirmationColumnAlreadySet(string $purchaseOrderId, string $column): self
    {
        return new self("PO [{$purchaseOrderId}] sudah punya nilai pada kolom Draft Konfirmasi [{$column}]; kolom ini diisi sekali dan tidak dapat diganti (Q-G3).");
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
     * Teks untuk pengguna dari satu alasan; sama persis dengan pesan galat 422.
     */
    public static function messageFor(string $reason): string
    {
        return __("validation.custom.purchase_order.{$reason}");
    }

    /**
     * Satu pembangun teks "alasan + Aset penghalang pertama: X" (DA-6) untuk jalur galat 422 ({@see self::userMessage()})
     * dan petunjuk layar `PurchaseOrderIssueHint` (6.6b), supaya teks petunjuk identik dengan pesan penolakan server.
     * Jalur KONFLIK ({@see self::render()}) merangkai teks `ui.purchase_order.flash.{alasan}` + `asset_ref` sendiri; saat
     * ini teksnya sama dengan `validation.custom.purchase_order.{alasan}` (diuji E11 b), tetapi dua sumber teks itu dapat
     * menyimpang bila salah satunya diubah. Tanpa nomor aset sama persis dengan {@see self::messageFor()}.
     */
    public static function messageWithAsset(string $reason, ?string $assetNumber): string
    {
        $message = self::messageFor($reason);

        if ($assetNumber === null || $assetNumber === '') {
            return $message;
        }

        return $message.' '.__('validation.custom.purchase_order.asset_ref', ['asset' => $assetNumber]);
    }

    /**
     * Teks untuk pengguna dari pengecualian ini: teks alasan, ditambah nomor aset penghalang bila ada (DA-6). Tanpa
     * alasan dipakai teks `rejected` ({@see self::translationKey()}).
     */
    public function userMessage(): string
    {
        return self::messageWithAsset($this->reason ?? 'rejected', $this->assetNumber);
    }

    /**
     * Alasan penolakan bisnis pintu TERBIT yang dijawab pada SATU kunci galat `issue` (dibaca dialog unggah, MAJOR-1
     * review 6.6a). Jalur Draft dan pintu lain tidak berubah: kunci khusus ini dipasang {@see self::onField()} oleh
     * {@see PurchaseOrderLifecycle::issue()}, bukan oleh pengecualiannya sendiri.
     */
    public const ISSUE_FIELD_REASONS = [
        self::REASON_ASSET_LOCKED,
        self::REASON_ASSET_ON_LOAN,
        self::REASON_ASSET_GRANT_OPEN,
        self::REASON_MITRA_UNAVAILABLE,
    ];

    /** Kunci galat pintu Terbit untuk {@see self::ISSUE_FIELD_REASONS}. */
    public const ISSUE_FIELD = 'issue';

    /** Kunci galat yang menimpa {@see self::field()}; null = pemetaan bawaan menurut alasan. */
    protected ?string $fieldOverride = null;

    /**
     * Pasang kunci galat bergantung-konteks (mis. `issue` dari pintu Terbit). Mengembalikan pengecualian yang sama.
     */
    public function onField(string $field): static
    {
        $this->fieldOverride = $field;

        return $this;
    }

    /**
     * Kolom formulir yang menampung galatnya.
     */
    public function field(): string
    {
        return $this->fieldOverride ?? match ($this->reason) {
            self::REASON_SEQUENCE_EXHAUSTED => 'po_type',
            self::REASON_MITRA_UNAVAILABLE => 'mitra_id',
            self::REASON_ASSET_UNAVAILABLE, self::REASON_ASSET_LOCKED, self::REASON_ASSET_IN_ACTIVE_PO, self::REASON_ASSET_ON_LOAN, self::REASON_ASSET_GRANT_OPEN, self::REASON_INVALID_INPUT => 'items',
            self::REASON_CANCEL_REASON_REQUIRED, self::REASON_CANCEL_REASON_TOO_LONG => 'reason',
            self::REASON_SIGNED_SCAN_INVALID => 'signed_scan',
            self::REASON_CROSSCHECK_NOT_PASSED, self::REASON_OPEN_SESSION => 'completion',
            self::REASON_ME_NAME_REQUIRED, self::REASON_ME_NAME_TOO_LONG => 'me_name',
            self::REASON_CONFIRMATION_SCAN_INVALID => 'confirmation_scan',
            self::REASON_CONFIRMATION_NOT_ISSUED => 'closing',
            self::REASON_SCHEDULES_INVALID => 'schedules',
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
        return ValidationException::withMessages([$this->field() => $this->userMessage()]);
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

        Log::info($this->getMessage(), ['reason' => $this->reason, 'purchase_order_id' => $this->purchaseOrderId, 'asset_id' => $this->assetId, 'asset_number' => $this->assetNumber]);

        return true;
    }

    /**
     * Konflik: JSON mendapat 409; Inertia mendapat toast info dan kembali. Larangan dan isian
     * salah: galat validasi lewat handler.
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

        // DA-6: nomor aset penghalang ikut disebut juga di jalur konflik (toast / JSON 409).
        $message = __('ui.purchase_order.flash.'.$this->reason);

        if ($this->assetNumber !== null && $this->assetNumber !== '') {
            $message .= ' '.__('validation.custom.purchase_order.asset_ref', ['asset' => $this->assetNumber]);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'reason' => $this->reason], 409);
        }

        Inertia::flash('toast', ['type' => 'info', 'message' => $message]);

        return back();
    }
}
