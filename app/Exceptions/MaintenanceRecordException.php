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
 * Penolakan pencatatan pemeliharaan internal (FR-12 Jalur A, BR-06, BR-49, BR-54,
 * checkpoint 6.3a).
 *
 * Pesan pengecualian (Indonesia) hanya untuk log dan pengembang. Yang tampil ke
 * pengguna adalah teks dari `lang/id/validation.php` yang dipilih lewat
 * {@see self::$reason}; jangan pernah menampilkan `getMessage()` ke layar (ADR-0010).
 * Pengecualian penjaga model (tanpa `reason`) menandai jalur kode yang salah.
 *
 * Satu-satunya konflik adalah `schedule_changed` (jadwal diubah pihak lain sejak dialog
 * dibuka): JSON dijawab 409, Inertia mendapat toast info dan kembali ke halaman asal
 * (pola {@see AssetTransferException}). Penolakan lain dijawab galat validasi 422.
 */
class MaintenanceRecordException extends DomainException
{
    public const REASON_ASSET_LOCKED = 'asset_locked';

    /** Aset dalam PO aktif (BR-137, K-2, keputusan pemilik 27 Okt 2026): pemeliharaan internal tidak dapat dicatat. */
    public const REASON_IN_ACTIVE_PURCHASE_ORDER = 'in_active_purchase_order';

    public const REASON_WORK_TYPE_UNAVAILABLE = 'work_type_unavailable';

    public const REASON_DATE_OUT_OF_RANGE = 'date_out_of_range';

    public const REASON_DATE_IN_FUTURE = 'date_in_future';

    public const REASON_COST_INVALID = 'cost_invalid';

    public const REASON_NO_ACTIVE_SCHEDULE = 'no_active_schedule';

    public const REASON_SCHEDULE_CHANGED = 'schedule_changed';

    public const REASON_OLDER_THAN_LAST = 'older_than_last';

    public const REASON_SCHEDULE_UNREACHABLE = 'schedule_unreachable';

    /**
     * @param  string|null  $reason  salah satu konstanta REASON_*; null bila bukan penolakan yang bisa ditampilkan
     */
    public function __construct(string $message, public readonly ?string $reason = null, public readonly ?string $assetId = null)
    {
        parent::__construct($message);
    }

    public static function tenantMismatch(): self
    {
        return new self('Tenant catatan pemeliharaan harus sama dengan tenant aset induknya (ADR-0001).');
    }

    public static function assetLocked(string $assetId, string $status): self
    {
        return new self("Aset [{$assetId}] berstatus [{$status}], yang dipegang proses resminya; pemeliharaan tidak dapat dicatat.", self::REASON_ASSET_LOCKED, $assetId);
    }

    public static function inActivePurchaseOrder(string $assetId): self
    {
        return new self("Aset [{$assetId}] berada dalam Purchase Order aktif; pemeliharaan internal tidak dapat dicatat (BR-137, K-2).", self::REASON_IN_ACTIVE_PURCHASE_ORDER, $assetId);
    }

    /**
     * Teks untuk pengguna dari satu alasan larangan (sama dengan pesan galat 422).
     */
    public static function messageFor(string $reason): string
    {
        return __("validation.custom.maintenance_record.{$reason}");
    }

    public static function workTypeUnavailable(string $assetId, string $workTypeId): self
    {
        return new self("Jenis Pekerjaan [{$workTypeId}] tidak ada di tenant aset [{$assetId}], nonaktif, atau sudah dibuang (BR-06).", self::REASON_WORK_TYPE_UNAVAILABLE, $assetId);
    }

    public static function dateOutOfRange(string $assetId): self
    {
        return new self('Tanggal pemeliharaan harus tanggal kalender yang sah antara 1 Januari 2000 dan 31 Desember 2099.', self::REASON_DATE_OUT_OF_RANGE, $assetId);
    }

