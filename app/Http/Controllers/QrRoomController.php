<?php

namespace App\Http\Controllers;

use App\Models\Location;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tautan tetap QR Ruangan (checkpoint 3.7, keputusan K-5): rute
 * `/qr/ruangan/{room}` dicetak di QR dan tidak pernah berubah. Halaman
 * sungguhan ("Halaman QR Ruangan", Grup D) belum dibangun -- sampai saat itu
 * layar ini hanya menampilkan identitas Ruangan dan pesan "segera hadir",
 * supaya QR yang sudah ditempel/dicetak tidak perlu diganti nanti.
 */
class QrRoomController extends Controller
{
    public function show(Location $room): Response
    {
        abort_if(! $room->isRoom(), 404);

        $room->loadMissing('parent');

        return Inertia::render('qr/room-placeholder', [
            'room' => [
                'id' => $room->id,
                'room_number' => $room->room_number,
                'name' => $room->name,
                'main_location_name' => $room->parent?->name,
                'photo_url' => $room->photo_path !== null ? Storage::disk('public')->url($room->photo_path) : null,
            ],
        ]);
    }
}
