<?php

namespace App\Http\Controllers\Assets;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assets\StoreAssetTransferRequest;
use App\Models\Asset;
use App\Policies\AssetPolicy;
use App\Support\Assets\AssetMover;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * SCR-F02 Pemindahan Aset Permanen (`asset_transfer`), checkpoint 5.1a.
 * Hanya menerima penambahan riwayat: tidak ada rute ubah atau hapus baris
 * riwayat (BR-20, S-04). Wewenang lewat `can:move,asset` ({@see AssetPolicy});
 * seluruh penulisan lewat {@see AssetMover}.
 *
 * Tanpa try/catch: penolakan bisnis dilempar sebagai `AssetTransferException`
 * yang merender dirinya sendiri (409 untuk data basi, galat validasi untuk
 * larangan lain) dan dicatat satu baris INFO lewat `report()` (G-70).
 */
class AssetTransferController extends Controller
{
    public function store(StoreAssetTransferRequest $request, Asset $asset, AssetMover $mover): RedirectResponse
    {
        $mover->move(
            $asset,
            $request->string('to_location_id')->toString(),
            $request->string('master_transfer_reason_id')->toString(),
            $request->string('expected_location_id')->toString(),
            $request->user(),
            $request->boolean('audit_period_confirmed'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.asset_transfer.flash.saved')]);

        return to_route('assets.show', $asset);
    }
}
