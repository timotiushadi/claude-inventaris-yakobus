<?php

namespace App\Http\Controllers;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Http\Controllers\MasterData\Concerns\DiscardsMasterRows;
use App\Http\Requests\MasterData\SaveRoomRequest;
use App\Models\Location;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-E02 Daftar Ruangan (`room_list`) + SCR-E04 Form Ruangan (`room_form`),
 * checkpoint 3.6. Melihat: seluruh 7 role (`can:location.view`). Menambah:
 * Admin saja (`can:master.other.manage`, UI Blueprint §7 baris SCR-E04).
 *
 * Detail Ruangan (SCR-E03), Karakteristik (SCR-E05), dan QR (SCR-E06/E07)
 * adalah checkpoint 3.7 -- belum ada di sini, termasuk hapus/nonaktifkan
 * Ruangan (belum ada layar yang menjangkaunya).
 */
class RoomController extends Controller
{
    use DiscardsMasterRows;

    public function __construct(
        protected AssetUsageProvider $usage,
    ) {}

    public function index(Request $request): Response
    {
        $mainLocations = Location::query()->where('level', Location::LEVEL_UTAMA)->orderBy('code')->get();
        $counts = $this->usage->countsInActiveTenant('locations');

        $rooms = Location::query()
            ->with('parent')
            ->where('level', Location::LEVEL_RUANGAN)
            ->orderBy('room_number')
            ->get();

        return Inertia::render('locations/rooms/index', [
            'rooms' => $rooms->map(fn (Location $room): array => [
                'id' => $room->id,
                'room_number' => $room->room_number,
                'name' => $room->name,
                'main_location_id' => $room->parent_id,
                'main_location_name' => $room->parent?->name,
                'is_active' => $room->is_active,
                'is_unknown_placeholder' => $room->isUnknownPlaceholder(),
                'photo_url' => $room->photo_path !== null ? Storage::disk('public')->url($room->photo_path) : null,
                'usage' => $counts[$room->assetUsageKey()] ?? 0,
            ])->all(),
            'mainLocations' => $mainLocations->map(fn (Location $location): array => [
                'id' => $location->id,
                'code' => $location->code,
                'name' => $location->name,
                'next_room_code' => Location::nextRoomCodeSuggestion($location->id),
            ])->all(),
            'canManage' => Gate::forUser($request->user())->allows('master.other.manage'),
        ]);
    }

    public function store(SaveRoomRequest $request): RedirectResponse
    {
        Location::query()->create([
            'parent_id' => $request->validated('main_location_id'),
            'code' => $request->validated('code'),
            'name' => $request->validated('name'),
            'photo_path' => $request->file('photo')?->store('locations/rooms', 'public'),
            'is_active' => true,
        ]);
        $this->flashSaved();

        return to_route('locations.rooms.index');
    }

    public function update(SaveRoomRequest $request, Location $room): RedirectResponse
    {
        $data = $request->safe()->only(['name', 'code', 'is_active']);
        $data['parent_id'] = $request->validated('main_location_id');

        if ($request->hasFile('photo')) {
            if ($room->photo_path !== null) {
                Storage::disk('public')->delete($room->photo_path);
            }

            $data['photo_path'] = $request->file('photo')?->store('locations/rooms', 'public');
        }

        $room->update($data);
        $this->flashSaved();

        return to_route('locations.rooms.index');
    }
}
