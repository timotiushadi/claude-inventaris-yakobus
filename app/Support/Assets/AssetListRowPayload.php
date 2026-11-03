<?php

namespace App\Support\Assets;

use App\Contracts\Assets\AssetTransactionConditions;
use App\Enums\LoanState;
use App\Models\Asset;
use App\Support\Assets\Loans\LoanTiming;
use App\Support\Transfers\AssetGrantPayload;
use Illuminate\Support\Facades\Storage;

/**
 * Bentuk SATU baris Daftar Aset (SCR-C01) beserta penanda kondisi hibahnya, dipakai bersama oleh Daftar
 * Aset, Halaman QR Ruangan (SCR-D02), dan tab Daftar Aset Detail Ruangan (SCR-E03), checkpoint 5.7.
 * Dipindahkan apa adanya dari `AssetController::row()` (16 kunci sejak 6.5b, dijaga test bentuk baris); jangan
 * menulis bentuk baris kedua di tempat lain.
 *
 * Syarat relasi (eager-load oleh pemanggil, supaya jumlah kueri tidak tumbuh per baris): `item.category`,
 * `category`, `location`, `division`, `status`, `photos` (yang utama), dan `openLoan`; aset dimuat PENUH (kolom `active_purchase_order_id` wajib ada, D-5). Nilai buku hanya
 * jalur pembukuan; jalur pajak ada di Detail.
 */
class AssetListRowPayload
{
    public function __construct(
        protected LoanTiming $loanTiming,
        protected AssetGrantPayload $grantPayload,
        protected AssetTransactionConditions $conditions,
    ) {}

    /**
     * Baris untuk satu halaman aset: kondisi Dalam Proses Hibah dibaca dengan SATU kueri untuk seluruh halaman.
     *
     * @param  iterable<Asset>  $assets
     * @return list<array<string, mixed>>
     */
    public function forAssets(iterable $assets): array
    {
        $list = [];

        foreach ($assets as $asset) {
            $list[] = $asset;
        }

        $grants = $this->grantPayload->openGrants(array_map(fn (Asset $asset): string => $asset->id, $list));

        return array_map(
            fn (Asset $asset): array => $this->row($asset) + ['conditions' => $this->grantPayload->conditions($grants->get($asset->id))],
            $list,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function row(Asset $asset): array
    {
        $primary = $asset->photos->firstWhere('is_primary', true);

        return [
            'id' => $asset->id,
            'asset_number' => $asset->asset_number,
            'name' => $asset->item->name,
            'name_note' => $asset->name_note,
            'category' => "{$asset->category->name} › {$asset->item->category->name}",
            'room' => "{$asset->location->room_number} · {$asset->location->name}",
            'division' => $asset->division->name,
            'status' => StatusBadgePayload::for($asset->status),
            'is_on_loan' => $asset->is_on_loan,
            // Chip "Terlambat" (PRD-02): dari peminjaman terbuka, bukan dari penanda; satu kueri eager.
            'loan_overdue' => $asset->openLoan !== null
                && $this->loanTiming->evaluate($asset->openLoan)->state === LoanState::Overdue,
            'imported_without_photo' => $asset->imported_without_photo,
            // Chip "Dalam PO Aktif" (6.5b, BR-170): lewat kontrak kondisi, BUKAN membaca kolom penanda sendiri.
            'in_active_purchase_order' => $this->conditions->isInActivePurchaseOrder($asset),
            'unit_type' => $asset->unit_type,
            'book_value_accounting' => $asset->book_value_accounting,
            'photo_url' => $primary === null ? null : Storage::disk('public')->url($primary->path),
        ];
    }
}
