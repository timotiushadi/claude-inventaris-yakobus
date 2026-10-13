<?php

namespace App\Http\Controllers\Movements;

use App\Exceptions\GiftValuationException;
use App\Http\Controllers\Controller;
use App\Models\InterTenantTransfer;
use App\Models\Tenant;
use App\Policies\InterTenantTransferPolicy;
use App\Support\Concurrency\ConcurrencyFailure;
use App\Support\Transfers\IncomingGrantPayload;
use App\Support\Transfers\InterTenantGrantReceiver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-F13 Terima Hibah (`grants.incoming.index`), SISI TUJUAN, checkpoint 5.6b. Parameter rute
 * `{incoming}` diikat ke catatan Buku jenis Hibah yang MENUJU tenant aktif lewat `transfer_number`
 * (binding di `routes/web.php`): tenant asal, tenant ketiga, dan Pinjam mendapat 404 (ADR-0012 butir 5,
 * BR-145). Wewenang tombol Terima lewat {@see InterTenantTransferPolicy::receiveGrant()} (`can:` di rute);
 * penulisan lewat {@see InterTenantGrantReceiver}. Tujuan tidak membaca aset asal: payload dibangun
 * {@see IncomingGrantPayload} (daftar putih) dari Buku saja.
 *
 * Tombol Terima membuka draft Input Tunggal terisi lalu mengalihkan ke wizard (SCR-C04). Penulisan
 * dibungkus {@see ConcurrencyFailure} (pola G-134 butir 9): deadlock/lock-wait menjadi toast "coba
 * lagi", bukan 500.
 */
class IncomingGrantController extends Controller
{
    public function __construct(protected InterTenantGrantReceiver $receiver) {}

    public function index(Request $request, IncomingGrantPayload $payload): Response
    {
        $user = $request->user();
        $transfers = $this->receiver->listIncoming();
        $codes = Tenant::query()->withTrashed()->pluck('code', 'id');

        return Inertia::render('grants/incoming', [
            'incoming' => $transfers->map(
                fn (InterTenantTransfer $transfer): array => $payload->for(
                    $transfer,
                    (string) $codes->get($transfer->from_tenant_id),
                    $user->can('receiveGrant', $transfer),
                ),
            )->values()->all(),
        ]);
    }

    public function receive(Request $request, InterTenantTransfer $incoming): RedirectResponse
    {
        $draft = null;

        try {
            $written = ConcurrencyFailure::attempt(
                'inter_tenant_grant.receive',
                ['transfer_number' => $incoming->transfer_number],
                function () use ($incoming, $request, &$draft): void {
                    $draft = $this->receiver->openDraft($incoming, $request->user());
                },
            );
        } catch (GiftValuationException $e) {
            // Potret nilai hilang / kebijakan salah: kesalahan pemasangan atau data. Dicatat sebagai galat,
            // pengguna mendapat pesan jelas SEBELUM mengisi wizard (bukan 500).
            report($e);
            Inertia::flash('toast', ['type' => 'error', 'message' => __('ui.inter_tenant_grant.flash.valuation_unavailable')]);

            return back(303, fallback: route('grants.incoming.index'));
        }

        if (! $written || $draft === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('ui.inter_tenant_grant.flash.concurrency_retry')]);

            return back(303, fallback: route('grants.incoming.index'));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.inter_tenant_grant.flash.draft_opened')]);

        return to_route('assets.drafts.edit', $draft);
    }
}
