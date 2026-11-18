import type {
    FollowUpRow,
    Paginated,
    PendingProposalRow,
} from '@/components/follow-ups/types';
import { badge } from '@/tests/status-proposals';

/** Perlengkapan test layar Daftar Tindak Lanjut dan Usulan Status Vendor (6.10b): pembangun baris persis daftar putih server. */
export function followUpRow(
    overrides: Partial<FollowUpRow> & { id?: string } = {},
): FollowUpRow {
    const id = overrides.id ?? 'f1';

    return {
        id,
        status: 'terbuka',
        origin: 'disetujui',
        auto_rejection: null,
        created_at: '2026-11-15T03:00:00+00:00',
        age_days: 3,
        asset: {
            id: `a-${id}`,
            asset_number: `SY-${id.toUpperCase()}`,
            name: `Kipas ${id}`,
        },
        current_status: badge('Rusak Berat'),
        proposal: {
            status_at_proposal: badge('Baik'),
            proposed_status: badge('Rusak Berat'),
            vendor_note: 'Motor terbakar',
            decision_note: 'Disetujui uji',
            decided_by_name: 'Petugas Satu',
            decided_at: '2026-11-15T03:00:00+00:00',
        },
        purchase_order: { id: 'po1', po_number: 'SY/PO/R/0001/2026' },
        closed_by_name: null,
        closed_at: null,
        closed_note: null,
        can: { close: true },
        ...overrides,
    };
}

export function paginated<T>(
    data: T[],
    overrides: Partial<Paginated<T>> = {},
): Paginated<T> {
    return {
        data,
        current_page: 1,
        last_page: 1,
        per_page: 25,
        total: data.length,
        from: data.length > 0 ? 1 : null,
        to: data.length > 0 ? data.length : null,
        prev_url: null,
        next_url: null,
        ...overrides,
    };
}

export function pendingRow(
    overrides: Partial<PendingProposalRow> & { id?: string } = {},
): PendingProposalRow {
    const id = overrides.id ?? 'p1';

    return {
        id,
        asset: {
            id: `a-${id}`,
            asset_number: `SY-${id.toUpperCase()}`,
            name: `Kipas ${id}`,
        },
        current_status: badge('Baik'),
        proposed_status: badge('Rusak Berat'),
        purchase_order: { id: 'po1', po_number: 'SY/PO/R/0001/2026' },
        created_at: '2026-11-16T03:00:00+00:00',
        session_label: 'SPK/2026/01',
        ...overrides,
    };
}
