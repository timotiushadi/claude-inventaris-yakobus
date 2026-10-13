<?php

namespace App\Support\Transfers;

use App\Enums\InterTenantTransferStatus;
use App\Models\InterTenantTransfer;
use App\Support\Assets\FiscalCalendar;

/**
 * Payload satu hibah masuk di SCR-F13 Terima Hibah (checkpoint 5.6b, ADR-0012 butir 5, BR-145).
 * DAFTAR PUTIH SISI TUJUAN, array LITERAL (tanpa `toArray()`, spread model, atau relasi): kolom baru
 * di model tidak pernah ikut terkirim tanpa disengaja.
 *
 * Dikirim: nomor perpindahan (kunci baris di klien), nomor aset ASAL sebagai cuplikan, uraian, kode
 * tenant asal, status Buku, tanggal Ditutup di Asal (TANGGAL WIB saja, tanpa jam), penanda Tertahan
 * (`held`, dari draft terbuka), `receive_href` (POST Terima, hanya bila berwenang) dan `draft_href`
 * (hanya bila draft terbuka DAN berwenang membukanya).
 *
 * TIDAK pernah dikirim: id Buku (UUIDv7 membocorkan jam pembuatan), `from_asset_id`, ruangan asal, catatan,
 * kolom BA (`ba_number`, `ba_status`, `document_path`), alasan batal, pelaku, nilai aset, `to_draft_id`.
 */
class IncomingGrantPayload
{
    /**
     * @return array{transfer_number: string, asset_number: string, item_description: string, counterparty_code: string, status: string, closed_on: string|null, held: bool, receive_href: string|null, draft_href: string|null}
     */
    public function for(InterTenantTransfer $transfer, string $counterpartyCode, bool $canReceive): array
    {
        $closed = $transfer->steps->firstWhere('step', InterTenantTransferStatus::DitutupDiAsal);
        $hasDraft = $transfer->to_draft_id !== null;

        return [
            'transfer_number' => $transfer->transfer_number,
            'asset_number' => $transfer->from_asset_number,
            'item_description' => $transfer->item_description,
            'counterparty_code' => $counterpartyCode,
            'status' => $transfer->status->value,
            'closed_on' => $closed?->occurred_at->copy()->setTimezone(FiscalCalendar::TIMEZONE)->toDateString(),
            'held' => $hasDraft && TransferLedgerState::isHeld($transfer->type, $transfer->status, null, true),
            'receive_href' => $canReceive ? route('grants.incoming.receive', $transfer->transfer_number, absolute: false) : null,
            'draft_href' => $canReceive && $hasDraft ? route('assets.drafts.edit', $transfer->to_draft_id, absolute: false) : null,
        ];
    }
}
