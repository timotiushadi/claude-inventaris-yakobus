<?php

namespace App\Support\Scan;

use App\Enums\ScanCodeKind;
use App\Models\Asset;
use App\Models\Location;
use Illuminate\Support\Str;

/**
 * Menggolongkan teks hasil pemindaian atau ketikan manual (SCR-D01, UI
 * Blueprint §4.2, checkpoint 4.6): nomor aset, URL QR Ruangan, atau tidak
 * dikenali. Tanpa efek samping: tidak menulis apa pun dan tidak mencatat scan.
 *
 * Pencarian memakai query biasa, jadi `TenantScope` membatasinya ke tenant
 * aktif (ADR-0001): nomor aset atau ruangan tenant lain berakhir sebagai
 * "tidak ditemukan", persis sama dengan yang memang tidak ada. Host URL
 * sengaja tidak dicocokkan (QR lama dari domain berbeda tetap terbaca);
 * tujuan pengalihan dibangun ulang pemanggil dari rute sendiri, bukan dari
 * masukan.
 */
class ScanCodeResolver
{
    /** Pola nomor aset: {kode tenant}-{kode kategori}-{urut 6 digit}-{tahun}. */
    private const ASSET_NUMBER_PATTERN = '/^[A-Z0-9]{1,8}-\d{3}-\d{6}-\d{4}$/';

    /** Path tetap QR Ruangan (rute `qr.rooms.show`, keputusan K-5). */
    private const ROOM_PATH_PATTERN = '#^/qr/ruangan/([^/]+)/?$#';

    public const CLASS_ASSET_NUMBER = 'asset_number';

    public const CLASS_ROOM = 'room';

    public const CLASS_UNRECOGNIZED = 'unrecognized';

    public function resolve(string $code): ScanResult
    {
        $class = self::classify($code);

        if ($class['kind'] === self::CLASS_ASSET_NUMBER) {
            $asset = Asset::query()->where('asset_number', $class['value'])->first();

            return $asset === null
                ? new ScanResult(ScanCodeKind::AssetNotFound)
                : new ScanResult(ScanCodeKind::Asset, asset: $asset);
        }

        if ($class['kind'] !== self::CLASS_ROOM) {
            return new ScanResult(ScanCodeKind::Unrecognized);
        }

        // find() ikut TenantScope dan menyingkirkan ruangan yang sudah dibuang.
        $room = Location::query()->find($class['value']);

        return $room === null || ! $room->isRoom()
            ? new ScanResult(ScanCodeKind::RoomNotFound)
            : new ScanResult(ScanCodeKind::Room, room: $room);
    }

    /**
     * Pengenal POLA murni (checkpoint 6.8a, ADR-0013 butir 3, m4): tanpa query dan tanpa tenant, normalisasi yang sama dengan
     * {@see self::resolve()}. `asset_number` = teks yang cocok pola nomor aset (sudah huruf besar, untuk dicari pemanggil DI ANTARA
     * barisnya sendiri, mis. baris PO sesi vendor), `room` = UUID Ruangan dari URL QR Ruangan, selain itu `unrecognized`.
     *
     * @return array{kind: string, value: string|null}
     */
    public static function classify(string $code): array
    {
        $code = self::normalizeCode($code);
        $assetNumber = Str::upper($code);

        if (preg_match(self::ASSET_NUMBER_PATTERN, $assetNumber) === 1) {
            return ['kind' => self::CLASS_ASSET_NUMBER, 'value' => $assetNumber];
        }

        $roomId = self::roomIdFromCode($code);

        return $roomId === null
            ? ['kind' => self::CLASS_UNRECOGNIZED, 'value' => null]
            : ['kind' => self::CLASS_ROOM, 'value' => $roomId];
    }

    /**
     * Buang spasi, NBSP, zero-width space, dan baris baru di ujung, dan
     * samakan tanda pisah unik (U+2010, U+2011, en dash, em dash, minus
     * U+2212) menjadi tanda hubung biasa.
     */
    private static function normalizeCode(string $code): string
    {
        $code = preg_replace('/^[\s\p{Z}\x{200B}\x{FEFF}]+|[\s\p{Z}\x{200B}\x{FEFF}]+$/u', '', $code) ?? $code;

        return str_replace(["\u{2010}", "\u{2011}", "\u{2013}", "\u{2014}", "\u{2212}"], '-', $code);
    }

    /**
     * UUID Ruangan dari URL http(s) berpath `/qr/ruangan/{uuid}`, atau null.
     */
    private static function roomIdFromCode(string $code): ?string
    {
        $parts = parse_url($code);

        if ($parts === false || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return null;
        }

        if (preg_match(self::ROOM_PATH_PATTERN, $parts['path'] ?? '', $matches) !== 1) {
            return null;
        }

        return Str::isUuid($matches[1]) ? strtolower($matches[1]) : null;
    }
}
