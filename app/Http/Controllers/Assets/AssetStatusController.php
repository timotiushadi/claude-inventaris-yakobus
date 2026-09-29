<?php

namespace App\Http\Controllers\Assets;

use App\Exceptions\AssetStatusException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Assets\ChangeAssetStatusRequest;
use App\Models\Asset;
use App\Models\MasterStatus;
use App\Policies\AssetPolicy;
use App\Support\Assets\AssetStatusChanger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * SCR-C16 Ubah Status Aset di luar audit (`asset_status_change`), checkpoint
 * 4.4a. Hanya menerima penambahan riwayat: tidak ada rute ubah atau hapus
 * baris riwayat (S-04). Wewenang lewat `can:changeStatus,asset`
 * ({@see AssetPolicy}); seluruh penulisan lewat
 * {@see AssetStatusChanger}.
 */
class AssetStatusController extends Controller
{
    public function store(ChangeAssetStatusRequest $request, Asset $asset, AssetStatusChanger $changer): RedirectResponse
    {
        $target = MasterStatus::withTrashed()->findOrFail($request->string('status_id')->toString());

        try {
            $changer->changeManually($asset, $target, $request->user(), $request->validated('note'));
        } catch (AssetStatusException $exception) {
            // Pesan pengecualian hanya untuk log; layar memakai teks dari lang/.
            Log::info($exception->getMessage(), ['asset_id' => $asset->id, 'reason' => $exception->reason]);

            throw ValidationException::withMessages([$exception->field() => __($exception->translationKey())]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.asset_status_change.flash.saved')]);

        return to_route('assets.show', $asset);
    }
}
