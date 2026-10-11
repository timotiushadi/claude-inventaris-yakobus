import { fireEvent, render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
import type {
    ChildItemA,
    ChildItemB,
    ChildItemSettlement,
    ComponentStatusHistoryEntry,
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
    location_id: 'loc-1',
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

const baik = {
    id: 'st1',
    name: 'Baik',
    dihitung_aset_aktif: true,
    wajib_diaudit: true,
    mengunci_transaksi: false,
};

const component: ChildItemB = {
    id: 'b1',
    name: 'Ban Serep',
    quantity: 2,
    unit: { id: 'u1', name: 'Buah' },
    status: baik,
    is_status_owned_by_process: false,
};

const componentHistory: ComponentStatusHistoryEntry = {
    id: 'h1',
    child_item_id: 'b1',
    name: 'Ban Serep',
    from_status: 'Baik',
    to_status: 'Rusak Ringan',
    note: 'Bocor halus',
    source: 'manual',
    created_by: 'Admin',
    created_at: '2026-10-03T03:00:00+00:00',
};

const renderShow = (
    manage: boolean,
    lockedReason: string | null = null,
    tabs: string[] = ['summary', 'child_a'],
) =>
    render(
        <AssetsShow
            asset={asset}
            status_history={[]}
            tabs={tabs}
            changeable_statuses={[]}
            change_status_blocked_reason={null}
            child_items_a={[childItem]}
            child_item_settlements={[settlement]}
            child_items_locked_reason={lockedReason}
            child_items_b={[component]}
            child_item_status_history={[componentHistory]}
            piece_count={{
                unit_type: 'benda_sendiri',
                counted_parent: true,
                pieces: 3,
            }}
            child_item_b_options={
                manage
                    ? {
                          units: [{ id: 'u1', name: 'Buah' }],
                          statuses: [baik],
                          default_status_id: 'st1',
                      }
                    : null
            }
            move_blocked_reason={null}
            transfer_options={null}
            transfers={[]}
            current_loan={null}
            lend_blocked_reason={null}
            loan_options={null}
            loans={[]}
            can={{
                change_status: false,
                manage_child_items: manage,
                print_sticker: false,
                edit: false,
                move: false,
                lend: false,
                return_loan: false,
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

describe('Detail Aset: tab Item Anak Tipe B (tanpa mock tab)', () => {
    const openB = () =>
        fireEvent.click(
            screen.getByRole('tab', { name: 'asset_detail.tabs.child_b' }),
        );

    it('prop server sampai ke hitungan, daftar, dan riwayat', () => {
        renderShow(true, null, ['summary', 'child_b']);
        openB();

        expect(
            screen.queryByText('asset_detail.placeholder.child_b'),
        ).toBeNull();
        expect(screen.getByTestId('piece-count')).toHaveTextContent(
            'child_item_b.piece_count.benda_sendiri {"pieces":3,"components":2}',
        );

        const list = screen.getByRole('region', {
            name: 'child_item_b.sections.list',
        });
        const history = screen.getByRole('region', {
            name: 'child_item_b.sections.history',
        });

        expect(within(list).getAllByText('Ban Serep').length).toBeGreaterThan(
            0,
        );
        expect(within(list).getAllByText('Buah').length).toBeGreaterThan(0);
        expect(
            within(list).getAllByRole('button', {
                name: 'child_item_b.actions.change_status_for {"name":"Ban Serep"}',
            }).length,
        ).toBeGreaterThan(0);
        expect(
            within(history).getAllByText('Bocor halus').length,
        ).toBeGreaterThan(0);
    });

    it('tanpa kapabilitas dari server: tidak ada tombol di tab', () => {
        renderShow(false, null, ['summary', 'child_b']);
        openB();

        expect(
            within(screen.getByRole('tabpanel')).queryAllByRole('button'),
        ).toHaveLength(0);
    });

    it('alasan terkunci dari server tampil dengan nama status aset', () => {
        renderShow(true, 'alasan', ['summary', 'child_b']);
        openB();

        expect(
            screen.getByText('child_item_b.locked {"status":"Baik"}'),
        ).toBeInTheDocument();
    });
});
