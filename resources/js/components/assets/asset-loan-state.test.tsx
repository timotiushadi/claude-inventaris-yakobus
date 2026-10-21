import { describe, expect, it } from 'vitest';
import { loanActionState } from './asset-loan-trigger';
import type { CurrentLoan } from '@/components/loans/types';

const loan: CurrentLoan = {
    id: 'l1',
    borrower: { name: 'OMK', institution: 'Paroki SY', internal_tenant: null },
    loan_date: '2026-10-01',
    planned_return_date: '2026-10-05',
    note: null,
    state: 'running',
    days_overdue: null,
    days_remaining: 2,
};

describe('loanActionState (satu predikat G-143)', () => {
    it.each([
        // [allowed, blockedReason, currentLoan, canReturn, hasil]
        [true, null, null, true, 'lend'],
        [true, 'PO aktif', null, true, 'lend_blocked'],
        [false, null, null, true, 'none'],
        [false, 'PO aktif', null, true, 'none'],
        [true, null, loan, true, 'return'],
        [true, null, loan, false, 'panel_only'],
        // Peminjaman berjalan mengalahkan wewenang dan alasan terhalang.
        [false, 'apa pun', loan, true, 'return'],
    ] as const)(
        'allowed=%s alasan=%s pinjaman=%s kembali=%s -> %s',
        (allowed, blockedReason, currentLoan, canReturn, expected) => {
            expect(
                loanActionState({
                    allowed,
                    blockedReason,
                    currentLoan,
                    canReturn,
                }),
            ).toBe(expected);
        },
    );
});
