<?php

namespace App\Exceptions;

use DomainException;
use Illuminate\Support\Facades\Log;

/**
 * Penolakan penulis pekerjaan vendor (ADR-0013 butir 14-19, G-325, checkpoint 6.8a). Alasan ({@see self::$reason}) dipetakan
 * ke teks pengguna oleh lapisan Portal (6.8b); pesan pengecualian (Indonesia) hanya untuk log dan pengembang. KONTEKS LOG
 * TIDAK PERNAH MEMUAT TOKEN ATAU SIDIKNYA: hanya id PO dan id sesi. Pengecualian tanpa `reason` adalah jalur kode yang salah
 * (penjaga model atau builder, pemanggil keliru), bukan keadaan pengguna, dan tetap tercatat sebagai galat.
 *
 * `not_in_po` SENGAJA satu bentuk untuk aset PO lain, tenant lain, dan nomor fiktif (tanpa oracle): pesannya tidak memuat nomor
 * aset yang dicari.
 */
class VendorWorkException extends DomainException
{
    /** Baris kerja untuk baris PO ini sudah ada (Mulai ganda). */
    public const REASON_ALREADY_STARTED = 'already_started';

    /** Baris kerja sudah selesai; isi-sekali (Selesai ganda, foto atau Mulai sesudah selesai). */
    public const REASON_ALREADY_FINISHED = 'already_finished';

    /** Aset belum dimulai (foto atau Selesai sebelum Mulai). */
    public const REASON_NOT_STARTED = 'not_started';

    /** Selesai tanpa minimal foto sebelum dan sesudah (Q-6.8-2). */
    public const REASON_PHOTOS_INCOMPLETE = 'photos_incomplete';

    /** Kuota foto per jenis per baris kerja terpenuhi (Q-6.8-2). */
    public const REASON_PHOTO_LIMIT = 'photo_limit';

    /** Kirim ditolak karena masih ada aset berjalan. */
    public const REASON_WORK_IN_PROGRESS = 'work_in_progress';

    /** Kirim ditolak karena sesi ini belum menyelesaikan satu aset pun. */
    public const REASON_NOTHING_TO_SUBMIT = 'nothing_to_submit';

    /** Sesi tertutup, habis, tokennya sudah diganti, atau status PO tidak lagi mengizinkan sesi (satu bentuk, tanpa varian). */
    public const REASON_SESSION_ENDED = 'session_ended';

    /** Aset tidak ada di antara baris PO sesi ini (aset PO lain, tenant lain, dan nomor fiktif tidak dibedakan). */
    public const REASON_NOT_IN_PO = 'not_in_po';

    /** Himpunan aset/baris PO berubah di bawah pemanggil sejak dibaca. */
    public const REASON_PO_CHANGED = 'po_changed';

    /** Usulan status ditolak: pekerjaan aset ini selesai di Sesi Kerja lain (6.9a, Q3; aset berjalan boleh diusulkan dari sesi mana pun). */
    public const REASON_NOT_WORKED_IN_SESSION = 'not_worked_in_session';

    /** Usulan status ditolak: sudah ada usulan menunggu untuk aset ini (6.9a, Q4; slot UNIQUE `vsp_pending_asset_unique`). */
    public const REASON_PROPOSAL_PENDING = 'proposal_pending';

    /** Usulan status ditolak: baris kerja ini sudah punya `inventory.vendor_proposal.max_per_item` usulan (6.9a, Q4). */
    public const REASON_PROPOSAL_LIMIT = 'proposal_limit';

    /** Usulan status ditolak: status tujuan sama dengan status aset sekarang (aset berubah sejak H05 dimuat; 6.9a). */
    public const REASON_STATUS_CHANGED = 'status_changed';

    /** Isian tidak sah (Selesai: URGENT tanpa catatan, catatan terlalu panjang; Usulan: status tujuan, catatan); badan galat memuat {@see self::$errors}. 422. */
    public const REASON_INVALID = 'invalid';

    public const REASON_PHOTO_TYPE = 'photo_type';

    public const REASON_PHOTO_HEIC = 'photo_heic';

    public const REASON_PHOTO_PIXELS = 'photo_pixels';

