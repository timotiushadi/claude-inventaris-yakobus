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
    useTranslation: () => (key: string) => key,
}));

vi.mock('@/components/assets/asset-status-change-trigger', () => ({
    AssetStatusChangeTrigger: () => null,
}));

const asset = {
    id: 'a1',
    asset_number: 'SY-0102-001',
    name: 'Kursi Lipat',
    name_note: null,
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

const renderShow = (edit: boolean) =>
    render(
        <AssetsShow
            asset={asset}
            status_history={[]}
            tabs={['summary']}
            changeable_statuses={[]}
            change_status_blocked_reason={null}
            can={{ change_status: false, print_sticker: false, edit }}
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
