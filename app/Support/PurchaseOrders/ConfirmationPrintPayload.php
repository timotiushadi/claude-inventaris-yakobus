<?php

namespace App\Support\PurchaseOrders;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Support\Assets\FiscalCalendar;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantLetterhead;

/**
 * Payload lembar cetak Draft Konfirmasi (SCR-G12, checkpoint 6.11b, FR-14): daftar putih literal, hanya untuk PO yang
 * Draft Konfirmasinya SUDAH terbit (pemanggil menolak 404 selainnya). Memuat nomor PO, Perihal, Mitra (nama), identitas Penerbit
 * lewat {@see TenantLetterhead} (tanpa jalur logo mentah), tanggal terbit (kalender WIB), nama petugas M&E yang diketik penerbit, dan
 * daftar aset PO (nomor, nama, ruangan; urut nomor aset). TANPA harga/nilai, rekening, jalur berkas, pelaku (id), tenant PO, id aset,
 * dan catatan kerja vendor. Syarat relasi: `mitra`, `items.asset.item`, `items.asset.location`.
 */
class ConfirmationPrintPayload
{
    public function __construct(protected TenantContext $tenants) {}

    /**
     * @return array<string, mixed> kunci: `id`, `sheet`
     */
    public function for(PurchaseOrder $order): array
    {
        $tenant = $this->tenants->tenant();
        $items = $order->items
            ->sortBy(fn (PurchaseOrderItem $item): string => $item->asset->asset_number, SORT_STRING)
            ->map(fn (PurchaseOrderItem $item): array => [
                'asset_number' => $item->asset->asset_number,
                'name' => $item->asset->item->name,
                'room' => "{$item->asset->location->room_number} · {$item->asset->location->name}",
            ])
            ->values()->all();

        return [
            'id' => $order->id,
            'sheet' => [
                'issued_on' => $order->confirmation_issued_at?->toImmutable()->setTimezone(FiscalCalendar::TIMEZONE)->toDateString(),
                'issuer' => TenantLetterhead::for($tenant),
                'items' => $items,
                'me_name' => $order->confirmation_me_name,
                'mitra_name' => $order->mitra->name,
                'po_number' => $order->po_number,
                'subject' => $order->subject,
            ],
        ];
    }
}
