<?php

namespace App\Enums;

/**
 * Sumber sebuah perubahan status aset (SCR-C14: manual / audit / usulan
 * vendor disetujui), disimpan di `asset_status_histories.source_type`.
 *
 * Checkpoint 4.4a baru memakai `Manual` (Ubah Status di luar audit, SCR-C16).
 * Sumber audit dan usulan vendor ditambahkan checkpoint pemiliknya bersama
 * `source_id` yang menunjuk transaksi pemicu.
 */
enum AssetStatusChangeSource: string
{
    case Manual = 'manual';
}
