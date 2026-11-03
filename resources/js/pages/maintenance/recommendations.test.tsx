import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { RecommendationRow } from '@/components/maintenance/recommendation-table';
import { resetSkeletonRows } from '@/lib/list-skeleton-rows';
import {
    deferredReloads,
    resetDeferred,
    setDeferredPage,
} from '@/tests/inertia-deferred';
import MaintenanceRecommendations from './recommendations';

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
    // Tiruan bersama yang meniru keputusan `<Deferred>` asli (G-191).
    Deferred: (await import('@/tests/inertia-deferred')).Deferred,
    router: {
        get: vi.fn(),
        reload: (await import('@/tests/inertia-deferred')).reload,
    },
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const row = (
    overrides: Partial<RecommendationRow> = {},
): RecommendationRow => ({
    asset: {
        id: 'a1',
        asset_number: 'SY-0102-001',
        name: 'Genset',
        in_active_purchase_order: false,
    },
    room_label: '010-01 · Sakristi',
    last_maintained_at: '2026-04-30',
    next_due_at: '2026-10-31',
    due_state: 'upcoming',
    days_remaining: 16,
    days_overdue: null,
    ...overrides,
});

const part = (rows: RecommendationRow[], total = rows.length) => ({
    data: rows,
    current_page: 1,
    last_page: 2,
    total,
    from: rows.length > 0 ? 1 : null,
    to: rows.length > 0 ? rows.length : null,
    prev_url: null,
    next_url: '/maintenance/recommendations?month_page=2',
});

const page = (
    props: {
        month?: RecommendationRow[];
        overdue?: RecommendationRow[];
        viewAsset?: boolean;
        createPo?: boolean;
        pending?: boolean;
        rescued?: string[];
    } = {},
) => {
    const rescued = props.rescued ?? [];
    const pageProps = {
        ...(props.pending
            ? {}
            : {
                  ...(rescued.includes('due_this_month')
                      ? {}
                      : { due_this_month: part(props.month ?? [row()]) }),
                  ...(rescued.includes('overdue')
                      ? {}
                      : { overdue: part(props.overdue ?? []) }),
              }),
        can: {
            view_asset: props.viewAsset ?? true,
            create_po: props.createPo ?? false,
        },
    };

    setDeferredPage(pageProps, rescued);

    return (
        <MaintenanceRecommendations
            {...(pageProps as unknown as ComponentProps<
                typeof MaintenanceRecommendations
            >)}
        />
    );
};

beforeEach(() => {
    resetDeferred();
    resetSkeletonRows();
});

afterEach(() => {
    cleanup();
});

describe('Rekomendasi Pemeliharaan Rutin (SCR-G01)', () => {
    it('V1: kerangka dulu untuk kedua bagian, lalu masing-masing bagian dengan tabelnya', () => {
        const { unmount } = render(page({ pending: true }));

        expect(screen.getAllByTestId('list-skeleton')).toHaveLength(2);
        expect(screen.queryByRole('table')).not.toBeInTheDocument();
        unmount();

        render(
            page({
                overdue: [
                    row({
                        asset: {
                            id: 'a2',
                            asset_number: 'SY-0102-002',
                            name: 'Pompa',
                            in_active_purchase_order: false,
                        },
                        due_state: 'overdue',
                        days_remaining: null,
                        days_overdue: 4,
                        next_due_at: '2026-10-11',
                    }),
                ],
            }),
        );

        const tables = screen.getAllByRole('table');

        expect(tables).toHaveLength(2);
        expect(
            screen.getByRole('heading', {
                name: 'maintenance_recommendation.sections.month',
            }),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('heading', {
                name: 'maintenance_recommendation.sections.overdue',
            }),
        ).toBeInTheDocument();
        expect(within(tables[0]).getByText('SY-0102-001')).toBeInTheDocument();
        expect(
            within(tables[0]).getByText('010-01 · Sakristi'),
        ).toBeInTheDocument();
        expect(
            within(tables[0]).getByText('30 April 2026'),
        ).toBeInTheDocument();
        expect(
            within(tables[0]).getByText('31 Oktober 2026'),
        ).toBeInTheDocument();
        expect(within(tables[1]).getByText('SY-0102-002')).toBeInTheDocument();
        expect(
            within(tables[1]).getByText('child_item.marker.overdue {"days":4}'),
        ).toBeInTheDocument();
    });

    it('V1: bagian kosong menampilkan keadaan kosong sendiri dengan tautan ke Daftar Aset (K-8)', () => {
        render(page({ month: [], overdue: [] }));

        expect(
            screen.getByText('maintenance_recommendation.empty.month_title'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('maintenance_recommendation.empty.overdue_title'),
        ).toBeInTheDocument();
        expect(screen.queryByRole('table')).not.toBeInTheDocument();

        const links = screen.getAllByRole('link', {
            name: 'maintenance_recommendation.empty.assets_link',
        });

        expect(links).toHaveLength(2);
        expect(links[0]).toHaveAttribute('href', '/assets');
    });

    it('V1: galat satu bagian menampilkan Coba Lagi untuk bagian itu saja; bagian lain tetap tampil', () => {
        render(page({ rescued: ['overdue'] }));

        const alert = screen.getByRole('alert');

        expect(screen.getAllByRole('table')).toHaveLength(1);
        fireEvent.click(
            within(alert).getByRole('button', { name: 'deferred_list.retry' }),
        );

        expect(deferredReloads()).toEqual([{ only: ['overdue'] }]);
    });

    it('V3: tautan "Buka aset" menuju tab Riwayat Pemeliharaan dan hanya dirender bagi pemegang asset.view', () => {
        const { unmount } = render(page());
        const table = screen.getByRole('table', { hidden: true });
        const link = within(table).getByRole('link', {
            name: /maintenance_recommendation\.open_asset_label/,
        });

        expect(link).toHaveAttribute(
            'href',
            '/assets/a1?tab=maintenance_history',
        );
        unmount();

        render(page({ viewAsset: false }));

        expect(
            screen.queryAllByRole('link', {
                name: /maintenance_recommendation\.open_asset/,
            }),
        ).toHaveLength(0);
    });

    it('V6: tanpa can.create_po -- tidak ada checkbox, tidak ada tombol, tidak ada "Buat PO Rutin"', () => {
        render(
            page({
                overdue: [
                    row({
                        asset: {
                            id: 'a2',
                            asset_number: 'SY-0102-002',
                            name: 'Pompa',
                            in_active_purchase_order: false,
                        },
                    }),
                ],
            }),
        );

        expect(screen.queryAllByRole('checkbox')).toHaveLength(0);
        // Paginasi punya tombolnya sendiri; yang diperiksa adalah isi tabel dan kartu baris.
        for (const table of screen.getAllByRole('table')) {
            expect(within(table).queryAllByRole('button')).toHaveLength(0);
        }
        expect(
            screen.queryByText(/Buat PO|create_po/i),
        ).not.toBeInTheDocument();
        expect(screen.queryByText(/PO/)).not.toBeInTheDocument();
    });
});
