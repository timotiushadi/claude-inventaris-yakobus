<?php

namespace App\Http\Controllers;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Http\Controllers\MasterData\Concerns\DiscardsMasterRows;
use App\Http\Requests\MasterData\SaveRoomRequest;
use App\Models\Location;
use App\Models\LocationCharacteristic;
use App\Models\LocationCharacteristicHistory;
use App\Support\Assets\RoomAssetsPayload;
use App\Support\Authorization\AbilityResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-E02 Daftar Ruangan (`room_list`), SCR-E04 Form Ruangan (`room_form`,
 * checkpoint 3.6), dan SCR-E03 Detail Ruangan (`room_detail`, checkpoint
 * 3.7 -- tab Karakteristik, Daftar Aset, QR Ruangan, Riwayat Perubahan
 * dirender satu halaman, ditukar di klien tanpa navigasi terpisah).
 *
 * Melihat: seluruh 7 role (`can:location.view`). Menambah/mengubah data
 * Ruangan: Admin saja (`can:master.other.manage`). Kelola Karakteristik
 * (SCR-E05) ada kapabilitas sendiri, lihat
 * {@see LocationCharacteristicController}.
 *
 * Hapus/nonaktifkan Ruangan belum ada layar yang menjangkaunya.
 */
class RoomController extends Controller
{
    use DiscardsMasterRows;

    public function __construct(
        protected AssetUsageProvider $usage,
        protected RoomAssetsPayload $roomAssets,
        protected AbilityResolver $abilities,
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
                // G-108 lunas (5.7): satu aturan dengan penulis pemindahan (induk berkode 99), bukan kode baris sendiri.
                'is_unknown_placeholder' => $room->isUnknownPlaceholderRoom(),
                'photo_url' => $room->photo_path !== null ? Storage::disk('public')->url($room->photo_path) : null,
                'usage' => $counts[$room->id] ?? 0,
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

        $oldName = $room->name;
        $room->update($data);

        if ($room->wasChanged('name')) {
            LocationCharacteristicHistory::query()->create([
                'tenant_id' => $room->tenant_id,
                'location_id' => $room->id,
                'before_json' => ['name' => $oldName],
                'after_json' => ['name' => $room->name],
                'changed_by' => Auth::id(),
            ]);
        }

        $this->flashSaved();

        return to_route('locations.rooms.index');
    }

    /**
     * SCR-E03 Detail Ruangan -- karakteristik, riwayat, dan tautan QR
     * Ruangan sungguhan. Tab Daftar Aset sungguhan sejak 5.7 (halaman pertama
     * aset aktif + arsip, {@see RoomAssetsPayload}); tombol Mulai Audit tetap
     * nonaktif beralasan karena modul periode audit belum ada (BR-58, Fase 7).
     */
    public function show(Request $request, Location $room): Response
    {
        abort_if(! $room->isRoom(), 404);

        $room->loadMissing(['parent', 'characteristics' => fn ($query) => $query->orderBy('created_at')->orderBy('id'), 'characteristicHistories.changedBy']);

        return Inertia::render('locations/rooms/show', [
            'room' => [
                'id' => $room->id,
                'code' => $room->code,
                'room_number' => $room->room_number,
                'name' => $room->name,
                'main_location_id' => $room->parent_id,
                'main_location_name' => $room->parent?->name,
                'is_active' => $room->is_active,
                'photo_url' => $room->photo_path !== null ? Storage::disk('public')->url($room->photo_path) : null,
                'usage' => $this->usage->countInActiveTenant('locations', $room->id),
            ],
            'characteristics' => $room->characteristics->map(fn (LocationCharacteristic $row): array => [
                'id' => $row->id,
                'name' => $row->name,
                'quantity' => (string) $row->quantity,
                'unit' => $row->unit,
                'notes' => $row->notes,
            ])->all(),
            'history' => $room->characteristicHistories->map(fn (LocationCharacteristicHistory $entry): array => [
                'id' => $entry->id,
                'changes' => $entry->describeChanges(),
                'actor' => $entry->changedBy->name,
                'created_at' => $entry->created_at->translatedFormat('d M Y'),
            ])->all(),
            'qrUrl' => $room->qr_url,
            // Tab Daftar Aset (5.7): halaman pertama aset aktif + bagian arsip; null bila tanpa `asset.view` (G-116).
            ...$this->roomAssets->for($request->user(), $room, paginated: false),
            'can' => ['view_assets' => $this->abilities->has($request->user(), 'asset.view')],
            'canManageRoom' => Gate::forUser($request->user())->allows('master.other.manage'),
            'canManageCharacteristics' => Gate::forUser($request->user())->allows('master.room-characteristic.manage'),
        ]);
    }
}
