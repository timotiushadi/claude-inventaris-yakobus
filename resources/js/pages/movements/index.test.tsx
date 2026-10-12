import { fireEvent, render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { clearAllMoveCarts } from '@/hooks/use-move-cart';
import MovementsIndex from './index';

const inertia = vi.hoisted(() => ({
    gets: [] as { url: string; params: unknown; options: unknown }[],
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({
        href,
        children,
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => <a href={typeof href === 'string' ? href : href.url}>{children}</a>,
    usePage: () => ({
        props: { auth: { user: { id: 7 }, active_tenant: { id: 'sy' } } },
    }),
    router: {
        get: (url: string, params: unknown, options: unknown) => {
            inertia.gets.push({ url, params, options });
        },
    },
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const row = (overrides: Record<string, unknown> = {}) => ({
    id: 'm1',
    type: 'transfer' as const,
    kind: 'permanen',
    occurred_at: '2026-10-09T17:30:00+00:00',
    asset: {
        id: 'a1',
        asset_number: 'SY-070-000015-2026',
        name: 'Kursi Lipat',
    },
    from_room: '0102 · Aula',
    to_room: '0103 · Sakristi',
    reason: 'Renovasi',
    actor: 'Petugas Satu',
    during_audit_period: false,
    is_cancellation: false,
    cancels: null,
    cancelled_at: null,
    correction: null,
    ...overrides,
});

const page = (props: Partial<Parameters<typeof MovementsIndex>[0]> = {}) => (
    <MovementsIndex
        movements={{
            data: [row()],
            current_page: 1,
            last_page: 1,
            total: 1,
            from: 1,
            to: 1,
            prev_url: null,
            next_url: null,
        }}
        filters={{}}
        has_any
        can={{ move_cta: true, view_asset: true, move: true }}
        correction_options={null}
        {...props}
    />
);

const empty = {
    data: [],
    current_page: 1,
    last_page: 1,
    total: 0,
    from: null,
    to: null,
    prev_url: null,
    next_url: null,
};

beforeEach(() => {
    inertia.gets = [];
    clearAllMoveCarts();
    window.sessionStorage.clear();
});

describe('Riwayat Pemindahan (SCR-F01)', () => {
    it('menampilkan baris: tanggal WIB, aset, asal ke tujuan, alasan, pelaku, bentuk', () => {
        render(page());

        // Tabel desktop dan kartu ponsel sama-sama ada di DOM (disembunyikan CSS).
        const table = screen.getByRole('table');

        expect(
            within(table).getByText(/10 Oktober 2026 pukul 00[.:]30/),
        ).toBeInTheDocument();
        expect(
            within(table).getByText('SY-070-000015-2026'),
        ).toBeInTheDocument();
        expect(
            within(table).getByText(
                'movement_history.transition {"from":"0102 · Aula","to":"0103 · Sakristi"}',
            ),
        ).toBeInTheDocument();
        expect(within(table).getByText('Renovasi')).toBeInTheDocument();
        expect(within(table).getByText('Petugas Satu')).toBeInTheDocument();
        expect(
            within(table).getByText('movement_history.kind.permanen'),
        ).toBeInTheDocument();
    });

    it('nomor aset tertaut ke Detail Aset hanya bila can.view_asset', () => {
        const { unmount } = render(page());
        const links = screen
            .getAllByRole('link', { name: /SY-070-000015-2026/ })
            .map((link) => link.getAttribute('href'));

        expect(links).toEqual(['/assets/a1', '/assets/a1']);
        unmount();

        render(
            page({ can: { move_cta: true, view_asset: false, move: true } }),
        );
        expect(
            screen.queryByRole('link', { name: /SY-070-000015-2026/ }),
        ).toBeNull();
        expect(screen.getAllByText('SY-070-000015-2026').length).toBe(2);
    });

    it('belum ada data: teks dan tombol Pindahkan Aset menuju pemindai, tanpa filter', () => {
        render(page({ movements: empty, has_any: false }));

        expect(screen.getByText('movement_history.empty')).toBeInTheDocument();
        expect(
            screen.getByRole('link', { name: 'movement_history.move_cta' }),
        ).toHaveAttribute('href', '/scan');
        expect(screen.queryByRole('search')).toBeNull();
        expect(
            screen.queryByRole('button', {
                name: 'movement_history.filters.reset',
            }),
        ).toBeNull();
    });

    it('belum ada data tanpa wewenang pindah: teks baca-saja dan tanpa tombol', () => {
        render(
            page({
                movements: empty,
                has_any: false,
                can: { move_cta: false, view_asset: true, move: false },
            }),
        );

        expect(
            screen.getByText('movement_history.empty_readonly'),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('link', { name: 'movement_history.move_cta' }),
        ).toBeNull();
    });

    it('hasil filter kosong: pesan berbeda dan Atur Ulang Filter mengosongkan filter', () => {
        render(
            page({
                movements: empty,
                has_any: true,
                filters: { from: '2026-10-01', to: '2026-10-02' },
            }),
        );

        expect(
            screen.getByText('movement_history.no_results'),
        ).toBeInTheDocument();
        expect(screen.queryByText('movement_history.empty')).toBeNull();

        const resets = screen.getAllByRole('button', {
            name: 'movement_history.filters.reset',
        });
        fireEvent.click(resets[resets.length - 1]);

        expect(inertia.gets).toHaveLength(1);
        expect(inertia.gets[0].url).toBe('/movements');
        expect(inertia.gets[0].params).toEqual({});
        expect(
            (
                screen.getByLabelText(
                    'movement_history.filters.from',
                ) as HTMLInputElement
            ).value,
        ).toBe('');
    });

    it('Terapkan mengirim from dan to ke router.get dengan preserveState', () => {
        render(page());

        fireEvent.change(
            screen.getByLabelText('movement_history.filters.from'),
            { target: { value: '2026-10-01' } },
        );
        fireEvent.change(screen.getByLabelText('movement_history.filters.to'), {
            target: { value: '2026-10-09' },
        });
        fireEvent.click(
            screen.getByRole('button', {
                name: 'movement_history.filters.apply',
            }),
        );

        expect(inertia.gets).toHaveLength(1);
        expect(inertia.gets[0].url).toBe('/movements');
        expect(inertia.gets[0].params).toEqual({
            from: '2026-10-01',
            to: '2026-10-09',
        });
        expect(inertia.gets[0].options).toMatchObject({ preserveState: true });
    });

    it('paginasi memakai tautan dari server', () => {
        render(
            page({
                movements: {
                    ...empty,
                    data: [row()],
                    current_page: 2,
                    last_page: 3,
                    total: 60,
                    from: 26,
                    to: 50,
                    prev_url: '/movements?page=1',
                    next_url: '/movements?page=3',
                },
            }),
        );

        expect(
            screen.getByRole('link', { name: 'movement_history.previous' }),
        ).toHaveAttribute('href', '/movements?page=1');
        expect(
            screen.getByRole('link', { name: 'movement_history.next' }),
        ).toHaveAttribute('href', '/movements?page=3');
    });

    it('hanya-tambah: tanpa tombol ubah, hapus, atau koreksi pada baris', () => {
        render(page());

        for (const label of [/ubah|edit/i, /hapus|delete/i, /koreksi/i]) {
            expect(screen.queryByRole('button', { name: label })).toBeNull();
            expect(screen.queryByRole('link', { name: label })).toBeNull();
        }
    });

    it('filter Bentuk mengirim kind bersama tanggal dan ikut diatur ulang', () => {
        render(page({ filters: { kind: 'massal' } }));

        const select = screen.getByLabelText(
            'movement_history.filters.kind',
        ) as HTMLSelectElement;

        expect(select.value).toBe('massal');
        expect(
            within(select).getByText('movement_history.filters.kind_all'),
        ).toBeInTheDocument();

        fireEvent.change(select, { target: { value: 'permanen' } });
        fireEvent.click(
            screen.getByRole('button', {
                name: 'movement_history.filters.apply',
            }),
        );

        expect(inertia.gets[0].params).toEqual({ kind: 'permanen' });
        expect(inertia.gets[0].options).toMatchObject({ preserveState: true });

        fireEvent.click(
            screen.getAllByRole('button', {
                name: 'movement_history.filters.reset',
            })[0],
        );

        expect(inertia.gets[1].params).toEqual({});
        expect(select.value).toBe('');
    });

    it('tombol Pemindahan Massal membawa isi keranjang dan jumlahnya', () => {
        window.sessionStorage.setItem(
            'inventaris.move-cart.v1:sy:7',
            JSON.stringify({
                v: 1,
                ids: ['00000000-0000-4000-8000-000000000001'],
            }),
        );
        render(page());

        expect(
            screen.getByRole('link', {
                name: 'movement_history.bulk_cta_count {"count":1}',
            }),
        ).toHaveAttribute(
            'href',
            '/movements/bulk?ids%5B%5D=00000000-0000-4000-8000-000000000001',
        );
    });

    it('keranjang kosong: tombol tanpa jumlah; tanpa wewenang pindah: tidak dirender', () => {
        const { unmount } = render(page());

        expect(
            screen.getByRole('link', { name: 'movement_history.bulk_cta' }),
        ).toHaveAttribute('href', '/movements/bulk');
        unmount();

        render(
            page({ can: { move_cta: false, view_asset: true, move: false } }),
        );
        expect(
            screen.queryByRole('link', { name: /movement_history.bulk_cta/ }),
        ).toBeNull();
    });
});

describe('Riwayat Pemindahan: peminjaman (5.4b)', () => {
    it('filter Bentuk menawarkan Peminjaman dan mengirimnya sebagai kind=peminjaman', () => {
        render(page());

        const select = screen.getByLabelText(
            'movement_history.filters.kind',
        ) as HTMLSelectElement;

        expect(
            Array.from(select.options).map((option) => option.value),
        ).toEqual(['', 'permanen', 'massal', 'peminjaman']);

        fireEvent.change(select, { target: { value: 'peminjaman' } });
        fireEvent.click(
            screen.getByRole('button', {
                name: 'movement_history.filters.apply',
            }),
        );

        expect(inertia.gets[0].params).toEqual({ kind: 'peminjaman' });
    });

    it('menautkan ke Peminjaman Aktif', () => {
        render(page());

        expect(
            screen.getByRole('link', { name: 'movement_history.loans_link' }),
        ).toHaveAttribute('href', '/loans');
    });

    it('menautkan ke Buku Antar Tenant', () => {
        render(page());

        expect(
            screen.getByRole('link', { name: 'movement_history.ledger_link' }),
        ).toHaveAttribute('href', '/transfer-ledger');
    });

    it('baris peminjaman berdampingan dengan baris pemindahan tanpa tombol Koreksi', () => {
        render(
            page({
                movements: {
                    ...empty,
                    total: 2,
                    from: 1,
                    to: 2,
                    data: [
                        row(),
                        {
                            id: 'l1',
                            type: 'loan',
                            kind: 'peminjaman',
                            occurred_at: '2026-10-09T08:00:00+00:00',
                            asset: {
                                id: 'a2',
                                asset_number: 'SY-070-000020-2026',
                                name: 'Proyektor',
                            },
                            actor: 'Petugas Dua',
                            borrower: {
                                name: 'OMK',
                                institution: 'Paroki SY',
                                internal_tenant: null,
                            },
                            loan_date: '2026-10-01',
                            planned_return_date: '2026-10-05',
                            actual_return_date: null,
                            state: 'running',
                        },
                    ],
                },
            }),
        );

        const table = screen.getByRole('table');

        expect(within(table).getByText('Proyektor')).toBeInTheDocument();
        expect(
            within(table).getByText('movement_history.kind.peminjaman'),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: /movement_correction/ }),
        ).toBeNull();
    });
});
