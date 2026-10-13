<?php

namespace App\Enums;

/**
 * Sumber sebuah perubahan status aset (SCR-C14: manual / audit / usulan
 * vendor disetujui), disimpan di `asset_status_histories.source_type` (string 30,
 * nilai baru tanpa migrasi).
 *
 * Checkpoint 4.4a baru memakai `Manual` (Ubah Status di luar audit, SCR-C16).
 * Sumber audit dan usulan vendor ditambahkan checkpoint pemiliknya bersama
 * `source_id` yang menunjuk transaksi pemicu.
 *
 * `InterTenantGrant` (checkpoint 5.6a, G-82): status Dihibahkan yang dipasang saat BA
 * final diunggah (langkah Ditutup di Asal); `source_id` = id catatan Buku. Satu-satunya
 * penulis: `AssetStatusChanger::markGrantedInterTenant()`, dipanggil `InterTenantGrantor`.
 */
enum AssetStatusChangeSource: string
{
    case Manual = 'manual';
    case InterTenantGrant = 'inter_tenant_grant';
}
