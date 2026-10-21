import { fireEvent, render, screen } from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { clearAllMoveCarts } from '@/hooks/use-move-cart';
import AssetsIndex from './index';

type Visit = { url: string; data: unknown };

const inertia = vi.hoisted(() => ({
    gets: [] as Visit[],
    toasts: [] as string[],
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({
        href,
        children,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
    usePage: () => ({
        props: { auth: { user: { id: 7 }, active_tenant: { id: 'sy' } } },
    }),
    router: {
        get: (url: string, data: unknown) => {
            inertia.gets.push({ url, data });
        },
    },
}));

vi.mock('sonner', () => ({
    toast: {
        info: (message: string) => {
            inertia.toasts.push(message);
        },
    },
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const uuid = (n: number) =>
    `00000000-0000-4000-8000-${String(n).padStart(12, '0')}`;

const asset = (n: number) => ({
    id: uuid(n),
    asset_number: `SY-070-00000${n}-2026`,
    name: `Kursi ${n}`,
    name_note: null,
    category: '01 · Furnitur',
    room: '0102 · Aula',
    division: 'Liturgi',
    status: {
        name: 'Baik',
        dihitung_aset_aktif: true,
        wajib_diaudit: true,
        mengunci_transaksi: false,
    },
    is_on_loan: false,
    imported_without_photo: false,
    unit_type: 'benda_sendiri',
    book_value_accounting: '1000000.00',
    photo_url: null,
});

const page = (
    can: Record<string, boolean>,
    filters: Record<string, string> = {},
) => (
    <AssetsIndex
        {...({
            assets: {
                data: [asset(1), asset(2), asset(3)],
                current_page: 1,
                last_page: 1,
                total: 3,
                from: 1,
                to: 3,
                prev_url: null,
                next_url: null,
            },
            filters,
            options: {
                categories: [],
                rooms: [],
                divisions: [],
                statuses: [],
            },
            has_any_asset: true,
            draft_count: null,
            can: {
                create: false,
                print_sticker: false,
                move_bulk: false,
                ...can,
            },
        } as unknown as ComponentProps<typeof AssetsIndex>)}
    />
);

const selectRow = (n: number) =>
    fireEvent.click(
        screen.getAllByLabelText(
            `asset_list.select_row {"number":"SY-070-00000${n}-2026"}`,
        )[0],
    );

const openFilters = () =>
    fireEvent.click(
        screen.getByRole('button', { name: 'asset_list.filters.title' }),
    );

beforeEach(() => {
    inertia.gets.length = 0;
    inertia.toasts.length = 0;
    clearAllMoveCarts();
    window.sessionStorage.clear();
});

describe('Daftar Aset: Pindahkan Massal (SCR-C01 move_bulk)', () => {
    it('renders neither checkboxes nor the action bar without any bulk capability', () => {
        render(page({}));

        expect(
            screen.queryAllByLabelText(/asset_list.select_row/),
        ).toHaveLength(0);
        expect(
            screen.queryByRole('button', { name: 'asset_list.move_bulk' }),
        ).not.toBeInTheDocument();
    });

    it('lets a move-only role select rows and shows only the move button', () => {
        render(page({ move_bulk: true }));

        selectRow(1);

        expect(
            screen.getByRole('button', { name: 'asset_list.move_bulk' }),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('link', { name: 'asset_list.print_sticker' }),
        ).not.toBeInTheDocument();
    });

    it('does not render the move button for a sticker-only role', () => {
        render(page({ print_sticker: true }));

        selectRow(1);

        expect(
            screen.getByRole('link', { name: 'asset_list.print_sticker' }),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: 'asset_list.move_bulk' }),
        ).not.toBeInTheDocument();
    });

    it('adds the selection to the cart and opens the bulk screen with every cart id', () => {
        window.sessionStorage.setItem(
            'inventaris.move-cart.v1:sy:7',
            JSON.stringify({ v: 1, ids: [uuid(9)] }),
        );
        render(page({ move_bulk: true, print_sticker: true }));

        selectRow(1);
        selectRow(2);
        fireEvent.click(
            screen.getByRole('button', { name: 'asset_list.move_bulk' }),
        );

        expect(inertia.gets).toEqual([
            {
                url: '/movements/bulk',
                data: { ids: [uuid(9), uuid(1), uuid(2)] },
            },
        ]);
        expect(
            JSON.parse(
                window.sessionStorage.getItem('inventaris.move-cart.v1:sy:7') ??
                    '',
            ).ids,
        ).toEqual([uuid(9), uuid(1), uuid(2)]);
        expect(inertia.toasts).toEqual([]);
    });

    it('tells how many assets did not fit when the cart is nearly full', () => {
        const filled = Array.from({ length: 99 }, (_, index) =>
            uuid(100 + index),
        );
        window.sessionStorage.setItem(
            'inventaris.move-cart.v1:sy:7',
            JSON.stringify({ v: 1, ids: filled }),
        );
        render(page({ move_bulk: true }));

        selectRow(1);
        selectRow(2);
        selectRow(3);
        fireEvent.click(
            screen.getByRole('button', { name: 'asset_list.move_bulk' }),
        );

        expect(inertia.toasts).toEqual([
            'asset_list.move_bulk_overflow {"count":2,"max":100}',
        ]);
        expect((inertia.gets[0].data as { ids: string[] }).ids).toHaveLength(
            100,
        );
    });
});

describe('Daftar Aset: filter kondisi peminjaman terlambat (5.4b)', () => {
    it('menawarkan Sedang Dipinjamkan - Terlambat dan mengirimnya sebagai on_loan_overdue', () => {
        render(page({}));
        openFilters();

        const select = screen.getByLabelText(
            'asset_list.filters.condition',
        ) as HTMLSelectElement;

        expect(
            Array.from(select.options).map((option) => option.value),
        ).toEqual([
            '',
            'on_loan',
            'on_loan_overdue',
            'imported_without_photo',
            'grant_in_process',
        ]);
        expect(
            screen.getByRole('option', {
                name: 'condition_chip.on_loan_overdue',
            }),
        ).toBeInTheDocument();

        fireEvent.change(select, { target: { value: 'on_loan_overdue' } });

        expect(inertia.gets.at(-1)?.data).toMatchObject({
            condition: 'on_loan_overdue',
        });
    });
});

describe('Daftar Aset: filter kondisi Dalam Proses Hibah (5.6a)', () => {
    it('menawarkan Dalam Proses Hibah Antar Tenant dan mengirimnya sebagai grant_in_process', () => {
        render(page({}));
        openFilters();

        expect(
            screen.getByRole('option', {
                name: 'condition_chip.grant_in_process',
            }),
        ).toBeInTheDocument();

        fireEvent.change(
            screen.getByLabelText('asset_list.filters.condition'),
            {
                target: { value: 'grant_in_process' },
            },
        );

        expect(inertia.gets.at(-1)?.data).toMatchObject({
            condition: 'grant_in_process',
        });
    });
});

describe('Daftar Aset: pencarian dan bilah aksi satu baris (issue #192 R3, R5)', () => {
    it('P1 kolom pencarian dan tombol Filter dalam SATU baris; tombol cari = ikon di dalam kolom', () => {
        render(page({}));

        const search = screen.getByRole('searchbox', {
            name: 'asset_list.search_label',
        });
        const submit = screen.getByRole('button', {
            name: 'search_field.submit',
        });
        const filter = screen.getByRole('button', {
            name: 'asset_list.filters.title',
        });
        const row = filter.parentElement as HTMLElement;

        expect(row.contains(search)).toBe(true);
        expect(row.contains(submit)).toBe(true);
        expect(row.classList).toContain('flex');
        expect(row.classList).not.toContain('flex-wrap');
        // Tombol cari di dalam pembungkus kolom, bukan saudara kolom.
        expect(search.closest('form')?.contains(submit)).toBe(true);
        expect(filter.closest('form')).toBeNull();
        expect(submit.textContent).toBe('');
    });

    it('P2 Enter dan tombol ikon sama-sama mengirim q ke server', () => {
        render(page({}));
        const search = screen.getByRole('searchbox');

        fireEvent.change(search, { target: { value: ' kursi ' } });
        fireEvent.click(
            screen.getByRole('button', { name: 'search_field.submit' }),
        );
        expect(inertia.gets.at(-1)?.data).toMatchObject({ q: 'kursi' });

        fireEvent.change(search, { target: { value: 'meja' } });
        fireEvent.submit(search.closest('form') as HTMLElement);
        expect(inertia.gets.at(-1)?.data).toMatchObject({ q: 'meja' });
    });

    it('P3 panel filter tertutup bawaannya, terbuka lewat tombol Filter (aria-expanded)', () => {
        render(page({}));
        const filter = screen.getByRole('button', {
            name: 'asset_list.filters.title',
        });
        const panel = document.getElementById(
            'asset-filter-panel',
        ) as HTMLElement;

        expect(filter).toHaveAttribute('aria-expanded', 'false');
        expect(panel).toHaveAttribute('hidden');

        fireEvent.click(filter);
        expect(filter).toHaveAttribute('aria-expanded', 'true');
        expect(panel).not.toHaveAttribute('hidden');
    });

    it('P4 bilah aksi pilihan: satu baris, tiga ikon 44px dengan nama aksesibel, jumlah terpilih berupa teks', () => {
        render(page({ move_bulk: true, print_sticker: true }));

        selectRow(1);
        selectRow(2);

        const bar = document.querySelector(
            '[data-slot="selection-bar"]',
        ) as HTMLElement;
        const sticker = screen.getByRole('link', {
            name: 'asset_list.print_sticker',
        });
        const move = screen.getByRole('button', {
            name: 'asset_list.move_bulk',
        });
        const clear = screen.getByRole('button', {
            name: 'asset_list.clear_selection',
        });

        expect(bar.classList).toContain('flex-nowrap');
        expect(bar.classList).not.toContain('flex-wrap');
        expect(bar).toHaveTextContent('asset_list.selected_count');
        for (const control of [move, clear]) {
            expect(control.classList).toContain('size-11');
            expect(control.textContent).toBe('');
            expect(control).toHaveAttribute('title');
        }
        expect(sticker.classList).toContain('size-11');

        fireEvent.click(clear);
        expect(
            document.querySelector('[data-slot="selection-bar"]'),
        ).toBeNull();
    });
});

describe('Daftar Aset: penanda filter aktif dan wilayah status (issue #192)', () => {
    const filterButton = (name: string) => screen.getByRole('button', { name });
    const panel = () =>
        document.getElementById('asset-filter-panel') as HTMLElement;

    it('F1 label tombol Filter menghitung filter sungguhan saja (bukan sort, dir, page, q), dan sama saat panel terbuka maupun tertutup', () => {
        render(
            page(
                {},
                {
                    category: 'c1',
                    status: 's1',
                    sort: 'name',
                    dir: 'asc',
                    page: '2',
                    q: 'kursi',
                },
            ),
        );
        const label = 'asset_list.filters.title_active {"count":2}';

        // Terbuka otomatis karena ada filter.
        expect(filterButton(label)).toHaveAttribute('aria-expanded', 'true');

        fireEvent.click(filterButton(label));
        expect(filterButton(label)).toHaveAttribute('aria-expanded', 'false');
        expect(panel()).toHaveAttribute('hidden');
    });

    it('F2 mencari saja (q) tidak membuka panel dan tidak memberi penanda jumlah', () => {
        render(page({}, { q: 'kursi', sort: 'name' }));

        const filter = filterButton('asset_list.filters.title');

        expect(filter).toHaveAttribute('aria-expanded', 'false');
        expect(panel()).toHaveAttribute('hidden');
        expect(screen.getByRole('searchbox')).toHaveValue('kursi');
    });

    it('F3 Atur Ulang mengosongkan q dan filter, lalu panel kembali ke keadaan bawaan (tutup)', () => {
        const { rerender } = render(page({}, { category: 'c1', q: 'kursi' }));
        const label = 'asset_list.filters.title_active {"count":1}';

        // Pilihan eksplisit pengguna: tutup lalu buka lagi (true, bukan bawaan).
        fireEvent.click(filterButton(label));
        fireEvent.click(filterButton(label));
        expect(panel()).not.toHaveAttribute('hidden');

        fireEvent.click(
            screen.getByRole('button', { name: 'asset_list.filters.reset' }),
        );
        expect(inertia.gets.at(-1)?.data).toEqual({});
        expect(screen.getByRole('searchbox')).toHaveValue('');

        // Server membalas tanpa filter apa pun.
        rerender(page({}, {}));
        expect(panel()).toHaveAttribute('hidden');
        expect(filterButton('asset_list.filters.title')).toHaveAttribute(
            'aria-expanded',
            'false',
        );
    });

    it('F4 jumlah terpilih diumumkan lewat wilayah role=status yang SELALU terpasang, bukan lewat bilah yang muncul', () => {
        render(page({ move_bulk: true }));

        const announcer = document.querySelector(
            '[data-slot="selection-announcer"]',
        ) as HTMLElement;

        expect(announcer).toHaveAttribute('role', 'status');
        expect(announcer.textContent).toBe('');

        selectRow(1);
        selectRow(2);

        // Elemen yang sama (tidak dipasang ulang) kini berisi jumlah terpilih.
        expect(
            document.querySelector('[data-slot="selection-announcer"]'),
        ).toBe(announcer);
        expect(announcer).toHaveTextContent(
            'asset_list.selected_count {"count":2}',
        );
        expect(
            document
                .querySelector('[data-slot="selection-bar"]')
                ?.getAttribute('role'),
        ).toBeNull();
    });

    it('F5 paginasi memakai nama landmark bawaan, dan tombol catatan bernama pendek (isi popover tetap kalimat penuh)', () => {
        render(page({}));

        expect(
            screen.getByRole('navigation', { name: 'pagination.label' }),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: 'asset_list.value_note_label' }),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: 'asset_list.value_note' }),
        ).toBeNull();
    });
});
