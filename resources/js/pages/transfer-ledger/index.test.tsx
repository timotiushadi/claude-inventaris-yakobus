import { fireEvent, render, screen, within } from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type {
    IncomingRow,
    OutgoingRow,
} from '@/components/transfer-ledger/types';
import TransferLedgerIndex from './index';

type Visit = { url: string; data: unknown };

const inertia = vi.hoisted(() => ({ gets: [] as Visit[] }));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({
        href,
        children,
        className,
    }: {
        href: string | { url: string };
        children: ReactNode;
        className?: string;
    }) => (
        <a
            href={typeof href === 'string' ? href : href.url}
            className={className}
        >
            {children}
        </a>
    ),
    router: {
        get: (url: string, data: unknown) => {
            inertia.gets.push({ url, data });
        },
    },
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const out: OutgoingRow = {
    id: 'u1',
    direction: 'out',
    type: 'pinjam',
    status: 'berjalan',
    held: false,
    held_step: null,
    transfer_number: 'SY-BP-2026-0001',
    asset_number: 'SY-070-000015-2026',
    item_description: 'Kursi Lipat',
    counterparty_code: 'KJP',
    from_room_text: '0102 · Aula',
    note: null,
    backfilled: false,
    asset_href: '/assets/a1',
    steps: [
        {
            step: 'diajukan',
            occurred_at: '2026-10-09T08:00:00+00:00',
            actor: 'Petugas Satu',
        },
    ],
};

const incoming: IncomingRow = {
    direction: 'in',
    type: 'pinjam',
    status: 'berjalan',
    held: false,
    held_step: null,
    transfer_number: 'KJP-BP-2026-0007',
    asset_number: 'KJP-070-000001-2026',
    item_description: 'Meja Lipat',
    counterparty_code: 'SY',
    steps: [{ step: 'diajukan', occurred_at: '2026-10-09' }],
};

const page = (
    props: {
        rows?: (OutgoingRow | IncomingRow)[];
        filters?: Record<string, string>;
        hasAny?: boolean;
        heldCount?: number;
        receiveGrant?: boolean;
    } = {},
) => {
    const rows = props.rows ?? [out, incoming];

    return (
        <TransferLedgerIndex
            {...({
                transfers: {
                    data: rows,
                    current_page: 2,
                    last_page: 3,
                    total: 60,
                    from: rows.length > 0 ? 26 : null,
                    to: rows.length > 0 ? 25 + rows.length : null,
                    prev_url: '/transfer-ledger?page=1',
                    next_url: '/transfer-ledger?page=3',
                },
                filters: props.filters ?? {},
                has_any: props.hasAny ?? true,
                held_count: props.heldCount ?? 0,
                can: {
                    view_asset: true,
                    receive_grant: props.receiveGrant ?? false,
                },
            } as ComponentProps<typeof TransferLedgerIndex>)}
        />
    );
};

beforeEach(() => {
    inertia.gets.length = 0;
});

