<?php

namespace App\Support\Maintenance;

use App\Contracts\Assets\AssetTransactionConditions;
use App\Models\AssetMaintenanceSchedule;
use Carbon\CarbonInterface;

/**
 * Bentuk SATU baris Rekomendasi Pemeliharaan Rutin (SCR-G01, checkpoint 6.4b). Daftar putih berupa
 * array literal: aset (`id`, `asset_number`, `name`, `in_active_purchase_order`), Ruangan, tanggal, dan keadaan jatuh tempo.
 * TANPA id jadwal, `tenant_id`, `anchor_*`, interval, basis, dan pelaku. Keadaan dan jumlah hari
 * HANYA dari {@see MaintenanceDueTiming::evaluate()} dengan `$now` yang dibekukan pemanggil (satu kali
 * per permintaan, sama dengan yang dipakai {@see MaintenanceRecommendationQuery}); tidak ada rumus
 * kedua di sini. Aset berstatus milik proses sudah disaring kueri, jadi `assetExcluded` selalu `false`.
 *
 * Syarat relasi (eager-load oleh {@see MaintenanceRecommendationQuery}): `asset.item` dan `asset.location`.
 * Label Ruangan memakai bentuk yang sama dengan baris Daftar Aset ("{nomor ruangan} · {nama}").
 * Kunci `can` sengaja TIDAK ada di baris: izin lihat aset sama untuk seluruh baris, jadi dikirim
 * sekali sebagai prop `can.view_asset` tingkat atas oleh controller (menyimpang dari rencana, G-261).
 */
class MaintenanceRecommendationRowPayload
{
    public function __construct(
        protected MaintenanceDueTiming $timing,
        protected AssetTransactionConditions $conditions,
    ) {}

    /**
     * @return array{asset: array{id: string, asset_number: string, name: string, in_active_purchase_order: bool}, room_label: string, last_maintained_at: string|null, next_due_at: string|null, due_state: string, days_remaining: int|null, days_overdue: int|null}
     */
    public function row(AssetMaintenanceSchedule $schedule, CarbonInterface $now): array
    {
        $due = $this->timing->evaluate($schedule, false, $now);
        $asset = $schedule->asset;

        return [
            'asset' => [
                'id' => $asset->id,
                'asset_number' => $asset->asset_number,
                'name' => $asset->item->name,
                // Pilih-banyak "Buat PO Rutin" (6.5b): aset yang sudah dalam PO aktif tidak dapat dipilih. Lewat kontrak
                // kondisi (BR-170), bukan membaca kolom penanda; aset dimuat penuh oleh pembangun kueri.
                'in_active_purchase_order' => $this->conditions->isInActivePurchaseOrder($asset),
            ],
            'room_label' => "{$asset->location->room_number} · {$asset->location->name}",
            'last_maintained_at' => $schedule->last_maintained_at?->toDateString(),
            'next_due_at' => $schedule->next_due_at?->toDateString(),
            'due_state' => $due->state->value,
            'days_remaining' => $due->daysRemaining,
            'days_overdue' => $due->daysOverdue,
        ];
    }
}
