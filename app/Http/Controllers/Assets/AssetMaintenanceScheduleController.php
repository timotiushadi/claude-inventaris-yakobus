<?php

namespace App\Http\Controllers\Assets;

use App\Exceptions\MaintenanceScheduleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Assets\SaveMaintenanceScheduleRequest;
use App\Models\Asset;
use App\Policies\AssetPolicy;
use App\Support\Maintenance\MaintenanceScheduleEditor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

/**
 * Simpan Jadwal Pemeliharaan aset (checkpoint 6.2a, FR-12 Jalur A, BR-169):
 * satu rute `PUT` untuk membuat dan mengubah. Wewenang lewat
 * `can:manageMaintenanceSchedule,asset` ({@see AssetPolicy}); seluruh penulisan
 * lewat {@see MaintenanceScheduleEditor}. Tidak ada rute hapus. Aset tenant
 * lain tidak ditemukan (404, ADR-0001). Layar baca ada di Detail Aset.
 */
class AssetMaintenanceScheduleController extends Controller
{
    public function update(SaveMaintenanceScheduleRequest $request, Asset $asset, MaintenanceScheduleEditor $editor): RedirectResponse
    {
        try {
            $editor->save($asset, $request->validated(), $request->user());
        } catch (MaintenanceScheduleException $exception) {
            Log::info($exception->getMessage(), ['asset_id' => $asset->id, 'reason' => $exception->reason]);

            if ($exception->reason === MaintenanceScheduleException::REASON_CONFLICT) {
                // Dua penyimpan berlomba membuat jadwal pertama: bukan salah isian, jadi toast muat ulang.
                Inertia::flash('toast', ['type' => 'error', 'message' => __('ui.maintenance_schedule.flash.conflict')]);

                return back(303, fallback: route('assets.show', $asset));
            }

            throw $exception->toValidationException();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.maintenance_schedule.flash.saved')]);

        return to_route('assets.show', $asset);
    }
}
