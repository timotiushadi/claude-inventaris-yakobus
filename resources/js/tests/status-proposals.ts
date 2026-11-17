import type { StatusProposalRow } from '@/components/purchase-orders/types';

/** Perlengkapan test tab Usulan Status (6.9c): pembangun baris persis daftar putih `StatusProposalScreenPayload`. */
export const badge = (name: string) => ({
    name,
    dihitung_aset_aktif: true,
    wajib_diaudit: false,
    mengunci_transaksi: false,
});

export function proposalRow(
    overrides: Partial<StatusProposalRow> & { id?: string } = {},
): StatusProposalRow {
    const id = overrides.id ?? 'p1';

    return {
        id,
        asset: {
            id: `a-${id}`,
            asset_number: `SY-${id.toUpperCase()}`,
            name: `Kipas ${id}`,
        },
        status_at_proposal: badge('Rusak Ringan'),
        current_status: badge('Baik'),
        proposed_status: badge('Rusak Berat'),
        vendor_note: 'Motor terbakar',
        work: {
            work_note: 'Sudah dicek',
            is_unrepairable: false,
            urgent_note: null,
        },
        photos: { before: [], after: [] },
        session_label: 'SPK/2026/01',
        created_at: '2026-11-16T03:00:00+00:00',
        decision: 'menunggu',
        auto_rejection: null,
        decided_by_name: null,
        decided_at: null,
        decision_note: null,
        approve_blocked_reason: null,
        can: { approve: true, reject: true },
        ...overrides,
    };
}
