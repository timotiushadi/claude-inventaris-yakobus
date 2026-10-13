/** Langkah dan status Buku (`InterTenantTransferStatus`); nilai yang sama dipakai keduanya. */
export type LedgerStepKey =
    | 'diajukan'
    | 'berjalan'
    | 'dikembalikan'
    | 'ditutup_di_asal'
    | 'terbit_di_tujuan'
    | 'selesai'
    | 'dibatalkan';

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
 * Baris Hibah SISI ASAL (checkpoint 5.6a): kunci Pinjam asal + blok BA. `to_asset_number` hanya
 * TEKS (tanpa tautan ke aset tujuan); `grant_href` (SCR-F12) hanya terisi bagi yang berwenang.
 * `document_path` tidak pernah dikirim. Tidak ada di sisi tujuan.
 */
export type OutgoingGrantRow = OutgoingRow & {
    type: 'hibah';
    ba_status: 'draft' | 'final' | null;
    ba_number: string | null;
    cancel_reason: string | null;
    to_asset_number: string | null;
    grant_href: string | null;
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

/**
 * Baris Hibah SISI TUJUAN (checkpoint 5.6b): kunci putih Pinjam tujuan + hasil Terima Hibah.
 * `receive_href` (POST Terima) hanya bila berwenang dan selama Ditutup di Asal; `to_asset_number` (nomor aset
 * BARU milik tenant ini) dan `to_asset_href` hanya sesudah Selesai. Tetap tanpa BA, alasan batal, ruangan
 * asal, pelaku, dan tautan ke aset ASAL (BR-145).
 */
export type IncomingGrantRow = IncomingRow & {
    type: 'hibah';
    receive_href: string | null;
    to_asset_number: string | null;
    to_asset_href: string | null;
};

/**
 * Gabungan terdiskriminasi menurut `direction`, dan menurut `type` untuk Hibah. Baris Pinjam sisi tujuan
 * memakai {@link IncomingRow}; baris Hibah sisi tujuan {@link IncomingGrantRow}.
 */
export type LedgerRow =
    | OutgoingRow
    | OutgoingGrantRow
    | IncomingRow
    | IncomingGrantRow;

/** Baris Hibah sisi asal (satu-satunya yang membawa blok BA). */
export function isOutgoingGrantRow(row: LedgerRow): row is OutgoingGrantRow {
    return (
        row.direction === 'out' && row.type === 'hibah' && 'ba_status' in row
    );
}

/** Baris Hibah sisi tujuan (satu-satunya baris masuk yang membawa kunci hasil Terima). */
export function isIncomingGrantRow(row: LedgerRow): row is IncomingGrantRow {
    return (
        row.direction === 'in' && row.type === 'hibah' && 'receive_href' in row
    );
}

/** Kunci baris: sisi tujuan tidak menerima `id`, jadi memakai `transfer_number` (UNIQUE). */
export function ledgerRowKey(row: LedgerRow): string {
    return row.direction === 'out'
        ? `out-${row.id}`
        : `in-${row.transfer_number}`;
}
