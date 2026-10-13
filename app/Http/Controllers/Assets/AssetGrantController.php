<?php

namespace App\Http\Controllers\Assets;

use App\Exceptions\InterTenantGrantException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Assets\StoreGrantRequest;
use App\Models\Asset;
use App\Models\InterTenantTransfer;
use App\Models\Tenant;
use App\Policies\AssetPolicy;
use App\Support\Concurrency\ConcurrencyFailure;
use App\Support\Tenancy\TenantContext;
use App\Support\Transfers\InterTenantGrantor;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-F08 Hibah Antar Tenant (`grant_create`), checkpoint 5.6a: halaman pengajuan dan penyimpanannya.
 * Wewenang lewat `can:grant,asset` ({@see AssetPolicy}); seluruh penulisan lewat
 * {@see InterTenantGrantor}. Aset asal TIDAK disentuh saat diajukan; status Dihibahkan baru dipasang
 * saat BA final diunggah (SCR-F12).
 *
 * Penolakan bisnis dilempar sebagai {@see InterTenantGrantException} yang merender dirinya sendiri
 * (409/toast untuk konflik, galat validasi 422 untuk larangan). Hanya kegagalan proses basis data
 * (deadlock, batas tunggu kunci) ditangkap lewat {@see ConcurrencyFailure}: toast "coba lagi" (S8).
 */
class AssetGrantController extends Controller
{
    public function create(Asset $asset, InterTenantGrantor $grantor, TenantContext $context): Response
    {
        $asset->load(['item', 'category', 'location', 'status']);
        // Petunjuk TANPA kunci dari satu sumber aturan; yang menentukan tetap pengajuan itu sendiri (S-01).
        $reason = $grantor->blockingReason($asset);

        return Inertia::render('assets/grants/create', [
            'asset' => [
                'id' => $asset->id,
                'asset_number' => $asset->asset_number,
                'name' => $asset->item->name,
                'name_note' => $asset->name_note,
                'room' => $asset->location->room_number === null || $asset->location->room_number === ''
                    ? $asset->location->name
                    : "{$asset->location->room_number} · {$asset->location->name}",
                'status' => $asset->status->name,
                'acquisition_value' => $asset->acquisition_value,
                'book_value_accounting' => $asset->book_value_accounting,
                'book_value_tax' => $asset->book_value_tax,
            ],
            'grant_blocked_reason' => $reason === null ? null : InterTenantGrantException::messageFor($reason),
            'target_tenants' => Tenant::query()->where('is_active', true)->whereKeyNot($context->id())->orderBy('code')->get(['id', 'code', 'name'])
                ->map(fn (Tenant $tenant): array => ['id' => $tenant->id, 'code' => $tenant->code, 'name' => $tenant->name])->values()->all(),
            'defaults' => ['to_tenant_id' => null],
        ]);
    }

    public function store(StoreGrantRequest $request, Asset $asset, InterTenantGrantor $grantor): RedirectResponse
    {
        // Tenant tujuan dibaca termasuk yang terhapus lunak: Grantor yang menolaknya (422 pada `to_tenant_id`).
        $target = Tenant::withTrashed()->findOrFail($request->string('to_tenant_id')->toString());
        $transfer = null;

        $written = ConcurrencyFailure::attempt(
            'inter_tenant_grant.request',
            ['asset_id' => $asset->id],
            function () use ($grantor, $asset, $target, $request, &$transfer): void {
                $transfer = $grantor->request($asset, $target, $request->user());
            },
        );

        if (! $written || ! $transfer instanceof InterTenantTransfer) {
            // Korban deadlock / batas tunggu kunci: InnoDB sudah membatalkan seluruh transaksi.
            Inertia::flash('toast', ['type' => 'error', 'message' => __('ui.inter_tenant_grant.flash.concurrency_retry')]);

            return back(303, fallback: route('assets.show', $asset));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.inter_tenant_grant.flash.requested')]);

        return to_route('grants.show', $transfer);
    }
}
