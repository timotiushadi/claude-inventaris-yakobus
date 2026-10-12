import { fireEvent, render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
import type { CurrentLoan, LoanHistoryEntry } from '@/components/loans/types';
import AssetsShow from './show';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({
        href,
        children,
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => <a href={typeof href === 'string' ? href : href.url}>{children}</a>,
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

vi.mock('@/components/assets/asset-status-change-trigger', () => ({
    AssetStatusChangeTrigger: () => null,
}));

vi.mock('@/components/assets/asset-transfer-trigger', () => ({
    AssetTransferTrigger: () => null,
}));

vi.mock('@/components/assets/asset-loan-trigger', () => ({
    AssetLoanTrigger: (props: {
        allowed: boolean;
        blockedReason: string | null;
        currentLoan: { id: string | number } | null;
        canReturn: boolean;
        options: unknown;
    }) => (
        <div data-testid="loan-trigger">
            {String(props.allowed)}|{props.blockedReason ?? 'bebas'}|
            {props.currentLoan?.id ?? 'tanpa-pinjaman'}|
            {String(props.canReturn)}|
            {props.options === null ? 'tanpa-opsi' : 'ada-opsi'}
        </div>
    ),
}));

const asset = {
    id: 'a1',
    asset_number: 'SY-0102-001',
    name: 'Kursi Lipat',
    name_note: null,
    location_id: 'loc-1',
    brand: null,
    model_type: null,
    serial_number: null,
    category: '01 · Furnitur',
    main_location: null,
    room: 'Aula',
    division: 'Liturgi',
    unit_type: 'benda_sendiri',
    status: {
        name: 'Baik',
        dihitung_aset_aktif: true,
        wajib_diaudit: true,
        mengunci_transaksi: false,
    },
    is_on_loan: false,
    imported_without_photo: false,
    photo_url: null,
    photos: [],
    acquired: null,
    acquisition_source: 'pembelian',
    invoice_number: null,
    has_invoice: false,
    purchase_date: null,
    purchase_price: null,
    other_costs: null,
    acquisition_value: null,
    book_value_accounting: null,
    book_value_tax: null,
    useful_life_years: null,
    tax_group: null,
    custom_fields: [],
    created_at: null,
};

const current = (overrides: Partial<CurrentLoan> = {}): CurrentLoan => ({
    id: 'l1',
    borrower: {
        name: 'Komunitas Lansia',
        institution: 'Paroki Barat',
        internal_tenant: null,
    },
    loan_date: '2026-10-01',
    planned_return_date: '2026-10-05',
    note: null,
    state: 'running',
    days_overdue: null,
    days_remaining: 2,
    ...overrides,
});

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

const renderShow = (
    extra: {
        currentLoan?: CurrentLoan | null;
        lendBlockedReason?: string | null;
        loans?: LoanHistoryEntry[];
        lend?: boolean;
        returnLoan?: boolean;
        isOnLoan?: boolean;
    } = {},
) =>
    render(
        <AssetsShow
            asset={{ ...asset, is_on_loan: extra.isOnLoan ?? false }}
            status_history={[]}
            tabs={['summary', 'movement_history']}
            changeable_statuses={[]}
            change_status_blocked_reason={null}
            child_items_a={[]}
            child_item_settlements={[]}
            child_items_locked_reason={null}
            child_items_b={[]}
            child_item_status_history={[]}
            piece_count={{
                unit_type: 'benda_sendiri',
                counted_parent: true,
                pieces: 1,
            }}
            child_item_b_options={null}
            move_blocked_reason={null}
            transfer_options={null}
            transfers={[]}
            current_loan={extra.currentLoan ?? null}
            lend_blocked_reason={extra.lendBlockedReason ?? null}
            loan_options={
                extra.lend && !extra.currentLoan && !extra.lendBlockedReason
                    ? { borrowers: [] }
                    : null
            }
            loans={extra.loans ?? []}
            can={{
                change_status: false,
                manage_child_items: false,
                print_sticker: false,
                edit: false,
                move: false,
                lend: extra.lend ?? false,
                return_loan: extra.returnLoan ?? false,
            }}
        />,
    );

const openMovementTab = () =>
    fireEvent.click(
        screen.getByRole('tab', { name: 'asset_detail.tabs.movement_history' }),
    );

describe('Detail Aset: Peminjaman (5.4b)', () => {
    it('meneruskan wewenang, alasan, peminjaman berjalan, dan pilihan ke pemicu', () => {
        renderShow({ lend: true, returnLoan: true });

        expect(screen.getByTestId('loan-trigger')).toHaveTextContent(
            'true|bebas|tanpa-pinjaman|true|ada-opsi',
        );
    });

    it('keadaan macet: alasan diteruskan, tanpa peminjaman dan tanpa pilihan', () => {
        renderShow({
            lend: true,
            returnLoan: true,
            isOnLoan: true,
            lendBlockedReason: 'Aset ini sudah tercatat sedang dipinjam.',
        });

        expect(screen.getByTestId('loan-trigger')).toHaveTextContent(
            'true|Aset ini sudah tercatat sedang dipinjam.|tanpa-pinjaman|true|tanpa-opsi',
        );
        // Chip dari penanda, tanpa varian terlambat.
        expect(
            document.querySelector('[data-condition="on_loan"]'),
        ).not.toHaveAttribute('data-variant');
    });

    it('chip Sedang Dipinjamkan berjalan tanpa varian; terlambat memakai varian', () => {
        const { unmount } = renderShow({ currentLoan: current() });

        expect(
            document.querySelector('[data-condition="on_loan"]'),
        ).not.toHaveAttribute('data-variant');
        unmount();

        renderShow({
            currentLoan: current({
                state: 'overdue',
                days_overdue: 6,
                days_remaining: null,
            }),
        });

        expect(
            document.querySelector('[data-condition="on_loan"]'),
        ).toHaveAttribute('data-variant', 'overdue');
    });

    it('Riwayat Peminjaman adalah bagian di tab Riwayat Pemindahan, bukan tab baru', () => {
        renderShow({ loans: [entry()] });

        expect(
            screen.queryByRole('tab', { name: /asset_detail\.tabs\.loan/ }),
        ).toBeNull();

        openMovementTab();

        expect(
            screen.getByRole('heading', { name: 'asset_detail.loans_title' }),
        ).toBeInTheDocument();
        expect(
            screen.getByText(
                'movement_history.loan.borrower {"name":"OMK","institution":"Paroki SY"}',
            ),
        ).toBeInTheDocument();
        expect(
            screen.getByText(/movement_history\.loan\.returned_on/),
        ).toHaveTextContent('4 September 2026');
        // Hanya-tambah: tanpa tombol ubah atau hapus.
        expect(
            screen.queryByRole('button', { name: /ubah|hapus/i }),
        ).toBeNull();
    });

    it('riwayat kosong menampilkan keterangan', () => {
        renderShow({});
        openMovementTab();

        expect(
            screen.getByText('asset_detail.loans_empty'),
        ).toBeInTheDocument();
    });

    it('peminjaman terlambat di riwayat diberi chip varian dan hari dari server', () => {
        renderShow({
            loans: [
                entry({
                    id: 'h2',
                    actual_return_date: null,
                    state: 'overdue',
                    days_overdue: 3,
                }),
            ],
        });
        openMovementTab();

        const section = screen
            .getByRole('heading', { name: 'asset_detail.loans_title' })
            .closest('section') as HTMLElement;

        expect(
            within(section).getByText(
                'asset_loan.state.overdue_days {"days":3}',
            ),
        ).toBeInTheDocument();
        expect(
            section.querySelector('[data-variant="overdue"]'),
        ).not.toBeNull();
        expect(
            within(section).getByText(/movement_history\.loan\.not_returned/),
        ).toBeInTheDocument();
    });
});
