<?php

namespace App\Exceptions;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

/**
 * Penolakan konfirmasi Impor Excel (SCR-C06, BR-124--126, checkpoint 4.7b).
 *
 * Satu-satunya alasan saat ini: sesi impor yang sama sudah dikonfirmasi oleh
 * permintaan lain yang lebih dulu (klik ganda, dua tab). Pesan pengecualian
 * hanya untuk log dan pengembang; teks untuk pengguna dari `lang/id/ui.php`
 * (ADR-0010).
 */
class AssetImportException extends DomainException
{
    public const REASON_ALREADY_CONFIRMED = 'already_confirmed';

    public function __construct(string $message, public readonly ?string $reason = null)
    {
        parent::__construct($message);
    }

    public static function alreadyConfirmed(string $sessionId): self
    {
        return new self("Sesi impor [{$sessionId}] sudah dikonfirmasi lebih dulu.", self::REASON_ALREADY_CONFIRMED);
    }

    /**
     * Dobel klik yang sudah ditangani dengan benar bukan galat. Dicatat satu
     * baris tingkat INFO, lalu `true` dikembalikan: di Laravel `true` berarti
     * "sudah ditangani, jangan catat lagi", sedangkan `false` justru
     * melanjutkan ke pencatatan bawaan sebagai galat.
     */
    public function report(): bool
    {
        Log::info($this->getMessage(), ['reason' => $this->reason]);

        return true;
    }

    /**
     * Permintaan web/Inertia dialihkan ke halaman Impor Excel dengan toast
     * info; permintaan JSON mendapat 409 Conflict.
     */
    public function render(Request $request): RedirectResponse|JsonResponse
    {
        $message = __('ui.asset_import.flash.already_confirmed');

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'reason' => $this->reason], 409);
        }

        Inertia::flash('toast', ['type' => 'info', 'message' => $message]);

        return to_route('assets.import.index');
    }
}
