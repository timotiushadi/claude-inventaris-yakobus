import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { AssetLoanHistory } from './asset-loan-history';
import type { LoanHistoryEntry } from '@/components/loans/types';

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const entry = (
    overrides: Partial<LoanHistoryEntry> = {},
): LoanHistoryEntry => ({
    id: 'h1',
    borrower: { name: 'OMK', institution: 'Paroki SY', internal_tenant: null },
    loan_date: '2026-09-01',
    planned_return_date: '2026-09-05',
    actual_return_date: '2026-09-04',
    note: null,
    return_condition_note: null,
    returned_by_name: 'Pak Budi',
    state: 'returned',
    days_overdue: null,
    creator: 'Petugas Satu',
    returner: 'Petugas Dua',
    ...overrides,
});

describe('AssetLoanHistory', () => {
    it('menandai peminjaman ke Peminjam Internal dengan teks sekunder, tidak pada Peminjam biasa', () => {
        render(
            <AssetLoanHistory
                loans={[
                    entry({
                        id: 'h2',
                        borrower: {
                            name: 'Internal — Tenant AG',
                            institution: 'Stasi AG',
                            internal_tenant: { code: 'AG' },
                        },
                    }),
                    entry(),
                ]}
            />,
        );

        const tags = screen.getAllByText(/borrower_internal\.tag/);

        expect(tags).toHaveLength(1);
        expect(tags[0]).toHaveTextContent(
            'borrower_internal.tag {"code":"AG"}',
        );
        expect(tags[0].className).not.toMatch(/border|bg-/);
    });

    it('tanpa peminjaman: keterangan kosong, tanpa tombol (hanya-tambah)', () => {
        render(<AssetLoanHistory loans={[]} />);

        expect(
            screen.getByText('asset_detail.loans_empty'),
        ).toBeInTheDocument();
        expect(screen.queryByRole('button')).toBeNull();
    });
});
