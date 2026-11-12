<?php

namespace App\Http\Middleware\Portal;

use App\Enums\WorkSessionState;
use App\Exceptions\VendorWorkException;
use App\Models\PurchaseOrder;
use App\Models\Tenant;
use App\Models\WorkSession;
use App\Support\Portal\PortalEndedVariant;
use App\Support\Portal\PortalInertia;
use App\Support\Portal\PortalJsonError;
use App\Support\Portal\PortalRequest;
use App\Support\Portal\PortalVisit;
use App\Support\Tenancy\TenantContext;
use App\Support\WorkSessions\WorkSessionManager;
use App\Support\WorkSessions\WorkSessionTiming;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Validasi ulang sesi portal pada SETIAP permintaan (checkpoint 6.7b, ADR-0013 butir 9, 18; DA-6.7b-7). Konteks tenant
 * dikosongkan di awal DAN di akhir (kernel HTTP tidak mengosongkan instans scoped, F3); `set(tenant, remember: false)`
 * hanya selama permintaan lolos. Urutan pemeriksaan:
 *
 *  1. tiga kunci sesi portal tidak ada/bukan string = halaman NETRAL "Buka kembali tautan" (nol query);
 *  2. tenant tidak ada/nonaktif = `Invalid`;
 *  3. sesi kerja dicari di dalam TenantScope; tidak ada = `Invalid`;
 *  4. sidik berbeda (sesudah Terbitkan Ulang) = `Invalid`;
 *  5. `closed_at` terisi = varian menurut `closed_reason`;
 *  6. sudah lewat batas = `closeIfExpired()` (transaksi pendek SENDIRI, selesai sebelum handler mengunci apa pun; kegagalan
 *     menulis tidak membatalkan penolakan) lalu varian otomatis;
 *  7. PO bukan Terbit/Dalam Pengerjaan = `Invalid`.
 *
 * Penolakan 1-7, permintaan HTML: untuk 2-7 sesi portal di-invalidate (cookie lama diganti sesi kosong) dan SCR-H07 dirender
 * langsung di URL yang sama dengan status 403; handler tidak berjalan. Permintaan JSON ({@see PortalRequest::wantsJson()},
 * 6.8b): 403 `{reason:'session_ended'}` tanpa menyentuh sesi portal. Status PO diperiksa lewat
 * {@see WorkSessionManager::statusAllowsSessions()} (satu sumber). Tidak ada transaksi yang membungkus middleware ini.
 */
class ValidatePortalSession
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly WorkSessionManager $manager,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->context->forget(remember: false);

        try {
            $outcome = $this->evaluateVisit($request, CarbonImmutable::now('UTC'));

            if ($outcome instanceof PortalVisit) {
                $request->attributes->set(PortalVisit::ATTRIBUTE, $outcome);

                return $next($request);
            }

            // Cabang JSON (6.8b, M1): 403 `session_ended` TANPA invalidate/regenerate. Setiap permintaan tetap ditolak oleh basis
            // data; GET berikutnya merender varian SCR-H07 yang tepat lalu menghapus sesi. Penutupan `otomatis` sudah ditulis
            // `evaluateVisit()` untuk kedua cabang.
            if (PortalRequest::wantsJson($request)) {
                return PortalJsonError::response(VendorWorkException::REASON_SESSION_ENDED);
            }

            // Penyaji foto (DA-6.8b-10): dimuat sebagai gambar (`Accept: image/*`), bukan halaman. Sesi berakhir dijawab 404 polos yang SAMA
            // dengan semua penolakan foto lain (tanpa halaman SCR-H07, tanpa 403) dan sesi portal TIDAK dihapus; GET halaman berikutnya
            // yang merender varian SCR-H07 dan menghapusnya.
            if ($request->routeIs('portal.work.photo.show')) {
                abort(404);
            }

            if ($outcome !== PortalEndedVariant::Reopen) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return PortalInertia::render($request, 'portal/session-ended', ['variant' => $outcome->langKey()], 403);
        } finally {
            $this->context->forget(remember: false);
        }
    }

    private function evaluateVisit(Request $request, CarbonImmutable $now): PortalVisit|PortalEndedVariant
    {
        $session = $request->session();
        $sessionId = $session->get('portal.work_session_id');
        $tenantId = $session->get('portal.tenant_id');
        $hash = $session->get('portal.token_hash');

        if (! is_string($sessionId) || ! is_string($tenantId) || ! is_string($hash) || $sessionId === '' || $tenantId === '' || $hash === '') {
            return PortalEndedVariant::Reopen;
        }

        $tenant = Tenant::query()->find($tenantId);

        if ($tenant === null || ! $tenant->is_active) {
            return PortalEndedVariant::Invalid;
        }

        $this->context->set($tenant, remember: false);

        $workSession = WorkSession::query()->find($sessionId);

        if ($workSession === null || ! hash_equals($workSession->token_hash, $hash)) {
            return PortalEndedVariant::Invalid;
        }

        $timing = WorkSessionTiming::evaluate($workSession, $now);

        if ($workSession->closed_at !== null) {
            return $workSession->closed_reason === null
                ? PortalEndedVariant::Invalid
                : PortalEndedVariant::forClosed($workSession->closed_reason, $timing->anchor);
        }

        if ($timing->state === WorkSessionState::Expired) {
            try {
                $this->manager->closeIfExpired($workSession, $now);
            } catch (Throwable $e) {
                report($e);
            }

            return $timing->anchor === 'first_work' ? PortalEndedVariant::AutoAfterWork : PortalEndedVariant::AutoAfterOpen;
        }

        $order = PurchaseOrder::query()->find($workSession->purchase_order_id);

        if ($order === null || ! WorkSessionManager::statusAllowsSessions($order->status)) {
            return PortalEndedVariant::Invalid;
        }

        return new PortalVisit($workSession, $order, $hash, $now);
    }
}
