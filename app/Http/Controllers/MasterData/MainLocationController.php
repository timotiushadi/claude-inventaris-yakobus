<?php

namespace App\Http\Controllers\MasterData;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Http\Controllers\Controller;
use App\Http\Controllers\MasterData\Concerns\DiscardsMasterRows;
use App\Http\Controllers\RoomController;
use App\Http\Requests\MasterData\DiscardMasterRequest;
use App\Http\Requests\MasterData\SaveMainLocationRequest;
use App\Models\Location;
use App\Support\MasterData\FixtureAssetUsageProvider;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-L15 Master Lokasi Utama (FR-03, BR-162), checkpoint 3.6. Layar Admin
 * saja (`can:master.other.manage`) -- lihat pengelompokan lokasi, kelola
 * kode 2 digit kelipatan sepuluh. Ruangan sendiri dikelola lewat SCR-E02/E04
 * (lihat {@see RoomController}).
 */
class MainLocationController extends Controller
{
    use DiscardsMasterRows;

    public function __construct(
        protected AssetUsageProvider $usage,
    ) {}

    public function index(): Response
    {
        $locations = Location::query()
            ->where('level', Location::LEVEL_UTAMA)
            ->orderBy('code')
            ->get();

        return Inertia::render('master-data/main-locations', [
            'mainLocations' => $locations->map(fn (Location $location): array => [
                'id' => $location->id,
                'code' => $location->code,
                'name' => $location->name,
                'is_active' => $location->is_active,
                'is_unknown_placeholder' => $location->isUnknownPlaceholder(),
                'room_count' => $location->rooms()->count(),
                'usage' => $this->roomsUsage($location),
            ])->all(),
            'usingFixtureData' => $this->usage instanceof FixtureAssetUsageProvider,
        ]);
    }

    public function store(SaveMainLocationRequest $request): RedirectResponse
    {
        Location::query()->create([
            'code' => $request->validated('code'),
            'name' => $request->validated('name'),
            'is_active' => true,
        ]);
        $this->flashSaved();

        return to_route('master-data.main-locations.index');
    }

    public function update(SaveMainLocationRequest $request, Location $main_location): RedirectResponse
    {
        $main_location->update($request->validated());
        $this->flashSaved();

        return to_route('master-data.main-locations.index');
    }

    public function destroy(DiscardMasterRequest $request): RedirectResponse
    {
        $this->discardAndFlash(Location::class, $request->ids(), 'name');

        return to_route('master-data.main-locations.index');
    }

    /**
     * Jumlah aset di bawah Lokasi Utama ini = jumlah aset seluruh Ruangan
     * di bawahnya (Lokasi Utama sendiri tidak pernah ditempeli aset).
     */
    private function roomsUsage(Location $mainLocation): int
    {
        $counts = $this->usage->countsInActiveTenant('locations');

        return $mainLocation->rooms()->get()
            ->sum(fn (Location $room): int => $counts[$room->assetUsageKey()] ?? 0);
    }
}
