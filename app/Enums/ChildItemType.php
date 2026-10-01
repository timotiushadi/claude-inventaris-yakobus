<?php

namespace App\Enums;

/**
 * Tipe Item Anak (BR-31, DD-07): A = Kewajiban Berjadwal (STNK, KIR, ganti
 * oli), B = Komponen Fisik (kursi bar, ban serep). Disimpan di
 * `asset_child_items.type` dan `asset_child_item_histories.type`; tipe tidak
 * pernah berubah setelah baris dibuat.
 */
enum ChildItemType: string
{
    case A = 'A';
    case B = 'B';
}
