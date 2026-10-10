<?php

namespace App\Exceptions;

use App\Models\Asset;
use App\Models\MasterStatus;
use DomainException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Penolakan pemindahan aset permanen (BR-137..BR-142, G-72, checkpoint 5.1a).
 *
 * Pesan pengecualian (Indonesia) hanya untuk log dan pengembang. Yang tampil
 * ke pengguna adalah teks dari `lang/id/validation.php` yang dipilih lewat
 * {@see self::$reason}; jangan pernah menampilkan `getMessage()` ke layar
 * (ADR-0010). Pengecualian tanpa `reason` pertanda jalur kode yang salah, bukan
 * isian pengguna: ia tidak dirender khusus dan dicatat sebagai galat biasa.
 *
 * Dua perlakuan (G-70): kelompok konflik -- `stale_location` (lokasi sudah dipindah
 * orang lain) dan, sejak koreksi 5.2, `transfer_not_latest` serta `already_cancelled`
 * -- dijawab 409 untuk JSON dan toast info untuk Inertia (`stale_location` ke Detail
 * Aset, dua lainnya kembali ke halaman asal atau Riwayat Pemindahan); larangan
 * bisnis lain dijawab galat validasi 422 pada kolom yang relevan. Keduanya
 * penolakan yang ditangani dengan benar, bukan galat sistem.
 *
 * Koreksi pemindahan (checkpoint 5.2, BR-143, G-84) memakai kelas yang sama;
 * pengecualiannya membawa `transferId` (baris yang hendak dikoreksi), dan larangan
 * yang tidak punya kolom sendiri jatuh ke kolom `transfer`.
 */
class AssetTransferException extends DomainException
{
    public const REASON_STALE_LOCATION = 'stale_location';

    public const REASON_STATUS_LOCKED = 'status_locked';

    public const REASON_ON_LOAN = 'on_loan';

    public const REASON_IN_ACTIVE_PURCHASE_ORDER = 'in_active_purchase_order';

    public const REASON_DESTINATION_UNAVAILABLE = 'destination_unavailable';

    public const REASON_DESTINATION_PLACEHOLDER = 'destination_placeholder';

    public const REASON_SAME_LOCATION = 'same_location';

    public const REASON_REASON_UNAVAILABLE = 'reason_unavailable';

    public const REASON_AUDIT_CONFIRMATION_REQUIRED = 'audit_confirmation_required';

    public const REASON_CANCELLATION_NOT_CORRECTABLE = 'cancellation_not_correctable';

    public const REASON_TRANSFER_NOT_LATEST = 'transfer_not_latest';

    public const REASON_ALREADY_CANCELLED = 'already_cancelled';

    public const REASON_ORIGIN_UNAVAILABLE = 'origin_unavailable';

    public const REASON_ORIGIN_PLACEHOLDER = 'origin_placeholder';

    /** Hanya Pemindahan Massal (5.3): id tidak ada ATAU milik tenant lain, pesannya sengaja identik. */
    public const REASON_ASSET_UNAVAILABLE = 'asset_unavailable';

    /**
     * Penolakan yang berupa konflik data basi, bukan isian salah (409 / toast info).
     */
    public const CONFLICT_REASONS = [
        self::REASON_STALE_LOCATION,
        self::REASON_TRANSFER_NOT_LATEST,
        self::REASON_ALREADY_CANCELLED,
    ];

    /**
     * @param  string|null  $reason  salah satu konstanta REASON_*; null bila
     *                               bukan penolakan yang bisa ditampilkan ke pengguna
     * @param  string|null  $assetId  aset yang ditolak; dipakai log dan pengalihan ke Detail Aset
     * @param  string|null  $transferId  baris riwayat yang hendak dikoreksi; hanya terisi pada koreksi (5.2)
     */
    public function __construct(string $message, public readonly ?string $reason = null, public readonly ?string $assetId = null, public readonly ?string $transferId = null)
    {
        parent::__construct($message);
    }

    public static function staleLocation(string $assetId, string $expected, string $actual): self
    {
        return new self("Lokasi aset [{$assetId}] yang dilihat pemanggil [{$expected}] bukan lokasi terkini [{$actual}]; kemungkinan sudah dipindahkan oleh permintaan lain.", self::REASON_STALE_LOCATION, $assetId);
    }

