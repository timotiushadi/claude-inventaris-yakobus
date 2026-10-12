import { fireEvent, render, screen, within } from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { LoanListRow } from '@/components/loans/loan-table';
import LoansIndex from './index';

type Visit = { url: string; data: unknown };

const inertia = vi.hoisted(() => ({
    gets: [] as Visit[],
    posts: [] as string[],
}));

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    return {
        Head: () => null,
        Link: ({
            href,
            children,
        }: {
            href: string | { url: string };
            children: ReactNode;
        }) => (
            <a href={typeof href === 'string' ? href : href.url}>{children}</a>
        ),
        router: {
            get: (url: string, data: unknown) => {
                inertia.gets.push({ url, data });
            },
        },
        useForm: (initial: Record<string, unknown>) => {
            const [data, setState] = React.useState(initial);

            return {
                data,
                setData: (key: string, value: unknown) =>
                    setState((current) => ({ ...current, [key]: value })),
                errors: {},
                processing: false,
                post: (url: string) => {
                    inertia.posts.push(url);
                },
            };
        },
    };
});

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const row = (overrides: Partial<LoanListRow> = {}): LoanListRow => ({
    id: 'l1',
    asset: { id: 'a1', asset_number: 'SY-0102-001', name: 'Kursi Lipat' },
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
    days_remaining: 3,
    ...overrides,
});

const page = (
    props: {
        rows?: LoanListRow[];
        filters?: { state?: string };
        hasAny?: boolean;
        overdueCount?: number;
        canReturn?: boolean;
        viewAsset?: boolean;
    } = {},
) => {
    const rows = props.rows ?? [row()];

    return (
        <LoansIndex
            {...({
                loans: {
                    data: rows,
                    current_page: 1,
                    last_page: 2,
                    total: rows.length,
                    from: rows.length > 0 ? 1 : null,
                    to: rows.length > 0 ? rows.length : null,
                    prev_url: null,
                    next_url: '/loans?page=2',
                },
                filters: props.filters ?? {},
                has_any: props.hasAny ?? true,
                overdue_count: props.overdueCount ?? 0,
                can: {
                    return: props.canReturn ?? true,
                    view_asset: props.viewAsset ?? true,
                },
            } as ComponentProps<typeof LoansIndex>)}
        />
    );
};

beforeEach(() => {
    inertia.gets.length = 0;
    inertia.posts.length = 0;
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2026-10-11T05:00:00Z'));
});

afterEach(() => {
    vi.useRealTimers();
});

