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

/** Satu baris lembar cetak PO: persis daftar putih `PurchaseOrderPrintPayload` (tanpa id aset). */
export type PoSheetItem = {
    asset_number: string;
    name: string;
    room: string;
    note: string | null;
    /** String desimal dari server; tidak pernah diubah ke angka di klien. */
    unit_price: string;
    quantity: number;
    total_price: string;
};

/** Lembar cetak PO (SCR-G07). `revision` = revisi ISI (Q-A), dihitung server. Tanpa rekening bank dan pelaku. */
export type PoSheetData = {
    tenant_name: string;
    po_number: string;
    po_type: string;
    status: string;
    revision: number;
    created_at: string | null;
    mitra: { name: string; address: string; contact_pic: string };
    problem_description: string | null;
    note: string | null;
    items: PoSheetItem[];
    total_value: string;
};

export type PoPrintProps = { id: string; sheet: PoSheetData };
