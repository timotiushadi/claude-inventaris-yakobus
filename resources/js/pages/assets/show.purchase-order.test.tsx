import { render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
import AssetsShow from './show';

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

vi.mock('@/components/assets/asset-status-change-trigger', () => ({
    AssetStatusChangeTrigger: () => null,
}));
vi.mock('@/components/assets/asset-transfer-trigger', () => ({
    AssetTransferTrigger: () => null,
}));
vi.mock('@/components/assets/asset-loan-trigger', () => ({
    AssetLoanTrigger: () => null,
}));

const asset = {
    id: 'a1',
    asset_number: 'SY-0102-001',
    name: 'Kursi Lipat',
    name_note: null,
    location_id: 'loc-1',
    brand: null,
    model_type: null,
    serial_number: null,
    category: '01 · Furnitur',
    main_location: null,
    room: 'Aula',
    division: 'Liturgi',
    unit_type: 'benda_sendiri',
    status: {
        name: 'Baik',
        dihitung_aset_aktif: true,
        wajib_diaudit: true,
        mengunci_transaksi: false,
    },
    is_on_loan: false,
    in_active_purchase_order: false,
    imported_without_photo: false,
    photo_url: null,
    photos: [],
    acquired: null,
    acquisition_source: 'pembelian',
    invoice_number: null,
    has_invoice: false,
    purchase_date: null,
    purchase_price: null,
    other_costs: null,
    acquisition_value: null,
    book_value_accounting: null,
    book_value_tax: null,
    useful_life_years: null,
    tax_group: null,
    custom_fields: [],
    created_at: null,
};

const renderShow = (
    extra: {
        inPo?: boolean;
        activePo?: { id: string; po_number: string } | null;
        grantBlockedReason?: string | null;
        canGrant?: boolean;
    } = {},
) =>
    render(
        <AssetsShow
            asset={{ ...asset, in_active_purchase_order: extra.inPo ?? false }}
            status_history={[]}
            tabs={['summary']}
            changeable_statuses={[]}
            change_status_blocked_reason={null}
            child_items_a={[]}
            child_item_settlements={[]}
            child_items_locked_reason={null}
            child_items_b={[]}
            child_item_status_history={[]}
            piece_count={{
                unit_type: 'benda_sendiri',
                counted_parent: true,
                pieces: 1,
            }}
            child_item_b_options={null}
            move_blocked_reason={null}
            transfer_options={null}
            transfers={[]}
            current_loan={null}
            lend_blocked_reason={null}
            loan_options={null}
            loans={[]}
            active_purchase_order={extra.activePo ?? null}
            grant_blocked_reason={extra.grantBlockedReason ?? null}
            can={{
                change_status: false,
                manage_child_items: false,
                print_sticker: false,
                edit: false,
                move: false,
                lend: false,
                return_loan: false,
                grant: extra.canGrant ?? false,
            }}
        />,
    );

describe('Detail Aset: Dalam PO Aktif (6.5b, V4)', () => {
    it('chip di baris chip, panel dan tautan Detail PO bagi pemegang maintenance.view', () => {
        renderShow({
            inPo: true,
            activePo: { id: 'po1', po_number: 'SY/PO/R/0001/2026' },
        });

        expect(
            document.querySelector(
                '[data-condition="in_active_purchase_order"]',
            ),
        ).not.toBeNull();
        const panel = screen.getByRole('region', {
            name: 'purchase_order.asset_panel.title',
        });
        expect(panel).toHaveTextContent('SY/PO/R/0001/2026');
        expect(
            screen.getByRole('link', {
                name: 'purchase_order.asset_panel.open',
            }),
        ).toHaveAttribute('href', '/purchase-orders/po1');
    });

    it('Auditor: chip tanpa panel dan tanpa tautan (active_purchase_order null)', () => {
        renderShow({ inPo: true, activePo: null });

        expect(
            document.querySelector(
                '[data-condition="in_active_purchase_order"]',
            ),
        ).not.toBeNull();
        expect(
            screen.queryByRole('region', {
                name: 'purchase_order.asset_panel.title',
            }),
        ).not.toBeInTheDocument();
        expect(
            screen.queryByText('purchase_order.asset_panel.open'),
        ).not.toBeInTheDocument();
    });

    it('aset bebas: tanpa chip dan tanpa panel', () => {
        renderShow({});

        expect(
            document.querySelector(
                '[data-condition="in_active_purchase_order"]',
            ),
        ).toBeNull();
        expect(
            screen.queryByRole('region', {
                name: 'purchase_order.asset_panel.title',
            }),
        ).not.toBeInTheDocument();
    });

    it('Hibahkan nonaktif beralasan bila grant_blocked_reason (aria-disabled, alasan terhubung, tanpa tautan)', () => {
        renderShow({
            canGrant: true,
            grantBlockedReason: 'Aset sedang dalam PO aktif.',
        });

        const button = screen.getByRole('button', {
            name: 'asset_detail.grant.trigger',
        });
        expect(button).toHaveAttribute('aria-disabled', 'true');
        expect(button).not.toBeDisabled();
        const reasonId = button.getAttribute('aria-describedby');
        expect(reasonId).toBeTruthy();
        expect(document.getElementById(reasonId as string)).toHaveTextContent(
            'Aset sedang dalam PO aktif.',
        );
        expect(
            screen.queryByRole('link', { name: 'asset_detail.grant.trigger' }),
        ).not.toBeInTheDocument();
    });

    it('Hibahkan tetap tautan ke SCR-F08 bila tak terhalang', () => {
        renderShow({ canGrant: true });

        expect(
            screen.getByRole('link', { name: 'asset_detail.grant.trigger' }),
        ).toHaveAttribute('href', '/assets/a1/grants/create');
    });
});