    /**
     * Penolakan berupa konflik data basi (409 di Portal).
     */
    public const CONFLICT_REASONS = [
        self::REASON_ALREADY_STARTED,
        self::REASON_ALREADY_FINISHED,
        self::REASON_NOT_STARTED,
        self::REASON_PHOTOS_INCOMPLETE,
        self::REASON_PHOTO_LIMIT,
        self::REASON_WORK_IN_PROGRESS,
        self::REASON_NOTHING_TO_SUBMIT,
        self::REASON_PO_CHANGED,
        // 6.9a (M-5): alasan usulan status vendor WAJIB masuk daftar ini, kalau tidak PortalWriteResponder menjawab 500.
        self::REASON_NOT_WORKED_IN_SESSION,
        self::REASON_PROPOSAL_PENDING,
        self::REASON_PROPOSAL_LIMIT,
        self::REASON_STATUS_CHANGED,
    ];

    /**
     * Penolakan isian/berkas (422 di Portal), bukan konflik data basi.
     */
    public const VALIDATION_REASONS = [
        self::REASON_INVALID,
        self::REASON_PHOTO_TYPE,
        self::REASON_PHOTO_HEIC,
        self::REASON_PHOTO_PIXELS,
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
        /** @var array<string, list<string>> kode galat per isian (hanya untuk REASON_INVALID) */
        public readonly array $errors = [],
    ) {
        parent::__construct($message);
    }

    public static function alreadyStarted(string $purchaseOrderId, string $workSessionId): self
    {
        return new self("Baris PO pada PO [{$purchaseOrderId}] sudah dimulai; satu baris kerja per baris PO (vwi_item_unique).", self::REASON_ALREADY_STARTED, $purchaseOrderId, $workSessionId);
    }

    public static function alreadyFinished(string $purchaseOrderId, string $workSessionId): self
    {
        return new self("Pekerjaan pada PO [{$purchaseOrderId}] sudah selesai; isi-sekali, tidak dapat diubah atau ditambah.", self::REASON_ALREADY_FINISHED, $purchaseOrderId, $workSessionId);
    }

    public static function notStarted(string $purchaseOrderId, string $workSessionId): self
    {
        return new self("Aset pada PO [{$purchaseOrderId}] belum dimulai.", self::REASON_NOT_STARTED, $purchaseOrderId, $workSessionId);
    }

    public static function sessionEnded(string $purchaseOrderId, string $workSessionId): self
    {
        return new self("Sesi kerja [{$workSessionId}] pada PO [{$purchaseOrderId}] sudah tidak berlaku (tertutup, habis, token diganti, atau status PO tidak mengizinkan).", self::REASON_SESSION_ENDED, $purchaseOrderId, $workSessionId);
    }

    public static function notInPurchaseOrder(string $purchaseOrderId, string $workSessionId): self
    {
        return new self("Aset yang dicari tidak ada di antara baris PO [{$purchaseOrderId}] (aset PO lain, tenant lain, dan nomor fiktif tidak dibedakan).", self::REASON_NOT_IN_PO, $purchaseOrderId, $workSessionId);
    }

    public static function purchaseOrderChanged(string $purchaseOrderId, string $workSessionId): self
    {
        return new self("Baris atau aset PO [{$purchaseOrderId}] berubah sejak dibaca; pekerjaan vendor dibatalkan.", self::REASON_PO_CHANGED, $purchaseOrderId, $workSessionId);
    }

    public static function photoLimit(string $purchaseOrderId, string $workSessionId): self
    {
        return new self("Kuota foto jenis ini pada baris kerja PO [{$purchaseOrderId}] sudah penuh (Q-6.8-2).", self::REASON_PHOTO_LIMIT, $purchaseOrderId, $workSessionId);
    }

    public static function photosIncomplete(string $purchaseOrderId, string $workSessionId): self
    {
        return new self("Selesai pada PO [{$purchaseOrderId}] mensyaratkan minimal foto sebelum dan sesudah (Q-6.8-2).", self::REASON_PHOTOS_INCOMPLETE, $purchaseOrderId, $workSessionId);
    }

    public static function workInProgress(string $purchaseOrderId, string $workSessionId): self
    {
        return new self("Kirim pada PO [{$purchaseOrderId}] ditolak: masih ada aset yang berjalan (BR-47).", self::REASON_WORK_IN_PROGRESS, $purchaseOrderId, $workSessionId);
    }

    public static function nothingToSubmit(string $purchaseOrderId, string $workSessionId): self
    {
        return new self("Kirim pada PO [{$purchaseOrderId}] ditolak: sesi ini belum menyelesaikan satu aset pun.", self::REASON_NOTHING_TO_SUBMIT, $purchaseOrderId, $workSessionId);
    }

