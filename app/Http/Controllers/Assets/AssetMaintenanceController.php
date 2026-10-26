<?php

namespace App\Http\Controllers\Assets;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assets\StoreMaintenanceRecordRequest;
use App\Models\Asset;
use App\Models\AssetMaintenance;
use App\Policies\AssetPolicy;
use App\Support\Maintenance\MaintenancePhotoFiles;
use App\Support\Maintenance\MaintenanceRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Catat Pemeliharaan Internal dan penyajian fotonya (checkpoint 6.3a, FR-12 Jalur A). Wewenang catat
 * lewat `can:recordMaintenance,asset` ({@see AssetPolicy}); seluruh penulisan lewat
 * {@see MaintenanceRecorder}, yang penolakannya merender dirinya sendiri (422 atau toast).
 * Foto dilayani di sini (disk privat dari konfigurasi), untuk pemegang `asset.view` (grup rute);
 * aset atau catatan tenant lain 404 (ADR-0001). Tanpa rute ubah/hapus (BR-20, S-04). Layar tab
 * Riwayat Pemeliharaan menyusul di 6.3b.
 */
class AssetMaintenanceController extends Controller
{
    public function store(StoreMaintenanceRecordRequest $request, Asset $asset, MaintenanceRecorder $recorder): RedirectResponse
    {
        $recorder->record(
            $asset,
            $request->safe()->except(['photo_before', 'photo_after']),
            $request->file('photo_before'),
            $request->file('photo_after'),
            $request->user(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.maintenance_record.flash.saved')]);

        return to_route('assets.show', $asset);
    }

    public function photo(Asset $asset, AssetMaintenance $maintenance, string $kind): StreamedResponse
    {
        $path = $kind === 'before' ? $maintenance->photo_before_path : $maintenance->photo_after_path;
        $disk = MaintenancePhotoFiles::disk();

        abort_unless(
            in_array($kind, MaintenancePhotoFiles::KINDS, true)
            && MaintenancePhotoFiles::belongsToAsset($path, $asset->tenant_id, $asset->id)
            && Storage::disk($disk)->exists((string) $path),
            404,
        );

        return Storage::disk($disk)->response((string) $path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ], 'inline');
    }
}
