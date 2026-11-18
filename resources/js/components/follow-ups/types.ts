import type { AssetStatus } from '@/components/assets/status-badge';

/**
 * Kontrak data layar Daftar Tindak Lanjut (SCR-G11, 6.10b) dan daftar Usulan Status Vendor (IA 7.5). Bentuknya persis
 * daftar putih server (`FollowUpRowPayload`, `PendingProposalRowPayload`); klien tidak menghitung umur, asal, atau hak.
 */
export type FollowUpRow = {
    id: string;
    status: 'terbuka' | 'ditutup';
    origin: 'disetujui' | 'ditolak';
    auto_rejection: 'po_dibatalkan' | 'po_ditutup' | null;
    created_at: string;
    /** Umur terbuka dalam hari (hanya dari server, `FollowUpAge`); null pada baris ditutup. */
    age_days: number | null;
    asset: { id: string; asset_number: string; name: string };
    current_status: AssetStatus;
    proposal: {
        status_at_proposal: AssetStatus;
        proposed_status: AssetStatus;
        vendor_note: string | null;
        decision_note: string | null;
        decided_by_name: string | null;
        decided_at: string | null;
    };
    purchase_order: { id: string; po_number: string };
    closed_by_name: string | null;
    closed_at: string | null;
    closed_note: string | null;
    can: { close: boolean };
};

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_url: string | null;
    next_url: string | null;
};

export type FollowUpFilters = Partial<{
    status: 'terbuka' | 'ditutup' | 'semua';
    origin: 'disetujui' | 'ditolak';
    asset: string;
    po: string;
    from: string;
    to: string;
}>;

export type FollowUpCan = {
    view_asset: boolean;
    move: boolean;
    view_purchase_order: boolean;
    close: boolean;
};

export type FollowUpsPageProps = {
    /** Tertunda (`Inertia::defer`, rescue): undefined sampai permintaan kedua selesai. */
    follow_ups?: Paginated<FollowUpRow>;
    /** PHP array kosong terkirim sebagai JSON `[]`. */
    filters: FollowUpFilters | [];
    has_any: boolean;
    open_count: number;
    can: FollowUpCan;
};

export type PendingProposalRow = {
    id: string;
    asset: { id: string; asset_number: string; name: string };
    current_status: AssetStatus;
    proposed_status: AssetStatus;
    purchase_order: { id: string; po_number: string };
    created_at: string;
    session_label: string;
};

export type PendingProposalsPageProps = {
    /** Tertunda; namanya BUKAN `status_proposals` (itu prop Detail PO). */
    pending_proposals?: Paginated<PendingProposalRow>;
    can: { view_asset: boolean; view_purchase_order: boolean };
};
