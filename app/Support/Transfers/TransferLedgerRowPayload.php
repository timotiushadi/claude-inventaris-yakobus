<?php

namespace App\Support\Transfers;

use App\Models\InterTenantTransfer;
use App\Models\InterTenantTransferStep;
use App\Support\Assets\FiscalCalendar;

/**
 * Payload baris Buku Perpindahan Antar Tenant (SCR-F11, checkpoint 5.5b, G-159, G-168 butir 2).
 * DAFTAR PUTIH: dua method di bawah membangun array LITERAL; tidak ada `toArray()`, spread
 * model, atau relasi yang diteruskan, jadi kolom baru di model tidak pernah ikut terkirim
 * tanpa disengaja. Arah ditentukan server oleh pemanggil (`from_tenant_id` = tenant aktif
 * berarti sisi asal).
 *
 * Sisi ASAL: cuplikan, ruangan asal, catatan, penanda isi mundur, tautan ke aset (bila boleh
 * melihat aset), dan langkah dengan pelaku serta waktu lengkap (ISO; klien memformat WIB).
 *
 * Sisi TUJUAN: cuplikan (nomor aset, uraian, kode tenant lawan), status Buku, nomor
 * perpindahan, penanda Tertahan, dan langkah berisi {langkah, TANGGAL WIB saja}. TIDAK ada
 * `from_room_text`, `note`, `asset_href`, `backfilled`, pelaku.
 *
 * `id` baris HANYA dikirim ke sisi asal. Sisi tujuan tidak menerimanya (UUIDv7 membocorkan jam
 * pembuatan); kunci baris di klien tujuan adalah `transfer_number` (UNIQUE).
 * `held_step` (nilai enum langkah Buku yang belum selesai, null bila tidak Tertahan) dikirim di
 * kedua sisi; klien hanya memetakan nilainya ke teks, tidak pernah menebak langkah.
 *
 * TIDAK pernah dikirim ke sisi mana pun: `from_asset_id`, `asset_loan_id`, `created_by`,
 * `to_draft_id`, id langkah, `to_asset_number`, `to_room_text` (kosong pada Pinjam).
 */
class TransferLedgerRowPayload
{
    /**
     * @param  array<string, string>  $actorNames  id pengguna => nama (hanya pelaku sisi asal)
     * @return array{id: string, direction: string, type: string, status: string, held: bool, held_step: string|null, transfer_number: string, asset_number: string, item_description: string, counterparty_code: string, from_room_text: string, note: string|null, backfilled: bool, asset_href: string|null, steps: array<int, array{step: string, occurred_at: string, actor: string|null}>}
     */
    public function forOrigin(InterTenantTransfer $transfer, string $counterpartyCode, bool $held, ?string $heldStep, array $actorNames, bool $canViewAsset): array
    {
        return [
            'id' => $transfer->id,
            'direction' => 'out',
            'type' => $transfer->type->value,
            'status' => $transfer->status->value,
            'held' => $held,
            'held_step' => $heldStep,
            'transfer_number' => $transfer->transfer_number,
            'asset_number' => $transfer->from_asset_number,
            'item_description' => $transfer->item_description,
            'counterparty_code' => $counterpartyCode,
            'from_room_text' => $transfer->from_room_text,
            'note' => $transfer->note,
            'backfilled' => $transfer->backfilled_at !== null,
            'asset_href' => $canViewAsset ? route('assets.show', $transfer->from_asset_id, absolute: false) : null,
            'steps' => $transfer->steps->map(fn (InterTenantTransferStep $step): array => [
                'step' => $step->step->value,
                'occurred_at' => $step->occurred_at->toIso8601String(),
                'actor' => $actorNames[$step->actor_id] ?? null,
            ])->values()->all(),
        ];
    }

    /**
     * @return array{direction: string, type: string, status: string, held: bool, held_step: string|null, transfer_number: string, asset_number: string, item_description: string, counterparty_code: string, steps: array<int, array{step: string, occurred_at: string}>}
     */
    public function forDestination(InterTenantTransfer $transfer, string $counterpartyCode, bool $held, ?string $heldStep): array
    {
        return [
            'direction' => 'in',
            'type' => $transfer->type->value,
            'status' => $transfer->status->value,
            'held' => $held,
            'held_step' => $heldStep,
            'transfer_number' => $transfer->transfer_number,
            'asset_number' => $transfer->from_asset_number,
            'item_description' => $transfer->item_description,
            'counterparty_code' => $counterpartyCode,
            'steps' => $transfer->steps->map(fn (InterTenantTransferStep $step): array => [
                'step' => $step->step->value,
                'occurred_at' => $step->occurred_at->copy()->setTimezone(FiscalCalendar::TIMEZONE)->toDateString(),
            ])->values()->all(),
        ];
    }
}