describe('Daftar Peminjaman Aktif (SCR-F05)', () => {
    it('merender baris dengan tautan aset, tanggal kalender murni, dan sisa hari dari server', () => {
        render(page());

        const table = screen.getByRole('table');

        expect(
            within(table).getByRole('link', { name: /SY-0102-001/ }),
        ).toHaveAttribute('href', '/assets/a1');
        expect(within(table).getByText('Komunitas Lansia')).toBeInTheDocument();
        expect(within(table).getByText('Paroki Barat')).toBeInTheDocument();
        expect(within(table).getByText('1 Oktober 2026')).toBeInTheDocument();
        expect(within(table).getByText('5 Oktober 2026')).toBeInTheDocument();
        expect(
            within(table).getByText('asset_loan.state.remaining {"days":3}'),
        ).toBeInTheDocument();
    });

    it('hari jatuh tempo dan angka kosong dari server tidak ditebak di klien', () => {
        render(
            page({
                rows: [
                    row({ id: 'l2', days_remaining: 0 }),
                    row({ id: 'l3', days_remaining: null }),
                ],
            }),
        );

        const table = screen.getByRole('table');

        expect(
            within(table).getByText('asset_loan.state.due_today'),
        ).toBeInTheDocument();
        expect(
            within(table).getByText('asset_loan.state.running'),
        ).toBeInTheDocument();
    });

    it('terlambat: chip varian dan jumlah hari dari server, juga bila angka hari null', () => {
        render(
            page({
                rows: [
                    row({
                        id: 'l2',
                        state: 'overdue',
                        days_overdue: 6,
                        days_remaining: null,
                    }),
                    row({
                        id: 'l3',
                        state: 'overdue',
                        days_overdue: null,
                        days_remaining: null,
                    }),
                ],
            }),
        );

        const table = screen.getByRole('table');

        expect(table.querySelectorAll('[data-variant="overdue"]').length).toBe(
            2,
        );
        expect(
            within(table).getByText('asset_loan.state.overdue_days {"days":6}'),
        ).toBeInTheDocument();
        expect(
            within(table).getByText('asset_loan.state.overdue'),
        ).toBeInTheDocument();
    });

    it('Peminjam Internal ditandai di tabel dan di kartu ponsel; Peminjam biasa tidak', () => {
        render(
            page({
                rows: [
                    row({
                        id: 'l2',
                        borrower: {
                            name: 'Internal — Tenant KJP',
                            institution: 'Kapel JP',
                            internal_tenant: { code: 'KJP' },
                        },
                    }),
                    row({ id: 'l3' }),
                ],
            }),
        );

        const tags = screen.getAllByText(
            'borrower_internal.tag {"code":"KJP"}',
        );

        // Satu di tabel desktop, satu di kartu ponsel; baris biasa tidak ditandai.
        expect(tags).toHaveLength(2);
        expect(
            within(screen.getByRole('table')).getAllByText(
                /borrower_internal.tag/,
            ),
        ).toHaveLength(1);
    });

    it('header memuat tautan ke Buku Antar Tenant', () => {
        render(page());

        expect(
            screen.getByRole('link', { name: 'loan_active.ledger_link' }),
        ).toHaveAttribute('href', '/transfer-ledger');
    });

    it('nomor aset bukan tautan tanpa asset.view', () => {
        render(page({ viewAsset: false }));

        expect(
            within(screen.getByRole('table')).queryByRole('link'),
        ).toBeNull();
    });

    it('pita amber hanya bila ada yang terlambat, dengan jumlah dari server', () => {
        const { unmount } = render(page({ overdueCount: 0 }));
        expect(screen.queryByText(/loan_active\.overdue_banner/)).toBeNull();
        unmount();

        render(page({ overdueCount: 4 }));

        const banner = screen.getByText(
            'loan_active.overdue_banner {"count":4}',
        );

        expect(banner.closest('div.border-y-2')).toHaveClass(
            'border-warning-600',
            'bg-warning-200',
        );
    });

    it('filter Terlambat dikirim lewat router.get dan Reset mengosongkannya', () => {
        render(page({ filters: { state: 'overdue' } }));

        const select = screen.getByLabelText('loan_active.filters.state');
        expect(select).toHaveValue('overdue');

        fireEvent.change(select, { target: { value: '' } });
        fireEvent.submit(select.closest('form') as HTMLFormElement);
        expect(inertia.gets.at(-1)).toEqual({ url: '/loans', data: {} });

        fireEvent.click(
            screen.getByRole('button', { name: 'loan_active.filters.reset' }),
        );
        expect(inertia.gets.at(-1)).toEqual({ url: '/loans', data: {} });
    });

    it('tombol di pita menerapkan filter Terlambat', () => {
        render(page({ overdueCount: 2 }));

        fireEvent.click(
            screen.getByRole('button', {
                name: 'loan_active.overdue_banner_action',
            }),
        );

        expect(inertia.gets.at(-1)).toEqual({
            url: '/loans',
            data: { state: 'overdue' },
        });
    });

    it('tanpa peminjaman aktif: keadaan kosong pertama tanpa formulir filter', () => {
        render(page({ rows: [], hasAny: false }));

        expect(
            screen.getByText('loan_active.empty.none_title'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('loan_active.empty.none_body'),
        ).toBeInTheDocument();
        expect(screen.queryByRole('search')).toBeNull();
        expect(screen.queryByRole('table')).toBeNull();
    });

    it('hasil filter kosong: keadaan kedua dengan tombol Atur Ulang', () => {
        render(
            page({
                rows: [],
                hasAny: true,
                filters: { state: 'overdue' },
            }),
        );

        expect(
            screen.getByText('loan_active.empty.filtered_title'),
        ).toBeInTheDocument();
        expect(
            screen.getAllByRole('button', {
                name: 'loan_active.filters.reset',
            }).length,
        ).toBeGreaterThan(0);
    });

    it('Catat Pengembalian membuka dialog dengan peminjaman yang dibekukan', () => {
        const { rerender } = render(page());

        fireEvent.click(
            screen.getAllByRole('button', {
                name: 'loan_active.return_label {"number":"SY-0102-001"}',
            })[0],
        );

        const dialog = screen.getByRole('dialog');
        expect(
            within(dialog).getByText('Komunitas Lansia'),
        ).toBeInTheDocument();

        // Daftar dimuat ulang dan baris itu kini milik peminjam lain.
        rerender(
            page({
                rows: [
                    row({
                        borrower: {
                            name: 'OMK',
                            institution: 'Paroki SY',
                            internal_tenant: null,
                        },
                    }),
                ],
            }),
        );

        expect(
            within(screen.getByRole('dialog')).getByText('Komunitas Lansia'),
        ).toBeInTheDocument();
        expect(
            within(screen.getByRole('dialog')).queryByText('OMK'),
        ).toBeNull();
    });

    it('tanpa wewenang kembali: tidak ada tombol dan tidak ada kolom aksi; tidak pernah ada tombol ubah/hapus', () => {
        render(page({ canReturn: false }));

        expect(
            screen.queryByRole('columnheader', {
                name: 'loan_active.columns.actions',
            }),
        ).toBeNull();
        expect(
            screen.queryByRole('button', { name: /loan_active\.return_label/ }),
        ).toBeNull();
        expect(
            screen.queryByRole('button', { name: /ubah|hapus|edit/i }),
        ).toBeNull();
    });

    it('kartu ponsel memakai urutan nomor aset, keadaan, lalu Peminjam', () => {
        render(page());

        const card = screen
            .getAllByRole('listitem')
            .find((item) =>
                item.textContent?.includes('SY-0102-001'),
            ) as HTMLElement;

        const text = card.textContent ?? '';

        expect(text.indexOf('SY-0102-001')).toBeLessThan(
            text.indexOf('asset_loan.state.remaining'),
        );
        expect(text.indexOf('asset_loan.state.remaining')).toBeLessThan(
            text.indexOf('movement_history.loan.borrower'),
        );
    });
});
