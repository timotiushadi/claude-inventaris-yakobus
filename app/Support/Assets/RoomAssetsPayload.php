<?php

namespace App\Support\Assets;

use App\Models\Location;
use App\Models\User;
use App\Support\Authorization\AbilityResolver;

/**
 * Daftar aset satu Ruangan untuk Halaman QR Ruangan (SCR-D02) dan tab Daftar Aset Detail Ruangan (SCR-E03),
 * checkpoint 5.7 (G-183). Dua bagian TERPISAH menurut keputusan pemilik 14 Oktober 2026: daftar utama hanya
 * aset yang masih dihitung (`dihitung_aset_aktif = true`) dan bagian arsip "Sudah keluar" untuk yang sudah
 * keluar; dasarnya penanda status, bukan nama (BR-165). Bentuk baris = {@see AssetListRowPayload}.
 *
 * Tanpa `asset.view` (G-116) kedua bagian null dan TIDAK ADA kueri aset sama sekali.
 */
class RoomAssetsPayload
{
    /** Batas baris arsip yang dikirim; sisanya cukup diberi tahu lewat `truncated` dan `count`. */
    public const ARCHIVE_LIMIT = 50;

    public function __construct(
        protected AssetListQuery $query,
        protected AssetListRowPayload $rows,
        protected AbilityResolver $abilities,
    ) {}

    /**
     * @param  bool  $paginated  true = D02 (halaman dari query string, tautan paginasi terisi); false = E03
     *                           (selalu halaman pertama, tautan paginasi null: layar menautkan ke Daftar Aset)
     * @return array{assets: array<string, mixed>|null, archived: array{count: int, data: list<array<string, mixed>>, truncated: bool}|null}
     */
    public function for(User $user, Location $room, bool $paginated): array
    {
        if (! $this->abilities->has($user, 'asset.view')) {
            return ['assets' => null, 'archived' => null];
        }

        $active = $this->query->paginateForRoom($room, true, page: $paginated ? null : 1);
        $archived = $this->query->paginateForRoom($room, false, self::ARCHIVE_LIMIT, 1);

        return [
            'assets' => [
                'data' => $this->rows->forAssets($active->getCollection()),
                'total' => $active->total(),
                'current_page' => $active->currentPage(),
                'last_page' => $active->lastPage(),
                'from' => $active->firstItem(),
                'to' => $active->lastItem(),
                'prev_url' => $paginated ? $active->previousPageUrl() : null,
                'next_url' => $paginated ? $active->nextPageUrl() : null,
            ],
            'archived' => [
                'count' => $archived->total(),
                'data' => $this->rows->forAssets($archived->getCollection()),
                'truncated' => $archived->total() > $archived->count(),
            ],
        ];
    }
}