    /**
     * @param  array<string, list<string>>  $errors  kode galat per isian, mis. `['urgent_note' => ['required']]`
     */
    public static function invalid(array $errors): self
    {
        return new self('Isian tidak sah: '.implode(', ', array_keys($errors)).'.', self::REASON_INVALID, errors: $errors);
    }

    public static function photoType(): self
    {
        return new self('Berkas foto bukan JPEG/PNG/WebP statis yang sah (jenis dibaca dari isi berkas).', self::REASON_PHOTO_TYPE);
    }

    public static function photoHeic(): self
    {
        return new self('Berkas foto berformat HEIC/HEIF; server menolaknya (klien wajib meng-encode ulang ke JPEG, Q-6.8-3).', self::REASON_PHOTO_HEIC);
    }

    public static function photoPixels(): self
    {
        return new self('Dimensi foto melebihi batas piksel yang diizinkan (jaga memori GD).', self::REASON_PHOTO_PIXELS);
    }

    public static function notWorkedInSession(string $purchaseOrderId, string $workSessionId): self
    {
        return new self("Aset pada PO [{$purchaseOrderId}] selesai dikerjakan di Sesi Kerja lain; usulan status hanya dari sesi yang mengerjakannya (Q3).", self::REASON_NOT_WORKED_IN_SESSION, $purchaseOrderId, $workSessionId);
    }

    public static function proposalPending(string $purchaseOrderId, string $workSessionId): self
    {
        return new self("Aset pada PO [{$purchaseOrderId}] sudah punya usulan status yang menunggu keputusan (Q4).", self::REASON_PROPOSAL_PENDING, $purchaseOrderId, $workSessionId);
    }

    public static function proposalLimit(string $purchaseOrderId, string $workSessionId): self
    {
        return new self("Baris kerja pada PO [{$purchaseOrderId}] sudah mencapai batas usulan status (Q4).", self::REASON_PROPOSAL_LIMIT, $purchaseOrderId, $workSessionId);
    }

    public static function statusChanged(string $purchaseOrderId, string $workSessionId): self
    {
        return new self("Status aset pada PO [{$purchaseOrderId}] sudah sama dengan status yang diusulkan.", self::REASON_STATUS_CHANGED, $purchaseOrderId, $workSessionId);
    }

    public static function notInTransaction(string $method): self
    {
        return new self("[{$method}] hanya boleh berjalan di dalam transaksi dengan aset, PO, baris PO, dan sesi yang sudah terkunci (ADR-0013 butir 18).");
    }

    public static function tenantMismatch(): self
    {
        return new self('Tenant pekerjaan vendor harus sama dengan tenant PO, aset, dan sesi (ADR-0001).');
    }

    public static function relationMismatch(): self
    {
        return new self('Baris kerja harus menunjuk baris PO yang milik PO-nya dan aset yang sama dengan baris PO itu.');
    }

    public static function definitionImmutable(string $column): self
    {
        return new self("Kolom [{$column}] baris kerja vendor tidak dapat diubah setelah dibuat.");
    }

    public static function guardedColumn(string $column): self
    {
        return new self("Kolom [{$column}] baris kerja vendor hanya boleh berubah lewat VendorWorkRecorder (ADR-0013 butir 18).");
    }

    public static function unknownUnlockColumn(string $column): self
    {
        return new self("Kolom [{$column}] baris kerja vendor bukan kolom terjaga; tidak dapat dibuka.");
    }

    public static function finishIncomplete(): self
    {
        return new self('Selesai wajib mengisi finished_at dan finished_work_session_id bersama; URGENT wajib bercatatan dan catatan hanya untuk URGENT.');
    }

    public static function alreadyFinishedRow(): self
    {
        return new self('Baris kerja vendor yang sudah selesai tidak dapat diubah lagi (isi-sekali).');
    }

    public static function cannotDelete(): self
    {
        return new self('Baris kerja vendor tidak dapat dihapus (S-04).');
    }

    public static function bulkWriteRejected(): self
    {
        return new self('Ubah/hapus massal baris kerja vendor ditolak; gunakan VendorWorkRecorder.');
    }

    /**
     * Penolakan yang ditangani dengan benar bukan galat: satu baris INFO tanpa token, lalu `true`. Tanpa `reason`, `false`
     * agar tetap tercatat sebagai galat.
     */
    public function report(): bool
    {
        if ($this->reason === null) {
            return false;
        }

        Log::info($this->getMessage(), ['reason' => $this->reason, 'purchase_order_id' => $this->purchaseOrderId, 'work_session_id' => $this->workSessionId]);

        return true;
    }
}
