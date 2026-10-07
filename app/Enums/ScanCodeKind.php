<?php

namespace App\Enums;

/**
 * Hasil penggolongan kode yang dibaca pemindai QR (SCR-D01, checkpoint 4.6).
 * Nilai `*_not_found` dan `unrecognized` sekaligus menjadi kunci pesan di
 * `ui.asset_scan.errors.*`.
 */
enum ScanCodeKind: string
{
    case Asset = 'asset';
    case Room = 'room';
    case AssetNotFound = 'asset_not_found';
    case RoomNotFound = 'room_not_found';
    case Unrecognized = 'unrecognized';

    /**
     * Kunci pesan galat, atau null bila kodenya berhasil dikenali.
     */
    public function errorKey(): ?string
    {
        return match ($this) {
            self::Asset, self::Room => null,
            default => $this->value,
        };
    }
}
