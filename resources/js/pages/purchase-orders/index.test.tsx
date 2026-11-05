import { cleanup, render, screen, within } from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { PurchaseOrderRow } from '@/components/purchase-orders/po-table';
import { resetSkeletonRows } from '@/lib/list-skeleton-rows';
import { resetDeferred, setDeferredPage } from '@/tests/inertia-deferred';
import PurchaseOrdersIndex from './index';

const inertia = vi.hoisted(() => ({
    gets: [] as { url: string; data: unknown }[],
}));

vi.mock('@inertiajs/react', async () => ({
    Head: () => null,
    Link: ({
        href,
        children,
        ...rest
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...rest}>
            {children}
        </a>
    ),
    Deferred: (await import('@/tests/inertia-deferred')).Deferred,
    router: {
        get: (url: string, data: unknown) => inertia.gets.push({ url, data }),
        reload: (await import('@/tests/inertia-deferred')).reload,
    },
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const row = (overrides: Partial<PurchaseOrderRow> = {}): PurchaseOrderRow => ({
    id: 'po1',
    po_number: 'SY/PO/R/0001/2026',
    po_type: 'rutin',
    status: 'draft',
    mitra_name: 'CV Teknik Jaya',
    subject: 'Perawatan AC' as string | null,
    asset_count: 3,
    total_value: '4500001.51',
    number_year: 2026,
    ...overrides,
});

const page = (
    props: {
        rows?: PurchaseOrderRow[];
        pending?: boolean;
        canCreate?: boolean;
        filters?: Record<string, string>;
        total?: number;
    } = {},
) => {
    const rows = props.rows ?? [row()];
    const pageProps = {
        ...(props.pending
            ? {}
            : {
                  purchase_orders: {
                      data: rows,
                      current_page: 1,
                      last_page: 1,
                      total: props.total ?? rows.length,
                      from: rows.length > 0 ? 1 : null,
                      to: rows.length > 0 ? rows.length : null,
                      prev_url: null,
                      next_url: null,
                  },
              }),
        filters: props.filters ?? {},
        year_options: [2026, 2025],
        can: { create: props.canCreate ?? false },
    };

    setDeferredPage(pageProps);

    return (
        <PurchaseOrdersIndex
            {...(pageProps as unknown as ComponentProps<
                typeof PurchaseOrdersIndex
            >)}
        />
    );
};

beforeEach(() => {
    resetDeferred();
    resetSkeletonRows();
    inertia.gets.length = 0;
});

afterEach(() => {
    cleanup();
});

describe('Daftar PO (SCR-G03, 6.5b, V6)', () => {
    it('kerangka saat memuat, lalu nilai persis dari string server dan status berupa teks biasa', () => {
        const { unmount } = render(page({ pending: true }));

        expect(screen.getByTestId('list-skeleton')).toBeInTheDocument();
        expect(screen.queryByRole('table')).not.toBeInTheDocument();
        unmount();

        render(page());

        const table = screen.getByRole('table');
        // Nilai string tanpa pembulatan float: 4500001.51 -> "Rp 4.500.001,51".
        expect(within(table).getByText('Rp 4.500.001,51')).toBeInTheDocument();
        expect(
            within(table).getByText('purchase_order.status.draft'),
        ).toBeInTheDocument();
        expect(
            within(table).getByText('purchase_order.type.rutin'),
        ).toBeInTheDocument();
        // Status teks biasa (DA-3): tidak ada elemen badge.
        expect(document.querySelector('[data-slot="badge"]')).toBeNull();
        expect(
            within(table).getByRole('link', {
                name: 'purchase_order.list.open_label {"number":"SY/PO/R/0001/2026"}',
            }),
        ).toHaveAttribute('href', '/purchase-orders/po1');
    });

    it('nilai besar tetap persis (string, tanpa Number): batas decimal(18,2)', () => {
        render(
            page({
                rows: [
                    row({
                        id: 'po9',
                        po_number: 'SY/PO/R/0009/2026',
                        total_value: '9999899999999900.01',
                    }),
                ],
            }),
        );

        expect(
            within(screen.getByRole('table')).getByText(
                'Rp 9.999.899.999.999.900,01',
            ),
        ).toBeInTheDocument();
    });

    it('keadaan kosong "belum ada PO": teks berbeda menurut wewenang membuat', () => {
        const { unmount } = render(page({ rows: [], canCreate: true }));
        expect(
            screen.getByText('purchase_order.list.empty.none_body_can'),
        ).toBeInTheDocument();
        unmount();

        render(page({ rows: [], canCreate: false }));
        expect(
            screen.getByText('purchase_order.list.empty.none_body'),
        ).toBeInTheDocument();
        expect(
            screen.queryByText('purchase_order.list.empty.none_body_can'),
        ).not.toBeInTheDocument();
    });

    it('tombol Buat PO Rutin dan Insidental hanya bila can.create, menuju rute formulir', () => {
        const { unmount } = render(page({ canCreate: true }));

        expect(
            screen.getByRole('link', {
                name: 'purchase_order.list.create_routine',
            }),
        ).toHaveAttribute('href', '/purchase-orders/create/rutin');
        expect(
            screen.getByRole('link', {
                name: 'purchase_order.list.create_incidental',
            }),
        ).toHaveAttribute('href', '/purchase-orders/create/insidental');
        unmount();

        render(page({ canCreate: false }));

        expect(
            screen.queryByRole('link', {
                name: 'purchase_order.list.create_routine',
            }),
        ).not.toBeInTheDocument();
        expect(
            screen.queryByRole('link', {
                name: 'purchase_order.list.create_incidental',
            }),
        ).not.toBeInTheDocument();
    });

    it('keadaan kosong hasil filter: Atur Ulang mengosongkan filter', () => {
        render(page({ rows: [], filters: { status: 'terbit' } }));

        expect(
            screen.getByText('purchase_order.list.empty.filtered_title'),
        ).toBeInTheDocument();

        screen
            .getAllByRole('button', {
                name: 'purchase_order.list.filters.reset',
            })
            .forEach((button) => button.click());

        expect(inertia.gets.at(-1)?.data).toEqual({});
    });

    it('memilih filter status mengirimnya lewat query string', () => {
        render(page());

        const select = screen.getByLabelText(
            'purchase_order.list.filters.status',
        ) as HTMLSelectElement;
        select.value = 'terbit';
        select.dispatchEvent(new Event('change', { bubbles: true }));

        expect(inertia.gets.at(-1)?.data).toMatchObject({ status: 'terbit' });
    });
});

describe('Perihal di Daftar PO (6.6c, V29)', () => {
    it('Perihal tampil sebagai teks sekunder di baris; PO lama (null) tanpa teks tambahan', () => {
        render(
            page({
                rows: [
                    row({ id: 'p1', subject: 'Perawatan AC' }),
                    row({
                        id: 'p2',
                        po_number: 'SY/PO/R/0002/2026',
                        subject: null,
                    }),
                ],
            }),
        );

        // Satu di tabel, satu di kartu ponsel (keduanya dirender; CSS memilih).
        expect(screen.getAllByText('Perawatan AC')).toHaveLength(2);
        expect(screen.queryByText('null')).not.toBeInTheDocument();
    });
});
