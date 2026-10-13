<?php

namespace App\Support\Transfers;

use App\Enums\InterTenantTransferStatus;
use App\Enums\InterTenantTransferType;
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
 * `to_draft_id`, id langkah, `to_room_text` (kosong pada Pinjam), `document_path`.
 *
 * Hibah (checkpoint 5.6a) memakai dua method literal TERPISAH, {@see self::forOriginGrant()} dan
 * {@see self::forDestinationGrant()}, dipilih `forOrigin()`/`forDestination()` menurut `type`; daftar
 * putih Pinjam di atas tidak diubah. Sisi asal Hibah menambah `ba_status`, `ba_number`, `cancel_reason`,
 * `to_asset_number` (TEKS tanpa tautan), dan `grant_href` (F12, hanya bila Policy mengizinkan).
 * Sisi tujuan Hibah: kunci putih Pinjam tujuan ditambah TIGA kunci hasil Terima Hibah (checkpoint 5.6b):
 * `receive_href` (POST Terima, hanya bila Policy mengizinkan), `to_asset_number` (nomor aset BARU milik
 * tenant tujuan sendiri, hanya sesudah Selesai), dan `to_asset_href` (Detail aset MILIK SENDIRI, hanya
 * sesudah Selesai dan bila boleh melihat aset). Tetap tanpa `id`, ruangan asal, catatan, kolom BA, alasan
 * batal, pelaku, maupun tautan ke aset ASAL (BR-145).
 */
class TransferLedgerRowPayload
{
    /**
     * @param  array<string, string>  $actorNames  id pengguna => nama (hanya pelaku sisi asal)
     * @return array<string, mixed> Pinjam: {id, direction, type, status, held, held_step, transfer_number, asset_number, item_description, counterparty_code, from_room_text, note, backfilled, asset_href, steps}; Hibah: {@see self::forOriginGrant()}
     */
    public function forOrigin(InterTenantTransfer $transfer, string $counterpartyCode, bool $held, ?string $heldStep, array $actorNames, bool $canViewAsset, bool $canOpenGrant = false): array
    {
        if ($transfer->type === InterTenantTransferType::Hibah) {
            return $this->forOriginGrant($transfer, $counterpartyCode, $held, $heldStep, $actorNames, $canViewAsset, $canOpenGrant);
        }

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
     * @return array<string, mixed> {direction, type, status, held, held_step, transfer_number, asset_number, item_description, counterparty_code, steps}; Hibah: {@see self::forDestinationGrant()}
     */
    public function forDestination(InterTenantTransfer $transfer, string $counterpartyCode, bool $held, ?string $heldStep, bool $canReceive = false, bool $canViewAsset = false): array
    {
        if ($transfer->type === InterTenantTransferType::Hibah) {
            return $this->forDestinationGrant($transfer, $counterpartyCode, $held, $heldStep, $canReceive, $canViewAsset);
        }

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

    /**
     * Baris Hibah SISI ASAL: kunci Pinjam asal + `ba_status`, `ba_number`, `cancel_reason`, `to_asset_number`
     * (teks, TANPA tautan ke aset tujuan) dan `grant_href` (F12 bila Policy mengizinkan, selain itu null).
     * `document_path` TIDAK dikirim (berkas hanya lewat rute yang dijaga Policy).
     *
     * @param  array<string, string>  $actorNames
     * @return array{id: string, direction: string, type: string, status: string, held: bool, held_step: string|null, transfer_number: string, asset_number: string, item_description: string, counterparty_code: string, from_room_text: string, note: string|null, backfilled: bool, asset_href: string|null, ba_status: string|null, ba_number: string|null, cancel_reason: string|null, to_asset_number: string|null, grant_href: string|null, steps: array<int, array{step: string, occurred_at: string, actor: string|null}>}
     */
    public function forOriginGrant(InterTenantTransfer $transfer, string $counterpartyCode, bool $held, ?string $heldStep, array $actorNames, bool $canViewAsset, bool $canOpenGrant): array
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
            'ba_status' => $transfer->ba_status?->value,
            'ba_number' => $transfer->ba_number,
            'cancel_reason' => $transfer->cancel_reason,
            'to_asset_number' => $transfer->to_asset_number,
            'grant_href' => $canOpenGrant ? route('grants.show', $transfer->id, absolute: false) : null,
            'steps' => $transfer->steps->map(fn (InterTenantTransferStep $step): array => [
                'step' => $step->step->value,
                'occurred_at' => $step->occurred_at->toIso8601String(),
                'actor' => $actorNames[$step->actor_id] ?? null,
            ])->values()->all(),
        ];
    }

    /**
     * Baris Hibah SISI TUJUAN: kunci putih Pinjam tujuan (cuplikan, status, nomor, penanda Tertahan, tanggal
     * langkah WIB) + `receive_href`, `to_asset_number`, `to_asset_href`. Sengaja literal tersendiri supaya
     * penambahan kolom BA/alasan di sisi asal tidak pernah ikut. `to_asset_*` terisi hanya sesudah Selesai
     * (aset baru milik tenant tujuan sendiri, S2); tautan hanya bila `$canViewAsset`.
     *
     * @return array{direction: string, type: string, status: string, held: bool, held_step: string|null, transfer_number: string, asset_number: string, item_description: string, counterparty_code: string, receive_href: string|null, to_asset_number: string|null, to_asset_href: string|null, steps: array<int, array{step: string, occurred_at: string}>}
     */
    public function forDestinationGrant(InterTenantTransfer $transfer, string $counterpartyCode, bool $held, ?string $heldStep, bool $canReceive = false, bool $canViewAsset = false): array
    {
        $received = $transfer->status === InterTenantTransferStatus::Selesai && $transfer->to_asset_id !== null;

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
            'receive_href' => $canReceive ? route('grants.incoming.receive', $transfer->transfer_number, absolute: false) : null,
            'to_asset_number' => $received ? $transfer->to_asset_number : null,
            'to_asset_href' => $received && $canViewAsset ? route('assets.show', $transfer->to_asset_id, absolute: false) : null,
            'steps' => $transfer->steps->map(fn (InterTenantTransferStep $step): array => [
                'step' => $step->step->value,
                'occurred_at' => $step->occurred_at->copy()->setTimezone(FiscalCalendar::TIMEZONE)->toDateString(),
            ])->values()->all(),
        ];
    }
}