    /**
     * Aset tidak terlihat di tenant aktif (tidak ada atau milik tenant lain). Id yang
     * dilaporkan hanya id yang dikirim pemanggil; tidak ada petunjuk mana dari keduanya.
     */
    public static function assetUnavailable(string $assetId): self
    {
        return new self("Aset [{$assetId}] tidak ditemukan di tenant ini.", self::REASON_ASSET_UNAVAILABLE, $assetId);
    }

    public static function statusLocked(string $assetId, string $statusName): self
    {
        return new self("Aset [{$assetId}] berstatus [{$statusName}] yang mengunci transaksi (BR-138); tidak dapat dipindahkan.", self::REASON_STATUS_LOCKED, $assetId);
    }

    public static function onLoan(string $assetId): self
    {
        return new self("Aset [{$assetId}] sedang dipinjam; tidak dapat dipindahkan (G-76).", self::REASON_ON_LOAN, $assetId);
    }

    public static function inActivePurchaseOrder(string $assetId): self
    {
        return new self("Aset [{$assetId}] berada dalam Purchase Order aktif; tidak dapat dipindahkan (BR-137).", self::REASON_IN_ACTIVE_PURCHASE_ORDER, $assetId);
    }

    public static function destinationUnavailable(string $assetId): self
    {
        return new self("Tujuan pemindahan aset [{$assetId}] bukan Ruangan aktif di tenant ini (BR-139).", self::REASON_DESTINATION_UNAVAILABLE, $assetId);
    }

    public static function destinationPlaceholder(string $assetId): self
    {
        return new self("Tujuan pemindahan aset [{$assetId}] adalah Ruangan placeholder \"Tidak Diketahui\" (G-74).", self::REASON_DESTINATION_PLACEHOLDER, $assetId);
    }

    public static function sameLocation(string $assetId): self
    {
        return new self("Aset [{$assetId}] sudah berada di Ruangan tujuan.", self::REASON_SAME_LOCATION, $assetId);
    }

    public static function reasonUnavailable(string $assetId, ?string $transferId = null): self
    {
        return new self("Alasan Pemindahan untuk aset [{$assetId}] tidak ditemukan, tidak aktif, atau sudah dibuang (BR-141).", self::REASON_REASON_UNAVAILABLE, $assetId, $transferId);
    }

    public static function auditConfirmationRequired(string $assetId, ?string $transferId = null): self
    {
        return new self("Periode Stock Opname sedang berjalan; pemindahan aset [{$assetId}] wajib dikonfirmasi lebih dulu (BR-142).", self::REASON_AUDIT_CONFIRMATION_REQUIRED, $assetId, $transferId);
    }

    public static function cancellationNotCorrectable(string $assetId, string $transferId): self
    {
        return new self("Baris [{$transferId}] adalah baris pembatalan; pembatalan atas pembatalan dilarang (BR-143, G-84).", self::REASON_CANCELLATION_NOT_CORRECTABLE, $assetId, $transferId);
    }

    public static function transferNotLatest(string $assetId, string $transferId): self
    {
        return new self("Baris [{$transferId}] bukan pemindahan terbaru aset [{$assetId}]; hanya yang terbaru yang dapat dikoreksi (G-84).", self::REASON_TRANSFER_NOT_LATEST, $assetId, $transferId);
    }

    public static function alreadyCancelled(string $assetId, string $transferId): self
    {
        return new self("Baris [{$transferId}] sudah dibatalkan (BR-143, G-70).", self::REASON_ALREADY_CANCELLED, $assetId, $transferId);
    }

    public static function originUnavailable(string $assetId, string $transferId): self
    {
        return new self("Ruangan asal baris [{$transferId}] nonaktif, sudah dibuang, atau bukan Ruangan di tenant aset [{$assetId}]; koreksi tidak dapat mengembalikan aset ke sana (G-84).", self::REASON_ORIGIN_UNAVAILABLE, $assetId, $transferId);
    }

    public static function originPlaceholder(string $assetId, string $transferId): self
    {
        return new self("Ruangan asal baris [{$transferId}] adalah placeholder \"Tidak Diketahui\"; koreksi tidak dapat mengembalikan aset ke sana (G-74, G-84).", self::REASON_ORIGIN_PLACEHOLDER, $assetId, $transferId);
    }

