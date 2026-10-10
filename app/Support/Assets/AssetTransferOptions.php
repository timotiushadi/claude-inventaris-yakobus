<?php

namespace App\Support\Assets;

use App\Models\Asset;
use App\Models\Location;
use App\Models\TransferReason;

/**
 * Pilihan isian dialog Pindahkan Aset (SCR-F02), checkpoint 5.1b. Yang
 * ditawarkan harus lolos {@see AssetMover}: Ruangan aktif, tidak dibuang, di
 * tenant aset (BR-139), bukan placeholder "Tidak Diketahui" (G-74, G-103), dan
 * bukan lokasi aset sekarang; Alasan aktif dan tidak dibuang (BR-141). Predikatnya
 * SAMA dengan penulis (sengaja tidak lebih ketat: Lokasi Utama nonaktif tidak
 * ikut menyaring Ruangan, karena penulis juga tidak menolaknya).
 *
 * Baca tenant lewat `TenantScope`; pilihan hanya petunjuk, penulis tetap
 * memeriksa ulang terhadap baris yang terkunci.
 */
class AssetTransferOptions
{
    /**
     * @return array{rooms: array<int, array{id: string, label: string, main_location: string|null}>, reasons: array<int, array{id: string, name: string}>}
     */
    public function for(Asset $asset): array
    {
        return ['rooms' => $this->rooms($asset->location_id), 'reasons' => $this->reasons()];
    }

    /**
     * Ruangan yang boleh dituju. `$exceptLocationId` mengecualikan lokasi sekarang (satu aset);
     * Pemindahan Massal (SCR-F03, 5.3) memanggil dengan null karena aset berasal dari banyak Ruangan.
     *
     * @return array<int, array{id: string, label: string, main_location: string|null}>
     */
    public function rooms(?string $exceptLocationId): array
    {
        return Location::query()
            ->where('level', Location::LEVEL_RUANGAN)
            ->where('is_active', true)
            ->when($exceptLocationId !== null, fn ($query) => $query->whereKeyNot($exceptLocationId))
            ->with('parent')
            ->orderBy('room_number')
            ->get()
            ->reject(fn (Location $room): bool => $room->isUnknownPlaceholderRoom())
            ->map(fn (Location $room): array => [
                'id' => $room->id,
                'label' => "{$room->room_number} · {$room->name}",
                'main_location' => $room->parent?->name,
            ])
            ->values()
            ->all();
    }

    /**
     * Alasan Pemindahan yang boleh dipilih (aktif, belum dibuang, tenant konteks). Satu
     * predikat untuk dialog Pindahkan dan dialog Koreksi (BR-141).
     *
     * @return array<int, array{id: string, name: string}>
     */
    public function reasons(): array
    {
        return TransferReason::query()->active()->orderBy('name')->get()
            ->map(fn (TransferReason $reason): array => ['id' => $reason->id, 'name' => $reason->name])
            ->values()
            ->all();
    }
}