describe('Buku Antar Tenant (SCR-F11)', () => {
    it('merender judul, tabel, rentang, halaman, dan paginasi berlabel', () => {
        render(page());

        expect(
            screen.getByRole('heading', { name: 'transfer_ledger.title' }),
        ).toBeInTheDocument();
        expect(screen.getByRole('table')).toBeInTheDocument();
        expect(
            screen.getByText(
                'transfer_ledger.range {"from":26,"to":27,"total":60}',
            ),
        ).toBeInTheDocument();
        expect(
            screen.getByText('transfer_ledger.page {"page":2,"last":3}'),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('link', { name: 'transfer_ledger.previous' }),
        ).toHaveAttribute('href', '/transfer-ledger?page=1');
        expect(
            screen.getByRole('link', { name: 'transfer_ledger.next' }),
        ).toHaveAttribute('href', '/transfer-ledger?page=3');
    });

    it('tautan balik ke Riwayat Pemindahan dan Peminjaman Aktif', () => {
        render(page());

        expect(
            screen.getByRole('link', {
                name: 'transfer_ledger.movements_link',
            }),
        ).toHaveAttribute('href', '/movements');
        expect(
            screen.getByRole('link', { name: 'transfer_ledger.loans_link' }),
        ).toHaveAttribute('href', '/loans');
    });

    it('layar baca: satu-satunya tombol adalah Terapkan, tanpa ubah/hapus', () => {
        render(page());

        expect(
            screen.getAllByRole('button').map((button) => button.textContent),
        ).toEqual(['transfer_ledger.filters.apply']);
    });

    it('pita amber hanya bila ada Tertahan, dengan tautan ke ?status=tertahan', () => {
        const { unmount } = render(page({ heldCount: 0 }));
        expect(screen.queryByText(/transfer_ledger\.held_banner/)).toBeNull();
        unmount();

        render(page({ heldCount: 2 }));

        const banner = screen.getByText(
            'transfer_ledger.held_banner {"count":2}',
        );

        expect(banner.closest('div.border-y-2')).toHaveClass(
            'border-warning-600',
            'bg-warning-200',
        );
        expect(
            screen.getByRole('link', {
                name: 'transfer_ledger.held_banner_action',
            }),
        ).toHaveAttribute('href', '/transfer-ledger?status=tertahan');
    });

    it('tautan pita tidak ditawarkan lagi saat filter Tertahan sudah aktif', () => {
        render(page({ heldCount: 2, filters: { status: 'tertahan' } }));

        expect(
            screen.queryByRole('link', {
                name: 'transfer_ledger.held_banner_action',
            }),
        ).toBeNull();
    });

    it('filter dikirim lewat router.get dan Atur Ulang mengosongkannya', () => {
        render(page({ filters: { type: 'pinjam', status: 'tertahan' } }));

        expect(
            screen.getByLabelText('transfer_ledger.filters.type'),
        ).toHaveValue('pinjam');

        const status = screen.getByLabelText('transfer_ledger.filters.status');
        expect(status).toHaveValue('tertahan');
        // Tertahan adalah opsi tersendiri di samping tujuh status tersimpan.
        expect(
            within(status)
                .getAllByRole('option')
                .map((option) => option.getAttribute('value')),
        ).toEqual([
            '',
            'tertahan',
            'diajukan',
            'berjalan',
            'dikembalikan',
            'ditutup_di_asal',
            'terbit_di_tujuan',
            'selesai',
            'dibatalkan',
        ]);

        fireEvent.change(
            screen.getByLabelText('transfer_ledger.filters.direction'),
            { target: { value: 'in' } },
        );
        fireEvent.change(
            screen.getByLabelText('transfer_ledger.filters.from'),
            { target: { value: '2026-10-01' } },
        );
        fireEvent.submit(status.closest('form') as HTMLFormElement);

        expect(inertia.gets.at(-1)).toEqual({
            url: '/transfer-ledger',
            data: {
                type: 'pinjam',
                direction: 'in',
                status: 'tertahan',
                from: '2026-10-01',
            },
        });

        fireEvent.click(
            screen.getByRole('button', {
                name: 'transfer_ledger.filters.reset',
            }),
        );
        expect(inertia.gets.at(-1)).toEqual({
            url: '/transfer-ledger',
            data: {},
        });
    });

    it('belum ada catatan: keadaan kosong pertama dengan langkah berikutnya, tanpa filter dan tabel', () => {
        render(page({ rows: [], hasAny: false }));

        expect(
            screen.getByText('transfer_ledger.empty.none_title'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('transfer_ledger.empty.none_body'),
        ).toBeInTheDocument();
        expect(screen.queryByRole('search')).toBeNull();
        expect(screen.queryByRole('table')).toBeNull();
    });

    it('hasil filter kosong: keadaan kedua dengan tombol Atur Ulang', () => {
        render(page({ rows: [], hasAny: true, filters: { type: 'hibah' } }));

        expect(
            screen.getByText('transfer_ledger.empty.filtered_title'),
        ).toBeInTheDocument();
        expect(
            screen.getAllByRole('button', {
                name: 'transfer_ledger.filters.reset',
            }).length,
        ).toBeGreaterThan(0);
    });
});

describe('Buku Antar Tenant tautan balik ke Terima Hibah (5.6b)', () => {
    it('tautan Terima Hibah ada bagi yang berwenang dan menuju SCR-F13', () => {
        render(page({ receiveGrant: true }));

        expect(
            screen.getByRole('link', { name: 'transfer_ledger.receive_link' }),
        ).toHaveAttribute('href', '/grants/incoming');
    });

    it('tanpa kewenangan tautan itu tidak dirender', () => {
        render(page({ receiveGrant: false }));

        expect(
            screen.queryByRole('link', {
                name: 'transfer_ledger.receive_link',
            }),
        ).toBeNull();
    });
});
