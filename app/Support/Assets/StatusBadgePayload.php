<?php

namespace App\Support\Assets;

use App\Models\MasterStatus;

/**
 * Isi penanda badge status Kanal 1 yang dikirim ke halaman aset. Klien
 * menghitung kelompok badge dari tiga penanda perilaku, bukan dari nama
 * (BR-165, DD-46). Satu tempat bersama untuk Detail Aset dan Edit Aset.
 */
class StatusBadgePayload
{
    /**
     * @return array{name: string, dihitung_aset_aktif: bool, wajib_diaudit: bool, mengunci_transaksi: bool}
     */
    public static function for(MasterStatus $status): array
    {
        return [
            'name' => $status->name,
            'dihitung_aset_aktif' => $status->dihitung_aset_aktif,
            'wajib_diaudit' => $status->wajib_diaudit,
            'mengunci_transaksi' => $status->mengunci_transaksi,
        ];
    }
}
