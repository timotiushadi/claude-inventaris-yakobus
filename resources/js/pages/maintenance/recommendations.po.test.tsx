import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { RecommendationTable } from '@/components/maintenance/recommendation-table';
import type { RecommendationRow } from '@/components/maintenance/recommendation-table';
import { resetSkeletonRows } from '@/lib/list-skeleton-rows';
import { resetDeferred, setDeferredPage } from '@/tests/inertia-deferred';
import MaintenanceRecommendations from './recommendations';

// Pilih-banyak "Buat PO Rutin" di Rekomendasi (6.5b, V12).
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
        get: vi.fn(),
        reload: (await import('@/tests/inertia-deferred')).reload,
    },
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const row = (
    id: string,
    inPo = false,
    overrides: Partial<RecommendationRow> = {},
): RecommendationRow => ({
    asset: {
        id,
        asset_number: `SY-0102-${id}`,
        name: `Aset ${id}`,
        in_active_purchase_order: inPo,
    },
    room_label: '010-01 · Sakristi',
    last_maintained_at: '2026-04-30',
    next_due_at: '2026-10-31',
    due_state: 'upcoming',
    days_remaining: 16,
    days_overdue: null,
    ...overrides,
});

const part = (rows: RecommendationRow[]) => ({
    data: rows,
    current_page: 1,
    last_page: 1,
    total: rows.length,
    from: rows.length > 0 ? 1 : null,
    to: rows.length > 0 ? rows.length : null,
    prev_url: null,
    next_url: null,
});

const show = (month: RecommendationRow[], createPo = true) => {
    const pageProps = {
        due_this_month: part(month),
        overdue: part([]),
        can: { view_asset: true, create_po: createPo },
    };
    setDeferredPage(pageProps, []);

    return (
        <MaintenanceRecommendations
            {...(pageProps as unknown as ComponentProps<
                typeof MaintenanceRecommendations
            >)}
        />
    );
};

/** Tabel desktop dan kartu ponsel sama-sama ada di DOM: kotak centang pertama = versi tabel. */
const boxesFor = (number: string) =>
    screen.getAllByRole('checkbox', {
        name: `maintenance_recommendation.select_row {"number":"${number}"}`,
    });

const createLink = () =>
    screen.queryByRole('link', {
        name: 'maintenance_recommendation.create_po',
    });

beforeEach(() => {
    resetDeferred();
    resetSkeletonRows();
});

afterEach(() => {
    cleanup();
});

describe('Pilih-banyak Buat PO Rutin (SCR-G01, 6.5b, V12)', () => {
    it('tanpa can.create_po tidak ada kotak centang maupun bar aksi', () => {
        render(show([row('001')], false));

        expect(screen.queryAllByRole('checkbox')).toHaveLength(0);
        expect(
            screen.queryByText('maintenance_recommendation.create_po'),
        ).not.toBeInTheDocument();
    });

    it('Buat PO Rutin nonaktif sampai ada pilihan; sesudahnya tautan dengan ids[] terpilih', () => {
        render(show([row('001'), row('002')]));

        expect(
            screen.getByRole('button', {
                name: 'maintenance_recommendation.create_po',
            }),
        ).toHaveAttribute('aria-disabled', 'true');
        expect(createLink()).not.toBeInTheDocument();

        fireEvent.click(boxesFor('SY-0102-001')[0]);
        fireEvent.click(boxesFor('SY-0102-002')[0]);

        const url = new URL(
            createLink()?.getAttribute('href') as string,
            'http://x',
        );
        expect(url.pathname).toBe('/purchase-orders/create/rutin');
        expect(url.searchParams.getAll('ids[]')).toEqual(['001', '002']);
        expect(
            screen.getByText(
                'maintenance_recommendation.selected_count {"count":2,"max":100}',
            ),
        ).toBeInTheDocument();

        // Mencentang ulang membuang dari pilihan.
        fireEvent.click(boxesFor('SY-0102-001')[0]);
        expect(
            new URL(
                createLink()?.getAttribute('href') as string,
                'http://x',
            ).searchParams.getAll('ids[]'),
        ).toEqual(['002']);
    });

    it('aset dalam PO aktif: aria-disabled beralasan, chip kompak, dan tidak ikut terpilih', () => {
        render(show([row('001', true), row('002')]));

        const box = boxesFor('SY-0102-001')[0];
        expect(box).toHaveAttribute('aria-disabled', 'true');
        const reasonId = box.getAttribute('aria-describedby');
        expect(reasonId).toBeTruthy();
        expect(document.getElementById(reasonId as string)).toHaveTextContent(
            'maintenance_recommendation.in_po_reason',
        );
        expect(
            document.querySelectorAll(
                '[data-condition="in_active_purchase_order"]',
            ).length,
        ).toBeGreaterThan(0);

        fireEvent.click(box);

        expect(createLink()).not.toBeInTheDocument();
        // Aset bebas tidak terpengaruh.
        expect(boxesFor('SY-0102-002')[0]).not.toHaveAttribute('aria-disabled');
    });

    it('pilihan hanya berlaku untuk baris yang sedang dimuat (tanpa keranjang lintas halaman)', () => {
        const { rerender } = render(show([row('001')]));

        fireEvent.click(boxesFor('SY-0102-001')[0]);
        expect(createLink()).toBeInTheDocument();

        // Halaman lain: baris 001 tidak lagi dimuat, jadi pilihannya gugur.
        rerender(show([row('009')]));

        expect(createLink()).not.toBeInTheDocument();
        expect(
            screen.getByRole('button', {
                name: 'maintenance_recommendation.create_po',
            }),
        ).toHaveAttribute('aria-disabled', 'true');
    });

    it('batas pilihan tercapai: baris yang belum dipilih nonaktif beralasan, yang sudah dipilih tetap bisa dilepas', () => {
        const onToggle = vi.fn();
        render(
            <RecommendationTable
                rows={[row('001'), row('002')]}
                canViewAsset
                caption="uji"
                selection={{
                    enabled: true,
                    selected: new Set(['001']),
                    atLimit: true,
                    maxItems: 100,
                    onToggle,
                }}
            />,
        );

        const free = boxesFor('SY-0102-002')[0];
        expect(free).toHaveAttribute('aria-disabled', 'true');
        expect(
            document.getElementById(
                free.getAttribute('aria-describedby') as string,
            ),
        ).toHaveTextContent(
            'maintenance_recommendation.max_selected {"max":100}',
        );
        fireEvent.click(free);
        expect(onToggle).not.toHaveBeenCalled();

        const chosen = boxesFor('SY-0102-001')[0];
        expect(chosen).not.toHaveAttribute('aria-disabled');
        fireEvent.click(chosen);
        expect(onToggle).toHaveBeenCalledWith('001');
    });
});
