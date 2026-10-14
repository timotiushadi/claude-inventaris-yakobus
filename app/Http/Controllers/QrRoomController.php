<?php

namespace App\Http\Controllers;

use App\Exceptions\AssetTransferException;
use App\Models\Location;
use App\Models\LocationCharacteristic;
use App\Support\Assets\AssetTransferOptions;
use App\Support\Assets\RoomAssetsPayload;
use App\Support\Authorization\AbilityResolver;
use App\Support\Tenancy\PendingRoomDestination;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-D02 Halaman QR Ruangan (`room_qr_page`), layar lapangan -- checkpoint 5.7 (G-98, G-99, G-183). Tautan
 * tetap QR Ruangan (checkpoint 3.7, keputusan K-5): rute `/qr/ruangan/{room}` dicetak di QR dan tidak pernah
 * berubah. Wewenang rute: `location.view`; isi lain mengikuti kapabilitas masing-masing (`asset.view` untuk
 * daftar aset, G-116; tombol Pindahkan ke Sini `asset.move`; Pindai `asset.scan-qr`; Tambah Aset `asset.manage`).
 *
 * `{room}` sengaja string, bukan binding model: tamu atau pengguna tanpa tenant aktif harus dialihkan oleh
 * middleware `tenant` (yang juga mengingat tujuannya, lihat {@see PendingRoomDestination}), dan binding model
 * bertenant akan melempar galat konteks sebelum middleware itu jalan. Ruangan dicari di sini lewat
 * `TenantScope`: Lokasi Utama, Ruangan yang dibuang, dan Ruangan tenant lain semuanya 404 (C27, G-53, G-68).
 *
 * Props sengaja daftar putih: tanpa `tenant_id`, `code`, `qr_url`, riwayat karakteristik, atau pilihan tujuan.
 */
class QrRoomController extends Controller
{
    public function __construct(
        protected AbilityResolver $abilities,
        protected AssetTransferOptions $transferOptions,
        protected RoomAssetsPayload $roomAssets,
    ) {}

    public function show(Request $request, string $room): Response
    {
        abort_unless(Str::isUuid($room), 404);

        $room = Location::query()->with('parent')->findOrFail(strtolower($room));
        abort_if(! $room->isRoom(), 404);

        $user = $request->user();
        $canMove = $this->abilities->has($user, 'asset.move');
        $blocked = $canMove ? $this->transferOptions->destinationBlockedReason($room) : null;

        return Inertia::render('qr/room', [
            'room' => [
                'id' => $room->id,
                'room_number' => $room->room_number,
                'name' => $room->name,
                'main_location_name' => $room->parent?->name,
                'photo_url' => $room->photo_path !== null ? Storage::disk('public')->url($room->photo_path) : null,
                'is_active' => $room->is_active,
                'is_unknown_placeholder' => $room->isUnknownPlaceholderRoom(),
            ],
            'characteristics' => $room->characteristics()->orderBy('created_at')->orderBy('id')->get()->map(fn (LocationCharacteristic $row): array => [
                'id' => $row->id,
                'name' => $row->name,
                'quantity' => (string) $row->quantity,
                'unit' => $row->unit,
                'notes' => $row->notes,
            ])->all(),
            ...$this->roomAssets->for($user, $room, paginated: true),
            'can' => [
                'view_assets' => $this->abilities->has($user, 'asset.view'),
                'move_here' => $canMove,
                'scan' => $this->abilities->has($user, 'asset.scan-qr'),
                'add_asset' => $this->abilities->has($user, 'asset.manage'),
            ],
            'move_here_blocked_reason' => match ($blocked) {
                AssetTransferException::REASON_DESTINATION_UNAVAILABLE => __('ui.room_qr.move_here.blocked_inactive'),
                AssetTransferException::REASON_DESTINATION_PLACEHOLDER => __('ui.room_qr.move_here.blocked_placeholder'),
                default => null,
            },
        ]);
    }
}
