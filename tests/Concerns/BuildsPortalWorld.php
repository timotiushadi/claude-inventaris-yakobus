<?php

namespace Tests\Concerns;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\WorkSession;
use App\Support\Tenancy\TenantContext;
use App\Support\WorkSessions\IssuedWorkSessionLink;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * Dunia uji Portal Vendor (checkpoint 6.7b): dunia Sesi Kerja ({@see BuildsWorkSessions}) ditambah peramban tiruan
 * ({@see UsesPortalBrowser}). Sesi dan PO dibuat lewat PENULIS RESMI; konteks tenant test dipulihkan manual karena
 * middleware portal SELALU melepas `TenantContext` (F3).
 */
trait BuildsPortalWorld
{
    use BuildsWorkSessions, UsesPortalBrowser;

    protected function restoreTestTenant(): void
    {
        app(TenantContext::class)->set($this->tenant, remember: false);
    }

    /**
     * PO Terbit (atau status lain) dengan satu sesi terbuka; mengembalikan tautan ber-token.
     *
     * @return array{order: PurchaseOrder, link: IssuedWorkSessionLink, token: string, session: WorkSession}
     */
    protected function liveSession(PurchaseOrderStatus $status = PurchaseOrderStatus::Terbit): array
    {
        $this->restoreTestTenant();
        $order = $this->issuedPo($status);
        $link = $this->openSession($order);

        return ['order' => $order, 'link' => $link, 'token' => $link->reveal(), 'session' => $link->session];
    }

    /**
     * POST penukaran token sebagai peramban (Sec-Fetch-Site: same-origin bawaan).
     *
     * @param  array<string, string|null>  $headers
     * @param  array<string, mixed>  $server
     */
    protected function exchange(mixed $token, array $headers = [], array $server = []): TestResponse
    {
        return $this->browsePost('/portal/masuk', ['token' => $token], $headers, $server);
    }

    /**
     * Penukaran sukses + muat H01; mengembalikan respons H01.
     */
    protected function signedInBrowser(string $token, array $server = []): TestResponse
    {
        $response = $this->exchange($token, [], $server);
        $response->assertRedirect(url('/portal'));

        return $this->browseGet('/portal');
    }

    /**
     * Isi cookie portal terenkripsi yang tersimpan di toples (id sesi atau muatan) sebagai teks terdekripsi.
     */
    protected function decryptBrowserCookie(string $name): ?string
    {
        $raw = $this->browserCookieValue($name);

        if ($raw === null) {
            return null;
        }

        return CookieValuePrefix::remove(app('encrypter')->decrypt($raw, false));
    }

    /**
     * Muatan sesi portal (isi `data` cookie, JSON) sebagai larik.
     *
     * @return array<string, mixed>
     */
    protected function portalSessionData(): array
    {
        $envelope = json_decode((string) $this->decryptBrowserCookie('portal_session_data'), true, flags: JSON_THROW_ON_ERROR);

        return json_decode($envelope['data'], true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @return list<array<string, mixed>> event sesi kerja menurut jenis, terlama dulu
     */
    protected function eventsOf(string $type): array
    {
        return DB::table('work_session_events')->where('type', $type)->orderBy('created_at')->get()->map(fn ($row): array => (array) $row)->all();
    }
}
