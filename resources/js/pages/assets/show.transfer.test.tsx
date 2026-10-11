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
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

vi.mock('@/components/assets/asset-status-change-trigger', () => ({
    AssetStatusChangeTrigger: () => null,
}));

vi.mock('@/components/assets/asset-transfer-trigger', () => ({
    AssetTransferTrigger: (props: {
        allowed: boolean;
        blockedReason: string | null;
        asset: { location_id: string };
        options: unknown;
    }) =>
        props.allowed ? (
            <button type="button" data-testid="transfer-trigger">
                {props.asset.location_id}|{props.blockedReason ?? 'bebas'}|
                {props.options === null ? 'tanpa-opsi' : 'ada-opsi'}
            </button>
        ) : null,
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

const transfer = {
    id: 't1',
    created_at: '2026-10-09T17:30:00+00:00',
    kind: 'permanen',
    from_room: '0102 · Aula',
    to_room: '0103 · Sakristi',
    reason: 'Renovasi',
    actor: 'Petugas Satu',
    during_audit_period: false,
    is_cancellation: false,
    cancels: null,
    cancelled_at: null,
};

const renderShow = (
    tabs: string[],
    extra: {
        move?: boolean;
        moveBlockedReason?: string | null;
        transfers?: (typeof transfer)[];
    } = {},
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
            child_items_locked_reason={null}
            child_items_b={[]}
            child_item_status_history={[]}
            piece_count={{
                unit_type: 'benda_sendiri',
                counted_parent: true,
                pieces: 1,
            }}
            child_item_b_options={null}
            move_blocked_reason={extra.moveBlockedReason ?? null}
            transfer_options={
                extra.move && !extra.moveBlockedReason
                    ? { rooms: [], reasons: [] }
                    : null
            }
            transfers={extra.transfers ?? []}
            current_loan={null}
            lend_blocked_reason={null}
            loan_options={null}
            loans={[]}
            can={{
                change_status: false,
                manage_child_items: false,
                print_sticker: false,
                edit: false,
                move: extra.move ?? false,
                lend: false,
                return_loan: false,
            }}
        />,
    );

const openMovementTab = () =>
    fireEvent.click(
        screen.getByRole('tab', { name: 'asset_detail.tabs.movement_history' }),
    );

describe('Detail Aset: Pemindahan (5.1b)', () => {
    it('tab Riwayat Pemindahan merender linimasa dari server, bukan placeholder', () => {
        renderShow(['summary', 'movement_history'], { transfers: [transfer] });
        openMovementTab();

        expect(
            screen.getByText(
                'movement_history.transition {"from":"0102 · Aula","to":"0103 · Sakristi"}',
            ),
        ).toBeInTheDocument();
        expect(
            screen.queryByText('asset_detail.placeholder.movement_history'),
        ).toBeNull();
    });

    it('tab kosong memakai varian menurut wewenang pindah', () => {
        const { unmount } = renderShow(['summary', 'movement_history'], {
            move: true,
        });
        openMovementTab();
        expect(
            screen.getByText('asset_detail.movement_empty'),
        ).toBeInTheDocument();
        unmount();

        renderShow(['summary', 'movement_history']);
        openMovementTab();
        expect(
            screen.getByText('asset_detail.movement_empty_readonly'),
        ).toBeInTheDocument();
    });

    it('tombol Pindahkan hanya ada bila can.move dan membawa lokasi, alasan, dan pilihan', () => {
        const { unmount } = renderShow(['summary']);
        expect(screen.queryByTestId('transfer-trigger')).toBeNull();
        unmount();

        renderShow(['summary'], { move: true });
        expect(screen.getByTestId('transfer-trigger')).toHaveTextContent(
            'loc-1|bebas|ada-opsi',
        );
    });

    it('meneruskan alasan terhalang ke tombol Pindahkan', () => {
        renderShow(['summary'], {
            move: true,
            moveBlockedReason: 'Aset sedang dipinjam.',
        });

        expect(screen.getByTestId('transfer-trigger')).toHaveTextContent(
            'loc-1|Aset sedang dipinjam.|tanpa-opsi',
        );
    });
});
