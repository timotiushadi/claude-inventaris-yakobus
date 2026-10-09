<?php

namespace App\Http\Controllers\Assets;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assets\StoreAssetTransferCancellationRequest;
use App\Models\Asset;
use App\Models\AssetTransfer;
use App\Policies\AssetPolicy;
use App\Support\Assets\AssetMover;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * SCR-F09 Koreksi Pemindahan (checkpoint 5.2, BR-143, G-84). Hanya menambah
 * baris pembatalan: tidak ada rute ubah atau hapus riwayat (BR-20, S-04).
 * Wewenang lewat `can:move,asset` ({@see AssetPolicy}); `scopeBindings()`
 * memastikan baris milik aset di URL (milik aset lain = 404); seluruh
 * penulisan lewat {@see AssetMover::cancelTransfer()}.
 *
 * Tanpa try/catch: penolakan bisnis dilempar sebagai `AssetTransferException`
 * yang merender dirinya sendiri (409/toast untuk konflik, galat validasi
 * untuk larangan lain) dan dicatat satu baris INFO lewat `report()`.
 */
class AssetTransferCancellationController extends Controller
{
    public function store(StoreAssetTransferCancellationRequest $request, Asset $asset, AssetTransfer $transfer, AssetMover $mover): RedirectResponse
    {
        $mover->cancelTransfer(
            $transfer,
            $request->string('master_transfer_reason_id')->toString(),
            $request->user(),
            $request->boolean('audit_period_confirmed'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.movement_correction.flash.saved')]);

        return back(fallback: route('movements.index'));
    }
}
