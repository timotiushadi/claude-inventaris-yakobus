<?php

namespace App\Support\Portal;

use App\Models\MasterStatus;
use App\Models\VendorStatusProposal;
use App\Models\VendorWorkItem;
use App\Support\Assets\ProposableStatuses;
use App\Support\VendorWork\VendorWorkRecorder;

/**
 * Payload SCR-H05 (usulan perubahan status satu aset; checkpoint 6.9b-2, ADR-0013 butir 14-19, Q-C2): daftar putih berupa larik
 * literal, jumlah kueri tetap (tidak bergantung pada jumlah status atau usulan). Petunjuk tombol dihitung FUNGSI MURNI penulis
 * ({@see VendorWorkRecorder::proposeBlockingReason()}, M5) dan dikirim sebagai KODE (klien memetakan teks portal); hanya petunjuk,
 * penentu tetap penulis atas baris terkunci.
 *
 * Yang dikirim: nomor aset, uraian, daftar status yang dapat diusulkan (`id` + `name`; keputusan pemilik Q-C2: status aset sekarang
 * dapat ditebak dari status yang tidak muncul, diterima) dan usulan MENUNGGU milik PO kunjungan ini (nama status, catatan vendor,
 * waktu). TANPA status sekarang, `from_status`, keputusan lama, catatan keputusan, penolakan otomatis, pelaku, nama petugas, id
 * (PO/aset/baris/tenant/usulan/status), nama tenant, dan harga. Usulan menunggu milik PO lain (data lama) tidak dirinci: hanya
 * `propose_blocked_reason = proposal_pending`.
 */
final class PortalProposalPayload
{
    /**
     * @return array<string, mixed>|null null bila aset bukan milik baris PO kunjungan ini
     */
    public static function for(PortalVisit $visit, string $code): ?array
    {
        $row = PortalAssetLookup::row($visit, $code);

        if ($row === null) {
            return null;
        }

        $asset = $row->asset;
        $item = VendorWorkItem::query()->where('purchase_order_item_id', $row->id)->first();
        $slot = VendorStatusProposal::query()->pendingForAsset((string) $asset->id)->first(['id', 'purchase_order_id', 'proposed_status_id', 'vendor_note', 'created_at']);
        $count = $item === null ? 0 : VendorStatusProposal::query()->forWorkItem($item->id)->count();
        $reason = VendorWorkRecorder::proposeBlockingReason($item, $visit->session->id, $slot !== null, $count);

        // Lapis kedua: usulan menunggu dirinci HANYA bila milik PO kunjungan ini (data lama bisa membawa slot PO lain).
        $pending = $slot !== null && $slot->purchase_order_id === $visit->order->id
            ? [
                'status_name' => MasterStatus::withTrashed()->find($slot->proposed_status_id)?->name,
                'note' => $slot->vendor_note,
                'created_at' => $slot->created_at->toIso8601String(),
            ]
            : null;

        return [
            'asset_number' => $asset->asset_number,
            'name' => $asset->item->name,
            'brand' => $asset->brand,
            'model' => $asset->model_type,
            'room' => "{$asset->location->room_number} · {$asset->location->name}",
            'statuses' => ProposableStatuses::listFor($asset),
            'pending' => $pending,
            'can' => ['propose' => $reason === null],
            'propose_blocked_reason' => $reason,
            'limits' => ['note_max' => (int) config('inventory.vendor_proposal.note_max')],
        ];
    }
}
