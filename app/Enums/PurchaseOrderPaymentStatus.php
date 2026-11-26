<?php

namespace App\Enums;

use App\Support\PurchaseOrders\Payments\PurchaseOrderPaymentState;

/**
 * Status pembayaran PO (FR-13, G-196, checkpoint 6.11c): DIHITUNG, tidak pernah disimpan. Rumusnya hanya di
 * {@see PurchaseOrderPaymentState::evaluate()}; literal nilai ini tidak boleh ditulis di tempat lain (penjaga K29).
 */
enum PurchaseOrderPaymentStatus: string
{
    case BelumDibayar = 'belum_dibayar';
    case DibayarSebagian = 'dibayar_sebagian';
    case Lunas = 'lunas';
}
