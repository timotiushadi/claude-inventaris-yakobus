<?php

namespace App\Support\Tenancy;

use App\Models\Location;
use App\Models\User;
use App\Support\Authorization\AbilityResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Mengingat tautan QR Ruangan yang dibuka sebelum tenant aktif ada, supaya setelah login dan memilih tenant
 * pengguna kembali ke ruangan itu (keputusan pemilik 14 Oktober 2026, checkpoint 5.7, G-183). Tingkat A:
 *
 * - Yang disimpan di session SERVER hanya ID ruangan (UUID huruf kecil) yang dibaca dari parameter rute
 *   `qr.rooms.show` milik permintaan itu sendiri, BUKAN URL dan bukan masukan klien lain. Pengalihan akhirnya
 *   dibangun dari rute `qr.rooms.show` sendiri, jadi tidak ada jalan menuju situs luar.
 * - Mekanisme `url.intended` Laravel sengaja TIDAK dipakai untuk tujuan ini: Fortify mengonsumsinya saat login
 *   (sebelum pemilihan tenant), `intended()` memercayai URL apa pun yang tersimpan, dan nilai itu bisa terisi dari
 *   halaman mana pun. Kunci sendiri ini sempit dan divalidasi ulang.
 * - Hanya GET rute QR Ruangan dengan UUID sah. Navigasi Inertia biasa (header `X-Inertia` dan
 *   `X-Requested-With`) TETAP menyimpan, karena login Inertia di peramban mengikuti pengalihan `intended`
 *   Fortify ke tautan QR lewat XHR berheader itu. Yang tidak menyimpan: POST, permintaan JSON, reload parsial
 *   Inertia, dan prefetch. Permintaan lain tidak menghapus tujuan yang tersimpan (prefetch di layar pemilihan tenant tidak boleh
 *   menghilangkannya); tujuan basi gugur sendiri sesudah {@see self::TTL_MINUTES} menit.
 * - Saat dipakai ({@see self::pull()}), tujuan divalidasi ulang terhadap tenant yang BARU dipilih: ruangan
 *   harus ada di tenant itu (TenantScope) dan pengguna memegang `location.view` di sana. Gagal = null
 *   (pemanggil ke dashboard). Kunci selalu dihapus dari session saat dibaca.
 */
class PendingRoomDestination
{
    public const SESSION_KEY = 'pending_room_destination';

    public const ROUTE = 'qr.rooms.show';

    public const TTL_MINUTES = 30;

    public function __construct(protected AbilityResolver $abilities) {}

    /**
     * Dipanggil `RequireTenantContext` tepat sebelum mengalihkan ke pemilihan tenant.
     */
    public function remember(Request $request): void
    {
        $room = $request->route('room');

        if (
            ! $request->isMethod('GET')
            || $request->expectsJson()
            || $request->headers->has('X-Inertia-Partial-Data')
            || $request->headers->has('X-Inertia-Partial-Component')
            || $this->isPrefetch($request)
            || ! $request->routeIs(self::ROUTE)
            || ! is_string($room)
            || ! Str::isUuid($room)
            || ! $request->hasSession()
        ) {
            return;
        }

        $request->session()->put(self::SESSION_KEY, ['room' => strtolower($room), 'at' => now()->getTimestamp()]);
    }

    protected function isPrefetch(Request $request): bool
    {
        return strtolower((string) $request->headers->get('Purpose')) === 'prefetch'
            || str_starts_with(strtolower((string) $request->headers->get('Sec-Purpose')), 'prefetch');
    }

    /**
     * Dipanggil sesudah tenant baru ditetapkan. Mengembalikan alamat tujuan relatif (dibangun dari rute sendiri) atau null.
     */
    public function pull(Request $request, User $user): ?string
    {
        $stored = $request->session()->pull(self::SESSION_KEY);

        if (
            ! is_array($stored)
            || ! is_string($stored['room'] ?? null)
            || ! is_int($stored['at'] ?? null)
            || ! Str::isUuid($stored['room'])
            || now()->getTimestamp() - $stored['at'] > self::TTL_MINUTES * 60
            || ! $this->abilities->has($user, 'location.view')
        ) {
            return null;
        }

        // Dibaca lewat TenantScope: ruangan tenant lain, Lokasi Utama, dan baris dibuang tidak ditemukan.
        $room = Location::query()->where('level', Location::LEVEL_RUANGAN)->find($stored['room']);

        return $room === null ? null : route(self::ROUTE, $room, absolute: false);
    }
}
