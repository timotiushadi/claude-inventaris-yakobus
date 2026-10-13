/** Langkah/status Buku yang dipakai halaman Hibah (`InterTenantTransferStatus`). */
export type GrantStatus =
    | 'diajukan'
    | 'ditutup_di_asal'
    | 'terbit_di_tujuan'
    | 'selesai'
    | 'dibatalkan';

export type BaStatus = 'draft' | 'final';

/**
 * Penanda kondisi Hibah untuk Daftar Aset, Detail Aset, dan kartu scan (checkpoint 5.6a).
 * Dihitung server dari rumus tunggal (`TransferLedgerState`); klien hanya menampilkan.
 */
export type GrantConditions = {
    /** Hibah aktif (bukan selesai dan bukan dibatalkan): chip "Dalam Proses Hibah Antar Tenant". */
    grant_in_process: boolean;
    /** Tertahan (Ditutup di Asal + draf penerima terbuka): varian chip. */
    held: boolean;
};

/**
 * Blok `grant` Detail Aset. `transfer_id` dan `href` (SCR-F12) hanya terisi bagi pemegang
 * kapabilitas lihat BA; selain itu null dan tautan tidak dirender.
 */
export type GrantBlock = {
    status: GrantStatus;
    ba_status: BaStatus | null;
    to_tenant_code: string | null;
    transfer_id: string | null;
    href: string | null;
};

export type GrantStep = {
    step: GrantStatus;
    occurred_at: string;
    actor: string | null;
};

export type GrantValuation = {
    purchase_price: string | null;
    other_costs: string | null;
    acquisition_value: string | null;
    acquired_day: number | null;
    acquired_month: number | null;
    acquired_year: number | null;
    useful_life_years: number | null;
    tax_group: string | null;
    book_value_accounting: string | null;
    book_value_tax: string | null;
};

/** Catatan Buku jenis Hibah untuk SCR-F12 (sisi ASAL saja; `GrantDetailPayload`). */
export type GrantTransfer = {
    id: string;
    transfer_number: string;
    status: GrantStatus;
    awaiting_ba: boolean;
    ba_status: BaStatus | null;
    ba_number: string | null;
    has_document: boolean;
    cancel_reason: string | null;
    asset_number: string;
    item_description: string;
    from_room_text: string;
    to_asset_number: string | null;
    target: { code: string | null; name: string | null };
    asset_href: string;
    steps: GrantStep[];
    valuation: GrantValuation | null;
};

export type GrantSigner = { key: string; label: string };

/** Props bersama halaman `grants/show` dan `grants/print`. */
export type GrantPageProps = {
    transfer: GrantTransfer;
    signers: GrantSigner[];
    can: { upload: boolean; cancel: boolean; print: boolean };
    document_href: string | null;
    max_kb: number;
    accepted_extensions: string[];
};

/**
 * Satu hibah masuk di SCR-F13 Terima Hibah (checkpoint 5.6b, `IncomingGrantPayload`). Daftar putih sisi
 * tujuan: tanpa id Buku, ruangan asal, kolom BA, alasan batal, pelaku, maupun id aset asal (BR-145).
 * `receive_href`/`draft_href` null bila pengguna tidak berwenang; `draft_href` hanya ada bila draft sudah dibuka.
 */
export type IncomingGrant = {
    transfer_number: string;
    asset_number: string;
    item_description: string;
    counterparty_code: string;
    status: GrantStatus;
    /** Tanggal WIB 'YYYY-MM-DD' (tanpa jam) langkah Ditutup di Asal. */
    closed_on: string | null;
    held: boolean;
    receive_href: string | null;
    draft_href: string | null;
};

/**
 * Ringkasan baca-saja draft penerima hibah untuk wizard SCR-C04 dan SCR-C09 (`GrantDraftSummary`). Nilai
 * adalah PRATINJAU dari server (`GiftValuationResolver`); klien tidak pernah menghitung nilai (G-97).
 */
export type GrantDraftSummary = {
    transfer_number: string;
    origin_asset_number: string;
    origin_item_description: string;
    origin_tenant_code: string;
    valuation: {
        policy: 'original_cost' | 'book_value';
        purchase_price: string | null;
        other_costs: string | null;
        acquisition_value: string | null;
        /** Tanggal kalender murni 'YYYY-MM-DD'. */
        acquired_date: string | null;
        useful_life_years: number | null;
        tax_group: string | null;
        book_value_accounting: string | null;
        book_value_tax: string | null;
    } | null;
    valuation_error: boolean;
};