    public static function dateInFuture(string $assetId): self
    {
        return new self('Tanggal pemeliharaan tidak boleh melewati hari ini (WIB).', self::REASON_DATE_IN_FUTURE, $assetId);
    }

    public static function costInvalid(string $assetId): self
    {
        return new self('Biaya harus berupa angka nol atau lebih dengan paling banyak dua angka di belakang koma.', self::REASON_COST_INVALID, $assetId);
    }

    public static function noActiveSchedule(string $assetId): self
    {
        return new self("Aset [{$assetId}] tidak punya jadwal pemeliharaan aktif untuk diperbarui.", self::REASON_NO_ACTIVE_SCHEDULE, $assetId);
    }

    public static function scheduleChanged(string $assetId, ?string $expected, ?string $actual): self
    {
        return new self("Tenggat jadwal aset [{$assetId}] yang dilihat pemanggil [{$expected}] bukan tenggat terkini [{$actual}]; jadwal diubah pihak lain.", self::REASON_SCHEDULE_CHANGED, $assetId);
    }

    public static function olderThanLast(string $assetId): self
    {
        return new self("Tanggal pemeliharaan lebih awal dari pemeliharaan terakhir yang tersimpan di jadwal aset [{$assetId}]; jadwal tidak dapat mundur (G-223).", self::REASON_OLDER_THAN_LAST, $assetId);
    }

    public static function scheduleUnreachable(string $assetId): self
    {
        return new self("Tenggat berikutnya jadwal aset [{$assetId}] melewati batas yang didukung (31 Desember 2099).", self::REASON_SCHEDULE_UNREACHABLE, $assetId);
    }

    /**
     * Kolom formulir yang menampung galatnya.
     */
    public function field(): string
    {
        return match ($this->reason) {
            self::REASON_WORK_TYPE_UNAVAILABLE => 'master_work_type_id',
            self::REASON_DATE_OUT_OF_RANGE, self::REASON_DATE_IN_FUTURE, self::REASON_OLDER_THAN_LAST => 'maintenance_date',
            self::REASON_COST_INVALID => 'cost',
            self::REASON_NO_ACTIVE_SCHEDULE, self::REASON_SCHEDULE_UNREACHABLE, self::REASON_SCHEDULE_CHANGED => 'update_schedule',
            default => 'asset',
        };
    }

    /**
     * Kunci teks di `lang/id/validation.php` untuk ditampilkan ke pengguna.
     */
    public function translationKey(): string
    {
        return $this->reason === null
            ? 'validation.custom.maintenance_record.rejected'
            : "validation.custom.maintenance_record.{$this->reason}";
    }

    /**
     * Galat validasi untuk layar; pesan pengecualian hanya untuk log.
     */
    public function toValidationException(): ValidationException
    {
        return ValidationException::withMessages([$this->field() => __($this->translationKey())]);
    }

    /**
     * Penolakan yang ditangani dengan benar bukan galat: satu baris INFO lalu `true`
     * (`false` justru meneruskan ke pencatatan galat bawaan). Tanpa `reason` (salah jalur
     * kode) `false` dikembalikan supaya tetap tercatat sebagai galat.
     */
    public function report(): bool
    {
        if ($this->reason === null) {
            return false;
        }

        Log::info($this->getMessage(), ['reason' => $this->reason, 'asset_id' => $this->assetId]);

        return true;
    }

    public function render(Request $request): ?Response
    {
        if ($this->reason === null) {
            return null;
        }

        if ($this->reason !== self::REASON_SCHEDULE_CHANGED) {
            return app(ExceptionHandler::class)->render($request, $this->toValidationException());
        }

        $message = __('ui.maintenance_record.flash.schedule_changed');

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'reason' => $this->reason], 409);
        }

        Inertia::flash('toast', ['type' => 'info', 'message' => $message]);

        return back(303, fallback: $this->assetId === null ? route('assets.index') : route('assets.show', $this->assetId));
    }
}
