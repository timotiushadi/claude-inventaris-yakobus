import { render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
import type { GrantBlock, GrantConditions } from '@/components/grants/types';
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

const block = (overrides: Partial<GrantBlock> = {}): GrantBlock => ({
    status: 'diajukan',
    ba_status: 'draft',
    to_tenant_code: 'JP',
    transfer_id: 't1',
    href: '/grants/t1',
    ...overrides,
});

const renderShow = (
    extra: {
        grant?: GrantBlock | null;
        conditions?: GrantConditions;
        canGrant?: boolean;
    } = {},
) =>
    render(
        <AssetsShow
            asset={asset}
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
            conditions={extra.conditions}
            grant={extra.grant ?? null}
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

describe('Detail Aset: Hibah Antar Tenant (5.6a)', () => {
    it('tombol Hibahkan hanya bila can.grant dan menaut ke SCR-F08', () => {
        renderShow({ canGrant: true });

        expect(
            screen.getByRole('link', { name: 'asset_detail.grant.trigger' }),
        ).toHaveAttribute('href', '/assets/a1/grants/create');
    });

    it('tanpa can.grant tombol Hibahkan tidak ada di DOM', () => {
        renderShow({ canGrant: false });

        expect(
            screen.queryByText('asset_detail.grant.trigger'),
        ).not.toBeInTheDocument();
    });

    it('selama ada hibah berjalan tombol Hibahkan diganti panel hibah', () => {
        renderShow({
            canGrant: true,
            grant: block(),
            conditions: { grant_in_process: true, held: false },
        });

        expect(
            screen.queryByText('asset_detail.grant.trigger'),
        ).not.toBeInTheDocument();
        const panel = screen.getByRole('region', {
            name: 'asset_detail.grant.panel.title',
        });
        expect(panel).toHaveTextContent('transfer_ledger.status.diajukan');
        expect(panel).toHaveTextContent('JP');
        expect(panel).toHaveTextContent(
            'grant_document.preview.ba_status_value.draft',
        );
        expect(
            screen.getByRole('link', {
                name: 'asset_detail.grant.panel.open',
            }),
        ).toHaveAttribute('href', '/grants/t1');
    });

    it('tanpa tautan BA (bukan pemegang kapabilitas) panel tidak menyertakan tautan', () => {
        renderShow({
            grant: block({ transfer_id: null, href: null }),
            conditions: { grant_in_process: true, held: false },
        });

        expect(
            screen.getByRole('region', {
                name: 'asset_detail.grant.panel.title',
            }),
        ).toBeInTheDocument();
        expect(
            screen.queryByText('asset_detail.grant.panel.open'),
        ).not.toBeInTheDocument();
    });

    it('chip kondisi Dalam Proses Hibah; varian Tertahan bila held', () => {
        const normal = renderShow({
            conditions: { grant_in_process: true, held: false },
        });
        expect(
            document.querySelector(
                '[data-condition="grant_in_process"]:not([data-variant])',
            ),
        ).not.toBeNull();
        normal.unmount();

        renderShow({ conditions: { grant_in_process: true, held: true } });
        expect(
            document.querySelector(
                '[data-condition="grant_in_process"][data-variant="held"]',
            ),
        ).not.toBeNull();
    });

    it('tanpa hibah tidak ada chip hibah', () => {
        renderShow({
            conditions: { grant_in_process: false, held: false },
        });

        expect(
            document.querySelector('[data-condition="grant_in_process"]'),
        ).toBeNull();
    });
});
