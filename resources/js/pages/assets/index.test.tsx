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
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => <a href={typeof href === 'string' ? href : href.url}>{children}</a>,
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

const page = (can: Record<string, boolean>) => (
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
            filters: {},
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
            screen.queryByText('asset_list.move_bulk'),
        ).not.toBeInTheDocument();
    });

    it('lets a move-only role select rows and shows only the move button', () => {
        render(page({ move_bulk: true }));

        selectRow(1);

        expect(screen.getByText('asset_list.move_bulk')).toBeInTheDocument();
        expect(
            screen.queryByText('asset_list.print_sticker'),
        ).not.toBeInTheDocument();
    });

    it('does not render the move button for a sticker-only role', () => {
        render(page({ print_sticker: true }));

        selectRow(1);

        expect(
            screen.getByText('asset_list.print_sticker'),
        ).toBeInTheDocument();
        expect(
            screen.queryByText('asset_list.move_bulk'),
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
        fireEvent.click(screen.getByText('asset_list.move_bulk'));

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
        fireEvent.click(screen.getByText('asset_list.move_bulk'));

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
