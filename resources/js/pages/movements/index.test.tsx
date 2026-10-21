import { fireEvent, render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { clearAllMoveCarts } from '@/hooks/use-move-cart';
import { resetSkeletonRows } from '@/lib/list-skeleton-rows';
import {
    deferredReloads,
    resetDeferred,
    setDeferredPage,
} from '@/tests/inertia-deferred';
import MovementsIndex from './index';

const inertia = vi.hoisted(() => ({
    gets: [] as { url: string; params: unknown; options: unknown }[],
}));

vi.mock('@inertiajs/react', async () => ({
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
    // Tiruan bersama yang meniru keputusan `<Deferred>` asli (G-191).
    Deferred: (await import('@/tests/inertia-deferred')).Deferred,
    router: {
        get: (url: string, params: unknown, options: unknown) => {
            inertia.gets.push({ url, params, options });
        },
        reload: (await import('@/tests/inertia-deferred')).reload,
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

/**
 * `movements: undefined` = baris belum tiba (tertunda, G-191); `rescued` = server gagal
 * memuatnya. Props yang sama diberikan ke tiruan `<Deferred>` supaya keputusannya sama.
 */
const page = (
    props: Partial<Parameters<typeof MovementsIndex>[0]> = {},
    rescued = false,
) => {
    const merged = {
        movements: {
            data: [row()],
            current_page: 1,
            last_page: 1,
            total: 1,
            from: 1,
            to: 1,
            prev_url: null,
            next_url: null,
        },
        filters: {},
        has_any: true,
        can: { move_cta: true, view_asset: true, move: true },
        correction_options: null,
        ...props,
    };

    setDeferredPage(merged, rescued ? ['movements'] : []);

    return <MovementsIndex {...merged} />;
};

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
    resetDeferred();
    resetSkeletonRows();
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

    it('Terapkan mengirim from dan to ke router.get dengan preserveState', async () => {
        render(page());

        // Diketik angka demi angka: membuktikan masker dan penguraian dd/mm/yyyy.
        await userEvent.type(
            screen.getByLabelText('movement_history.filters.from'),
            '01102026',
        );
        await userEvent.type(
            screen.getByLabelText('movement_history.filters.to'),
            '09/10/2026',
        );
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

describe('Riwayat Pemindahan: baris tertunda (G-191)', () => {
    const skeletonRows = () =>
        screen
            .getByTestId('list-skeleton')
            .querySelectorAll('[data-skeleton-row]');

    it('V1: sebelum baris tiba, kerangka tampil dan tidak ada status kosong, paginasi, atau tabel', () => {
        render(page({ movements: undefined }));

        const skeleton = screen.getByTestId('list-skeleton');

        expect(skeleton).toHaveAttribute('aria-busy', 'true');
        expect(within(skeleton).getByText('deferred_list.loading')).toHaveClass(
            'sr-only',
        );
        expect(
            screen.getByRole('heading', { name: 'movement_history.title' }),
        ).toBeInTheDocument();
        expect(screen.getByRole('search')).toBeInTheDocument();
        expect(
            screen.getByRole('button', {
                name: 'movement_history.filters.apply',
            }),
        ).toBeInTheDocument();
        expect(screen.queryByText('movement_history.no_results')).toBeNull();
        expect(screen.queryByText('movement_history.empty')).toBeNull();
        expect(
            screen.queryByText('movement_history.empty_readonly'),
        ).toBeNull();
        expect(screen.queryByRole('table')).toBeNull();
        expect(screen.queryByRole('navigation')).toBeNull();
    });

    it('V2: kerangka sebanyak baris terakhir yang tampil, dan 5 baris pada muat pertama', () => {
        const { unmount } = render(page({ movements: undefined }));
        expect(skeletonRows()).toHaveLength(5);
        unmount();

        const three = {
            ...empty,
            data: [row({ id: 'a' }), row({ id: 'b' }), row({ id: 'c' })],
            total: 3,
            from: 1,
            to: 3,
        };
        const { rerender } = render(page({ movements: three }));
        expect(screen.getByRole('table')).toBeInTheDocument();

        rerender(page({ movements: undefined }));

        expect(skeletonRows()).toHaveLength(3);
        expect(screen.queryByRole('table')).toBeNull();
    });

    it('V3: ganti filter lewat router.get dipanggil dan kerangka tampil lagi', async () => {
        const user = userEvent.setup();
        const { rerender } = render(page());
        expect(screen.getByRole('table')).toBeInTheDocument();

        await user.selectOptions(
            screen.getByLabelText('movement_history.filters.kind'),
            'massal',
        );
        await user.click(
            screen.getByRole('button', {
                name: 'movement_history.filters.apply',
            }),
        );

        expect(inertia.gets.at(-1)?.params).toEqual({ kind: 'massal' });

        // Inertia mengosongkan prop baris pada kunjungan baru: kerangka, bukan tabel lama.
        rerender(page({ movements: undefined, filters: { kind: 'massal' } }));
        expect(screen.getByTestId('list-skeleton')).toBeInTheDocument();
        expect(screen.queryByRole('table')).toBeNull();
    });

    it('V4: bila server gagal, pesan dan Coba Lagi memuat ulang hanya prop movements', () => {
        render(page({ movements: undefined }, true));

        expect(screen.getByRole('alert')).toHaveTextContent(
            'deferred_list.failed',
        );
        expect(screen.queryByTestId('list-skeleton')).toBeNull();
        expect(screen.queryByRole('table')).toBeNull();
        expect(screen.getByRole('search')).toBeInTheDocument();

        fireEvent.click(
            screen.getByRole('button', { name: 'deferred_list.retry' }),
        );

        expect(deferredReloads()).toEqual([{ only: ['movements'] }]);
    });

    it('V5: tombol Pemindahan Massal tetap membaca isi keranjang saat baris memuat', () => {
        window.sessionStorage.setItem(
            'inventaris.move-cart.v1:sy:7',
            JSON.stringify({
                v: 1,
                ids: [
                    '00000000-0000-4000-8000-000000000001',
                    '00000000-0000-4000-8000-000000000002',
                ],
            }),
        );
        render(page({ movements: undefined }));

        expect(screen.getByTestId('list-skeleton')).toBeInTheDocument();
        expect(
            screen.getByRole('link', {
                name: 'movement_history.bulk_cta_count {"count":2}',
            }),
        ).toBeInTheDocument();
    });

    it('halaman tanpa baris padahal total > 0 bukan "belum ada" maupun "tidak ada hasil"', () => {
        render(page({ movements: { ...empty, total: 9, last_page: 1 } }));

        expect(
            screen.getByText('deferred_list.out_of_range'),
        ).toBeInTheDocument();
        expect(screen.queryByText('movement_history.no_results')).toBeNull();
        expect(screen.queryByText('movement_history.empty')).toBeNull();
        expect(screen.getByRole('navigation')).toBeInTheDocument();
    });
});
