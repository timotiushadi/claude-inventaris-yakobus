<?php

namespace App\Enums;

/**
 * Sisi sebuah catatan Buku Perpindahan Antar Tenant (ADR-0012 butir 5): tenant asal
 * (`from_tenant_id`) atau tenant tujuan (`to_tenant_id`). Dipakai menentukan tenant mana
 * yang berwenang menulis sebuah langkah ({@see InterTenantTransferStatus::writerSide()})
 * dan kolom apa yang boleh diubahnya.
 */
enum InterTenantTransferSide: string
{
    case Asal = 'asal';
    case Tujuan = 'tujuan';
}
