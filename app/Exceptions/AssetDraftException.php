<?php

namespace App\Exceptions;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

/**
 * Penolakan finalisasi draft aset (BR-109, BR-122, checkpoint 4.7b).
 *
 * Satu-satunya alasan saat ini: draft sudah difinalkan atau dihapus oleh
 * permintaan lain yang lebih dulu (klik ganda, dua tab, dua petugas). Pesan
 * pengecualian hanya untuk log dan pengembang; teks untuk pengguna diambil
 * dari `lang/id/ui.php` (ADR-0010).
 */
class AssetDraftException extends DomainException
{
    public const REASON_ALREADY_FINALIZED = 'already_finalized';

    public function __construct(string $message, public readonly ?string $reason = null)
    {
        parent::__construct($message);
    }

    public static function alreadyFinalized(string $draftId): self
    {
        return new self("Draft aset [{$draftId}] sudah difinalkan atau dihapus lebih dulu.", self::REASON_ALREADY_FINALIZED);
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
     * Permintaan web/Inertia dialihkan ke Daftar Draft dengan toast info;
     * permintaan JSON mendapat 409 Conflict.
     */
    public function render(Request $request): RedirectResponse|JsonResponse
    {
        $message = __('ui.asset_finalize.flash.already_finalized');

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'reason' => $this->reason], 409);
        }

        Inertia::flash('toast', ['type' => 'info', 'message' => $message]);

        return to_route('assets.drafts.index');
    }
}
