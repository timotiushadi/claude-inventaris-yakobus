import { fireEvent, render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
import type {
    ChildItemA,
    ChildItemSettlement,
} from '@/components/assets/child-items/types';
import AssetsShow from './show';

// Integrasi prop server -> tab Item Anak Tipe A: ChildItemsATab TIDAK di-mock.
// Yang ditiru hanya Inertia (dialog tidak dibuka, jadi useForm tidak dipanggil)
// dan pemicu Ubah Status yang tidak relevan di sini.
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

const asset = {
    id: 'a1',
    asset_number: 'SY-0102-001',
    name: 'Mobil Operasional',
    name_note: null,
    brand: null,
    model_type: null,
    serial_number: null,
    category: '01 · Kendaraan',
    main_location: null,
    room: 'Garasi',
    division: 'Umum',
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

const childItem: ChildItemA = {
    id: 'c1',
    name: 'STNK',
    is_active: true,
    interval_type: 'year',
    interval_value: 1,
    interval_basis: 'due',
    due_date: '2026-03-17',
    paid_date: '2026-03-20',
    next_due_date: '2027-03-17',
    active_due_date: '2027-03-17',
    due_state: 'normal',
    due_days: 120,
    can_edit_due_date: false,
    is_finished: false,
    last_cost: '125000.50',
};

const settlement: ChildItemSettlement = {
    id: 's1',
    child_item_id: 'c1',
    name: 'STNK',
    paid_date: '2026-03-20',
    period_due_date: '2026-03-17',
    next_due_date: '2027-03-17',
    cost: '125000.50',
    note: 'Lunas di Samsat',
    created_by: 'Admin',
    created_at: '2026-03-20T03:00:00+00:00',
};

const renderShow = (manage: boolean, lockedReason: string | null = null) =>
    render(
        <AssetsShow
            asset={asset}
            status_history={[]}
            tabs={['summary', 'child_a']}
            changeable_statuses={[]}
            change_status_blocked_reason={null}
            child_items_a={[childItem]}
            child_item_settlements={[settlement]}
            child_items_locked_reason={lockedReason}
            can={{
                change_status: false,
                manage_child_items: manage,
                print_sticker: false,
                edit: false,
            }}
        />,
    );

const openTab = () =>
    fireEvent.click(
        screen.getByRole('tab', { name: 'asset_detail.tabs.child_a' }),
    );

describe('Detail Aset: tab Item Anak Tipe A (tanpa mock tab)', () => {
    it('prop server sampai ke daftar dan riwayat', () => {
        renderShow(true);
        openTab();

        expect(
            screen.queryByText('asset_detail.placeholder.child_a'),
        ).toBeNull();

        const list = screen.getByRole('region', {
            name: 'child_item.sections.list',
        });
        const history = screen.getByRole('region', {
            name: 'child_item.sections.history',
        });

        expect(within(list).getAllByText('STNK').length).toBeGreaterThan(0);
        expect(
            within(list).getAllByText(/17 Maret 2027/).length,
        ).toBeGreaterThan(0);
        expect(within(list).getAllByText(/125\.000,50/).length).toBeGreaterThan(
            0,
        );
        expect(
            within(list).getAllByRole('button', {
                name: 'child_item.actions.settle_for {"name":"STNK"}',
            }).length,
        ).toBeGreaterThan(0);
        expect(
            within(history).getAllByText('Lunas di Samsat').length,
        ).toBeGreaterThan(0);
    });

    it('tanpa kapabilitas dari server: tidak ada tombol di tab', () => {
        renderShow(false);
        openTab();

        const panel = screen.getByRole('tabpanel');

        expect(within(panel).queryAllByRole('button')).toHaveLength(0);
    });

    it('alasan terkunci dari server tampil dengan nama status aset', () => {
        renderShow(true, 'alasan');
        openTab();

        expect(
            screen.getByText('child_item.locked {"status":"Baik"}'),
        ).toBeInTheDocument();
    });
});
