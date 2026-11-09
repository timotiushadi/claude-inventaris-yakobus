<?php

namespace App\Support\Portal;

use App\Enums\WorkSessionCloseReason;
use App\Enums\WorkSessionState;
use App\Models\Tenant;
use App\Models\WorkSession;
use App\Support\Tenancy\TenantContext;
use App\Support\WorkSessions\WorkSessionManager;
use App\Support\WorkSessions\WorkSessionTiming;
use App\Support\WorkSessions\WorkSessionToken;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use SensitiveParameter;
use Throwable;

/**
 * Penukaran token vendor menjadi sesi portal (checkpoint 6.7b, ADR-0013 butir 4, 8, 10; DA-6.7b-5).
 *
 * Urutan (setiap gagal berhenti lebih awal): (1) bukan string = gagal; (2) {@see WorkSessionToken::parse()} (murni, TANPA
 * query); (3) kode tenant memilih tenant dari tabel `tenants` (tanpa scope), tak ada/nonaktif = gagal sesudah SATU query;
 * (4) `TenantContext::set(tenant, remember: false)` lalu sesi dicari DI DALAM `TenantScope` lewat `token_hash`, dipastikan
 * `hash_equals`; (5) {@see WorkSessionManager::signIn()} (transaksi pendek sendiri). `TenantContext` SELALU dilepas di
 * `finally`. Semua kegagalan token (cacat, tidak dikenal, kode salah, tenant nonaktif) menghasilkan varian `Invalid` yang SAMA;
 * log info hanya memuat kelas penyebab, tidak pernah token, rahasia, atau sidik. Tidak memakai `withoutGlobalScope` maupun
 * `runWithout()`. Perbandingan sidik memakai `hash_equals` (tanpa bcrypt/sleep; selisih waktu kode-tenant diterima ADR butir 10).
 */
class PortalTokenExchange
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly WorkSessionManager $manager,
    ) {}

    public function exchange(#[SensitiveParameter] mixed $raw, CarbonInterface $now): PortalExchangeResult
    {
        if (! is_string($raw)) {
            return $this->reject('malformed');
        }

        $parsed = WorkSessionToken::parse($raw);

        if ($parsed === null) {
            return $this->reject('malformed');
        }

        $tenant = Tenant::query()->where('code', $parsed['code'])->first();

        if ($tenant === null) {
            return $this->reject('unknown_tenant');
        }

        if (! $tenant->is_active) {
            return $this->reject('inactive_tenant');
        }

        $this->context->set($tenant, remember: false);

        try {
            return $this->exchangeInTenant($tenant, $parsed['secret'], $now);
        } finally {
            $this->context->forget(remember: false);
        }
    }

    private function exchangeInTenant(Tenant $tenant, #[SensitiveParameter] string $secret, CarbonInterface $now): PortalExchangeResult
    {
        $hash = WorkSessionToken::hashSecret($secret);
        $session = WorkSession::query()->where('token_hash', $hash)->first();

        if ($session === null || ! hash_equals($session->token_hash, $hash)) {
            return $this->reject('unknown_secret');
        }

        $expiredBefore = WorkSessionTiming::evaluate($session, $now);

        try {
            $result = $this->manager->signIn($session, $hash, $now);
        } catch (Throwable $e) {
            // Kegagalan menulis TIDAK membatalkan penolakan (ADR butir 5): sesi yang sudah lewat batas tetap ditolak
            // dengan varian otomatis. Jejak pengecualian tidak memuat rahasia (#[SensitiveParameter]).
            report($e);

            if ($session->closed_at === null && $expiredBefore->state === WorkSessionState::Expired) {
                return PortalExchangeResult::rejected(PortalEndedVariant::forClosed(WorkSessionCloseReason::Otomatis, $expiredBefore->anchor));
            }

            throw $e;
        }

        if ($result->signedIn) {
            return PortalExchangeResult::signedIn((string) $session->getKey(), (string) $tenant->getKey(), $hash);
        }

        if ($result->closed && $result->reason !== null && $result->anchor !== null) {
            Log::info('portal.exchange.rejected', ['cause' => 'closed']);

            return PortalExchangeResult::rejected(PortalEndedVariant::forClosed($result->reason, $result->anchor));
        }

        return $this->reject('invalid');
    }

    private function reject(string $cause): PortalExchangeResult
    {
        Log::info('portal.exchange.rejected', ['cause' => $cause]);

        return PortalExchangeResult::rejected(PortalEndedVariant::Invalid);
    }
}
