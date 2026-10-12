/** Langkah dan status Buku (`InterTenantTransferStatus`); nilai yang sama dipakai keduanya. */
export type LedgerStepKey =
    | 'diajukan'
    | 'berjalan'
    | 'dikembalikan'
    | 'ditutup_di_asal'
    | 'terbit_di_tujuan'
    | 'selesai';

export type LedgerType = 'pinjam' | 'hibah';

/** Kolom yang sama di kedua sisi (`TransferLedgerRowPayload`). */
type BaseRow = {
    type: LedgerType;
    status: LedgerStepKey;
    /** Tampilan turunan dari server (G-157); tidak pernah dihitung di klien. */
    held: boolean;
    /** Langkah yang belum selesai menurut server; klien hanya memetakannya ke teks. */
    held_step: LedgerStepKey | null;
    transfer_number: string;
    asset_number: string;
    item_description: string;
    counterparty_code: string;
};

/** Baris SISI ASAL: ruangan, catatan, pelaku, dan tautan aset ikut dikirim. */
export type OutgoingRow = BaseRow & {
    direction: 'out';
    id: string;
    from_room_text: string;
    note: string | null;
    backfilled: boolean;
    asset_href: string | null;
    steps: { step: LedgerStepKey; occurred_at: string; actor: string | null }[];
};

/**
 * Baris SISI TUJUAN (BR-145, G-159, G-168 butir 2): tanpa id, ruangan asal, catatan,
 * pelaku, dan tautan aset. Langkah hanya membawa TANGGAL WIB ('YYYY-MM-DD').
 * Bentuknya sengaja tidak punya `from_room_text` supaya komponen tidak bisa
 * membacanya dari baris masuk.
 */
export type IncomingRow = BaseRow & {
    direction: 'in';
    steps: { step: LedgerStepKey; occurred_at: string }[];
};

/** Gabungan terdiskriminasi menurut `direction`. */
export type LedgerRow = OutgoingRow | IncomingRow;

/** Kunci baris: sisi tujuan tidak menerima `id`, jadi memakai `transfer_number` (UNIQUE). */
export function ledgerRowKey(row: LedgerRow): string {
    return row.direction === 'out'
        ? `out-${row.id}`
        : `in-${row.transfer_number}`;
}
