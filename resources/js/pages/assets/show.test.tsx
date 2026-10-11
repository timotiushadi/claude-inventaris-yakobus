import { fireEvent, render, screen } from '@testing-library/react';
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
    useTranslation: () => (key: string) => key,
}));

vi.mock('@/components/assets/asset-status-change-trigger', () => ({
    AssetStatusChangeTrigger: () => null,
}));

vi.mock('@/components/assets/child-items/child-items-a-tab', () => ({
    ChildItemsATab: (props: {
        canManage: boolean;
        lockedReason: string | null;
        statusName: string;
        items: unknown[];
    }) => (
        <div data-testid="child-items-a-tab">
            {String(props.canManage)}|{props.lockedReason}|{props.statusName}|
            {props.items.length}
        </div>
    ),
}));

vi.mock('@/components/assets/child-items/child-items-b-tab', () => ({
    ChildItemsBTab: (props: {
        canManage: boolean;
        lockedReason: string | null;
        statusName: string;
        items: unknown[];
        pieceCount: { pieces: number };
    }) => (
        <div data-testid="child-items-b-tab">
            {String(props.canManage)}|{props.lockedReason}|{props.statusName}|
            {props.items.length}|{props.pieceCount.pieces}
        </div>
    ),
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

const renderShow = (
    edit: boolean,
    tabs: string[] = ['summary'],
    lockedReason: string | null = null,
) =>
    render(
        <AssetsShow
            asset={asset}
            status_history={[]}
            tabs={tabs}
            changeable_statuses={[]}
            change_status_blocked_reason={null}
            child_items_a={[]}
            child_item_settlements={[]}
            child_items_locked_reason={lockedReason}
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
            can={{
                change_status: false,
                manage_child_items: true,
                print_sticker: false,
                edit,
                move: false,
                lend: false,
                return_loan: false,
            }}
        />,
    );

describe('Detail Aset: tombol Edit', () => {
    it('tidak dirender tanpa can.edit', () => {
        renderShow(false);

        expect(
            screen.queryByRole('link', { name: 'asset_detail.edit' }),
        ).toBeNull();
    });

    it('dirender sebagai tautan ke halaman edit bila can.edit', () => {
        renderShow(true);

        expect(
            screen.getByRole('link', { name: 'asset_detail.edit' }),
        ).toHaveAttribute('href', '/assets/a1/edit');
    });
});

describe('Detail Aset: tab Item Anak', () => {
    it('tab Tipe A merender komponen tab dengan prop server, bukan placeholder', () => {
        renderShow(false, ['summary', 'child_a', 'child_b'], 'alasan');

        fireEvent.click(
            screen.getByRole('tab', { name: 'asset_detail.tabs.child_a' }),
        );

        expect(screen.getByTestId('child-items-a-tab')).toHaveTextContent(
            'true|alasan|Baik|0',
        );
        expect(
            screen.queryByText('asset_detail.placeholder.child_a'),
        ).toBeNull();
    });

    it('tab Tipe B merender komponen tab dengan prop server, bukan placeholder', () => {
        renderShow(false, ['summary', 'child_a', 'child_b'], 'alasan');

        fireEvent.click(
            screen.getByRole('tab', { name: 'asset_detail.tabs.child_b' }),
        );

        expect(screen.getByTestId('child-items-b-tab')).toHaveTextContent(
            'true|alasan|Baik|0|1',
        );
        expect(
            screen.queryByText('asset_detail.placeholder.child_b'),
        ).toBeNull();
        expect(screen.queryByTestId('child-items-a-tab')).toBeNull();
    });

    it('tab fase lain tetap placeholder', () => {
        renderShow(false, ['summary', 'schedule']);

        fireEvent.click(
            screen.getByRole('tab', { name: 'asset_detail.tabs.schedule' }),
        );

        expect(
            screen.getByText('asset_detail.placeholder.schedule'),
        ).toBeInTheDocument();
    });
});