    /**
     * Pengecualian untuk alasan larangan koreksi dari `AssetMover::correctionBlockingReason()`:
     * kunci koreksi sendiri, atau salah satu larangan pindah yang dibagi (status, pinjam, PO).
     */
    public static function forCorrectionReason(string $reason, Asset $asset, string $transferId): self
    {
        $assetId = (string) $asset->getKey();

        if (in_array($reason, [self::REASON_STATUS_LOCKED, self::REASON_ON_LOAN, self::REASON_IN_ACTIVE_PURCHASE_ORDER], true)) {
            $base = self::forBlockingReason($reason, $asset);

            return new self($base->getMessage(), $base->reason, $assetId, $transferId);
        }

        return match ($reason) {
            self::REASON_CANCELLATION_NOT_CORRECTABLE => self::cancellationNotCorrectable($assetId, $transferId),
            self::REASON_TRANSFER_NOT_LATEST => self::transferNotLatest($assetId, $transferId),
            self::REASON_ALREADY_CANCELLED => self::alreadyCancelled($assetId, $transferId),
            self::REASON_ORIGIN_UNAVAILABLE => self::originUnavailable($assetId, $transferId),
            self::REASON_ORIGIN_PLACEHOLDER => self::originPlaceholder($assetId, $transferId),
            default => new self("Alasan larangan koreksi [{$reason}] tidak dikenal untuk baris [{$transferId}].", null, $assetId, $transferId),
        };
    }

    /**
     * Pengecualian untuk salah satu alasan larangan dari `AssetMover::blockingReason()`.
     * Nama status dibaca (tanpa kunci) hanya saat alasannya status terkunci, supaya
     * pesan log memuat nama aslinya; kueri ini hanya jalan ketika larangan terjadi.
     */
    public static function forBlockingReason(string $reason, Asset $asset): self
    {
        $assetId = (string) $asset->getKey();

        return match ($reason) {
            self::REASON_STATUS_LOCKED => self::statusLocked(
                $assetId,
                (string) (MasterStatus::withTrashed()->whereKey($asset->master_status_id)->value('name') ?? 'tidak diketahui'),
            ),
            self::REASON_ON_LOAN => self::onLoan($assetId),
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
        return __("validation.custom.asset_transfer.{$reason}");
    }

    /**
     * Kolom formulir yang menampung galatnya.
     */
    public function field(): string
    {
        return match ($this->reason) {
            self::REASON_STALE_LOCATION => 'expected_location_id',
            self::REASON_DESTINATION_UNAVAILABLE, self::REASON_DESTINATION_PLACEHOLDER, self::REASON_SAME_LOCATION => 'to_location_id',
            self::REASON_REASON_UNAVAILABLE => 'master_transfer_reason_id',
            self::REASON_AUDIT_CONFIRMATION_REQUIRED => 'audit_period_confirmed',
            default => $this->transferId !== null ? 'transfer' : 'asset',
        };
    }

    /**
     * Kunci teks di `lang/id/validation.php` untuk ditampilkan ke pengguna.
     */
    public function translationKey(): string
    {
        return $this->reason === null
            ? 'validation.custom.asset_transfer.rejected'
            : "validation.custom.asset_transfer.{$this->reason}";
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

        Log::info($this->getMessage(), ['reason' => $this->reason, 'asset_id' => $this->assetId, 'transfer_id' => $this->transferId]);

        return true;
    }

    /**
     * Kelompok konflik ({@see self::CONFLICT_REASONS}): JSON mendapat 409 Conflict;
     * Inertia mendapat toast info. `stale_location` dialihkan ke Detail Aset; dua
     * konflik koreksi kembali ke halaman asal (cadangan: Riwayat Pemindahan). Larangan
     * bisnis lain: galat validasi lewat handler (redirect kembali dengan galat untuk
     * Inertia, JSON 422 untuk API).
     */
    public function render(Request $request): ?Response
    {
        if ($this->reason === null) {
            return null;
        }

        if (! in_array($this->reason, self::CONFLICT_REASONS, true)) {
            return app(ExceptionHandler::class)->render($request, $this->toValidationException());
        }

        $message = __(match ($this->reason) {
            self::REASON_TRANSFER_NOT_LATEST => 'ui.movement_correction.flash.not_latest',
            self::REASON_ALREADY_CANCELLED => 'ui.movement_correction.flash.already_cancelled',
            default => 'ui.asset_transfer.flash.stale_location',
        });

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'reason' => $this->reason], 409);
        }

        Inertia::flash('toast', ['type' => 'info', 'message' => $message]);

        if ($this->reason === self::REASON_STALE_LOCATION && $this->assetId !== null) {
            return to_route('assets.show', $this->assetId);
        }

        return back(fallback: route('movements.index'));
    }
}
