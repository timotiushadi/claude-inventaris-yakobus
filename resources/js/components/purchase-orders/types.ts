/**
 * Kandidat aset form PO: persis daftar putih `PurchaseOrderCandidatePayload` (SATU bentuk untuk baris `?ids[]=`,
 * kotak cari, dan hasil scan QR).
 */
export type PoCandidate = {
    asset_id: string;
    asset_number: string;
    name: string;
    room: string;
    /** Petunjuk dari server (aset terhalang); null bila boleh masuk. Penentu tetap penulis saat simpan. */
    blocked_reason: string | null;
};

/**
 * Baris isian form PO. Harga SELALU string (aturan uang): tidak pernah diubah ke angka di klien. Jumlah juga string
 * mentah isian; server memeriksa bilangan bulatnya.
 */
export type PoFormRow = PoCandidate & {
    unit_price: string;
    quantity: string | number;
    note: string;
};

export type MitraOption = {
    id: string;
    name: string;
    work_category: string | null;
    is_eligible: boolean;
};
