<?php

namespace App\Http\Controllers;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Http\Controllers\MasterData\MainLocationController;
use App\Models\Location;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-E01 Daftar Lokasi Utama (`location_list`), checkpoint 3.6. Layar
 * lihat bagi seluruh 7 role (`can:location.view`) -- pengelolaan kode ada
 * di SCR-L15 ({@see MainLocationController}),
 * daftar Ruangan ada di SCR-E02 ({@see RoomController}).
 *
 * Tabel disaring ke tenant aktif saja (§0.1); kolom tenant pemilik sengaja
 * tidak dikirim (v2.0 -- H-27, U-35).
 */
class LocationController extends Controller
{
    public function __construct(
        protected AssetUsageProvider $usage,
    ) {}

    public function index(): Response
    {
        $mainLocations = Location::query()
            ->where('level', Location::LEVEL_UTAMA)
            ->orderBy('code')
            ->get();

        $counts = $this->usage->countsInActiveTenant('locations');

        return Inertia::render('locations/index', [
            'mainLocations' => $mainLocations->map(fn (Location $location): array => [
                'id' => $location->id,
                'code' => $location->code,
                'name' => $location->name,
                'is_unknown_placeholder' => $location->isUnknownPlaceholder(),
                'room_count' => $location->rooms()->count(),
                'asset_count' => $location->rooms()->get()->sum(
                    fn (Location $room): int => $counts[$room->assetUsageKey()] ?? 0
                ),
            ])->all(),
        ]);
    }
}
