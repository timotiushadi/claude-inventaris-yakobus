import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import PurchaseOrdersShow from './show';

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

const order = (status = 'draft') => ({
    id: 'po1',
    po_number: 'SY/PO/R/0001/2026',
    po_type: 'rutin',
    status,
    revision: 1,
    mitra: { name: 'CV Teknik Jaya' },
    problem_description: null,
    note: null,
    has_offer: false,
    total_value: '4500001.51',
    created_at: '2026-10-15T03:00:00+00:00',
});

const items = [
    {
        asset: {
            id: 'a1',
            asset_number: 'SY-0102-001',
            name: 'Genset',
            room: '010-01 · Sakristi',
        },
        unit_price: '1500000.50',
        quantity: 3,
        total_price: '4500001.50',
        note: null,
    },
];

const ALL_TABS = [
    'assets',
    'work_sessions',
    'status_proposals',
    'documents',
    'payments',
];

const renderShow = (
    extra: {
        status?: string;
        tabs?: string[];
        reason?: string | null;
        viewAsset?: boolean;
    } = {},
) =>
    render(
        <PurchaseOrdersShow
            purchase_order={order(extra.status)}
            items={items}
            tabs={extra.tabs ?? ALL_TABS.slice(0, 4)}
            can={{
                update_draft:
                    extra.reason === undefined || extra.reason === null,
                view_asset: extra.viewAsset ?? true,
            }}
            update_draft_blocked_reason={extra.reason ?? null}
        />,
    );

afterEach(() => {
    cleanup();
});

describe('Detail PO (SCR-G06, 6.5b, V11)', () => {
    it('lima tab bagi pemegang po.payment.view, empat tab bila tidak', () => {
        const { unmount } = renderShow({ tabs: ALL_TABS });
        expect(screen.getAllByRole('tab')).toHaveLength(5);
        unmount();

        renderShow({});
        expect(screen.getAllByRole('tab')).toHaveLength(4);
        expect(
            screen.queryByRole('tab', {
                name: 'purchase_order.detail.tabs.payments',
            }),
        ).not.toBeInTheDocument();
    });

    it('Daftar Aset berisi dengan nilai string server; tautan aset hanya bila can.view_asset', () => {
        const { unmount } = renderShow({});
        expect(screen.getAllByText('Rp 4.500.001,50').length).toBeGreaterThan(
            0,
        );
        expect(screen.getAllByText('Rp 4.500.001,51').length).toBeGreaterThan(
            0,
        );
        expect(
            screen.getAllByRole('link', { name: 'SY-0102-001' })[0],
        ).toHaveAttribute('href', '/assets/a1');
        unmount();

        renderShow({ viewAsset: false });
        expect(
            screen.queryByRole('link', { name: 'SY-0102-001' }),
        ).not.toBeInTheDocument();
        expect(screen.getAllByText('SY-0102-001').length).toBeGreaterThan(0);
    });

    it('PO bukan Draft: Ubah Draft nonaktif beralasan (aria-disabled, alasan terhubung)', () => {
        renderShow({ status: 'terbit', reason: 'PO ini bukan lagi Draft.' });

        const button = screen.getByRole('button', {
            name: 'purchase_order.detail.edit_draft',
        });
        expect(button).toHaveAttribute('aria-disabled', 'true');
        const reasonId = button.getAttribute('aria-describedby');
        expect(reasonId).toBeTruthy();
        expect(document.getElementById(reasonId as string)).toHaveTextContent(
            'PO ini bukan lagi Draft.',
        );
    });

    it('Draft berwenang: Ubah Draft menjadi tautan aktif ke formulir ubah, tanpa tombol nonaktif', () => {
        renderShow({});

        expect(
            screen.getByRole('link', {
                name: 'purchase_order.detail.edit_draft',
            }),
        ).toHaveAttribute('href', '/purchase-orders/po1/edit');
        expect(
            screen.queryByRole('button', {
                name: 'purchase_order.detail.edit_draft',
            }),
        ).not.toBeInTheDocument();
    });

    it('tombol tahap 6.6 (Cetak, Unggah ber-TTD, Batalkan) tidak ada di DOM', () => {
        renderShow({ status: 'terbit', reason: 'x', tabs: ALL_TABS });

        expect(screen.queryByText(/cetak/i)).not.toBeInTheDocument();
        expect(screen.queryByText(/unggah/i)).not.toBeInTheDocument();
        expect(screen.queryByText(/batalkan/i)).not.toBeInTheDocument();
        // Hanya tombol tab dan satu tombol Ubah Draft yang nonaktif.
        const names = screen.getAllByRole('button').map((b) => b.textContent);
        expect(
            names.filter((n) => n?.includes('detail.edit_draft')),
        ).toHaveLength(1);
    });

    it('tab lain menampilkan placeholder; Dokumen menandai berkas penawaran tanpa unduh', () => {
        renderShow({ tabs: ALL_TABS });

        fireEvent.click(
            screen.getByRole('tab', {
                name: 'purchase_order.detail.tabs.work_sessions',
            }),
        );
        expect(
            screen.getByText('purchase_order.detail.placeholder.work_sessions'),
        ).toBeInTheDocument();

        fireEvent.click(
            screen.getByRole('tab', {
                name: 'purchase_order.detail.tabs.documents',
            }),
        );
        expect(
            screen.getByText('purchase_order.detail.documents.offer_none'),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('link', { name: /unduh|download/i }),
        ).not.toBeInTheDocument();
    });

    it('panel penegas netral DA-10 tampil', () => {
        renderShow({});

        expect(screen.getByRole('note').textContent).toBe(
            'purchase_order.detail.status_note',
        );
    });
});
