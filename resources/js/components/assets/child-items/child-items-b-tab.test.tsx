import { fireEvent, render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { ChildItemsBTab } from './child-items-b-tab';
import { PieceCountPanel } from './piece-count-panel';
import type {
    ChildItemB,
    ChildItemBOptions,
    ComponentStatusHistoryEntry,
    PieceCount,
} from './types';

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

// Dialog diuji sendiri; di sini cukup diketahui kapan ia dibuka dan untuk siapa.
vi.mock('./component-dialog', () => ({
    // Selalu dirender (seperti Radix saat animasi tutup); [0] Tambah, [1] Ubah.
    ComponentDialog: ({ open, item }: { open: boolean; item?: ChildItemB }) => (
        <div data-testid="component-dialog" data-open={String(open)}>
            {item ? item.name : 'tambah'}
        </div>
    ),
}));
vi.mock('./component-status-dialog', () => ({
    ComponentStatusDialog: ({ item }: { item: ChildItemB }) => (
        <div data-testid="status-dialog">{item.name}</div>
    ),
}));

const asset = { id: 'a1', asset_number: 'SY-0102-001' };

const baik = {
    id: 'st1',
    name: 'Baik',
    dihitung_aset_aktif: true,
    wajib_diaudit: true,
    mengunci_transaksi: false,
};
const hilang = { ...baik, id: 'st9', name: 'Hilang', mengunci_transaksi: true };

const component = (overrides: Partial<ChildItemB> = {}): ChildItemB => ({
    id: 'b1',
    name: 'Ban Serep',
    quantity: 2,
    unit: { id: 'u1', name: 'Buah' },
    status: baik,
    is_status_owned_by_process: false,
    ...overrides,
});

const entry = (n: number): ComponentStatusHistoryEntry => ({
    id: `h${n}`,
    child_item_id: 'b1',
    name: 'Ban Serep',
    from_status: 'Baik',
    to_status: 'Rusak Ringan',
    note: n === 1 ? 'Bocor halus' : null,
    source: 'manual',
    created_by: 'Admin',
    created_at: '2026-10-03T03:00:00+00:00',
});

const options: ChildItemBOptions = {
    units: [{ id: 'u1', name: 'Buah' }],
    statuses: [baik],
    default_status_id: 'st1',
};

const pieces = (overrides: Partial<PieceCount> = {}): PieceCount => ({
    unit_type: 'benda_sendiri',
    counted_parent: true,
    pieces: 3,
    ...overrides,
});

const show = (props: Partial<Parameters<typeof ChildItemsBTab>[0]> = {}) =>
    render(
        <ChildItemsBTab
            asset={asset}
            statusName="Baik"
            items={[component()]}
            history={[]}
            pieceCount={pieces()}
            options={options}
            canManage
            lockedReason={null}
            {...props}
        />,
    );

const table = (container: HTMLElement) =>
    within(
        container.querySelector('[data-slot="component-table"]') as HTMLElement,
    );
const cards = (container: HTMLElement) =>
    within(
        container.querySelector('[data-slot="component-cards"]') as HTMLElement,
    );
const statusName =
    'child_item_b.actions.change_status_for {"name":"Ban Serep"}';
const editName = 'child_item_b.actions.edit_for {"name":"Ban Serep"}';

describe('ChildItemsBTab: keadaan layar', () => {
    it('kepala memuat judul dengan kode aset, penegas, dan hitungan per biji', () => {
        show();

        expect(
            screen.getByText('child_item_b.title {"code":"SY-0102-001"}'),
        ).toBeInTheDocument();
        expect(screen.getByText('child_item_b.notice')).toBeInTheDocument();
        expect(screen.getByTestId('piece-count')).toBeInTheDocument();
    });

    it('kosong berwenang: teks kosong dan tombol Tambah aktif', () => {
        show({ items: [] });

        expect(screen.getByText('child_item_b.empty')).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: 'child_item_b.actions.add' }),
        ).not.toHaveAttribute('aria-disabled', 'true');
        expect(screen.queryByText('child_item_b.empty_readonly')).toBeNull();
    });

    it('kosong hanya baca: kalimat lanjutan dan tanpa tombol sama sekali', () => {
        show({ items: [], canManage: false, options: null });

        expect(
            screen.getByText('child_item_b.empty_readonly'),
        ).toBeInTheDocument();
        expect(screen.queryAllByRole('button')).toHaveLength(0);
    });

    it('tanpa kapabilitas: data terbaca, tanpa tombol, termasuk riwayat', () => {
        const { container } = show({
            canManage: false,
            options: null,
            history: [entry(1)],
        });

        expect(table(container).getByText('Ban Serep')).toBeInTheDocument();
        expect(screen.queryAllByRole('button')).toHaveLength(0);
    });

    it('terkunci: tombol aria-disabled dengan alasan terhubung, dan tidak membuka dialog', () => {
        const { container } = show({
            lockedReason: 'alasan server',
            statusName: 'Dihibahkan',
        });

        const note = screen.getByText(
            'child_item_b.locked {"status":"Dihibahkan"}',
        );
        const add = screen.getByRole('button', {
            name: 'child_item_b.actions.add',
        });
        const change = table(container).getByRole('button', {
            name: statusName,
        });
        const edit = table(container).getByRole('button', { name: editName });

        for (const button of [add, change, edit]) {
            expect(button).toHaveAttribute('aria-disabled', 'true');
            expect(button).toHaveAttribute('aria-describedby', note.id);
        }

        fireEvent.click(add);
        fireEvent.click(edit);
        fireEvent.click(change);

        const dialogs = screen.queryAllByTestId('component-dialog');
        expect(dialogs).toHaveLength(0);
        expect(screen.queryByTestId('status-dialog')).toBeNull();
    });

    it('komponen berstatus milik proses: aksi aria-disabled dengan alasan terlihat per tampilan', () => {
        const { container } = show({
            items: [
                component({ status: hilang, is_status_owned_by_process: true }),
            ],
        });

        for (const scope of [table(container), cards(container)]) {
            const change = scope.getByRole('button', { name: statusName });
            const edit = scope.getByRole('button', { name: editName });
            const reason = scope.getByText(
                'child_item_b.actions.blocked_process_owned',
            );

            expect(change).toHaveAttribute('aria-disabled', 'true');
            expect(edit).toHaveAttribute('aria-disabled', 'true');
            expect(change).toHaveAttribute('aria-describedby', reason.id);
            expect(edit).toHaveAttribute('aria-describedby', reason.id);
        }

        // id alasan unik antara tabel dan kartu.
        const ids = screen
            .getAllByText('child_item_b.actions.blocked_process_owned')
            .map((node) => node.id);
        expect(new Set(ids).size).toBe(2);

        fireEvent.click(
            table(container).getByRole('button', { name: statusName }),
        );
        expect(screen.queryByTestId('status-dialog')).toBeNull();
    });

    it('komponen biasa: Ubah Status membuka dialog status, Ubah membuka dialog ubah', () => {
        const { container } = show();

        fireEvent.click(
            table(container).getByRole('button', { name: statusName }),
        );
        expect(screen.getByTestId('status-dialog')).toHaveTextContent(
            'Ban Serep',
        );

        fireEvent.click(
            table(container).getByRole('button', { name: editName }),
        );
        const [add, edit] = screen.getAllByTestId('component-dialog');
        expect(add).toHaveAttribute('data-open', 'false');
        expect(edit).toHaveAttribute('data-open', 'true');
        expect(edit).toHaveTextContent('Ban Serep');
    });

    it('tombol Tambah membuka dialog Tambah', () => {
        show();

        fireEvent.click(
            screen.getByRole('button', { name: 'child_item_b.actions.add' }),
        );

        expect(screen.getAllByTestId('component-dialog')[0]).toHaveAttribute(
            'data-open',
            'true',
        );
    });
});

describe('ChildItemsBTab: daftar dan kartu ponsel', () => {
    it('tabel memuat nama, jumlah, satuan, dan status; kartu memuat yang sama', () => {
        const { container } = show();

        const desktop = table(container);
        expect(desktop.getByText('Ban Serep')).toBeInTheDocument();
        expect(desktop.getByText('2')).toBeInTheDocument();
        expect(desktop.getByText('Buah')).toBeInTheDocument();
        expect(desktop.getByText(/Baik/)).toBeInTheDocument();

        const mobile = cards(container);
        expect(mobile.getByText('Ban Serep')).toBeInTheDocument();
        expect(mobile.getByText('2')).toBeInTheDocument();
        expect(mobile.getByText('Buah')).toBeInTheDocument();
        expect(
            mobile.getByRole('button', { name: statusName }),
        ).toBeInTheDocument();
        expect(
            mobile.getByRole('button', { name: editName }),
        ).toBeInTheDocument();
    });

    it('komponen tanpa satuan atau status (data rusak) tampil strip, bukan galat', () => {
        const { container } = show({
            items: [component({ unit: null, status: null, quantity: null })],
        });

        expect(
            table(container).getAllByText('asset_detail.empty_value'),
        ).toHaveLength(3);
    });
});

describe('ChildItemsBTab: riwayat status komponen', () => {
    it('kosong: teks lanjutan tanpa tabel', () => {
        const { container } = show();

        expect(
            screen.getByText('child_item_b.history_empty'),
        ).toBeInTheDocument();
        expect(
            container.querySelector('[data-slot="component-history-table"]'),
        ).toBeNull();
    });

    it('terisi: tanpa tombol apa pun, tanggal WIB, dan perpindahan status', () => {
        show({
            canManage: false,
            options: null,
            history: [entry(1), entry(2)],
        });

        const history = screen.getByRole('region', {
            name: 'child_item_b.sections.history',
        });

        expect(within(history).queryAllByRole('button')).toHaveLength(0);
        expect(
            within(history).getAllByText(/Baik → Rusak Ringan/).length,
        ).toBeGreaterThan(0);
        // 03:00 UTC = 10:00 WIB.
        expect(
            within(history).getAllByText(/3 Oktober 2026/).length,
        ).toBeGreaterThan(0);
        expect(within(history).getAllByText(/10\.00/).length).toBeGreaterThan(
            0,
        );
        expect(
            within(history).getAllByText('Bocor halus').length,
        ).toBeGreaterThan(0);
        expect(
            within(history).queryByText('child_item_b.history_limited'),
        ).toBeNull();
    });

    it('tepat 50 baris: keterangan 50 terbaru', () => {
        show({
            history: Array.from({ length: 50 }, (_, index) =>
                entry(index + 10),
            ),
        });

        expect(
            screen.getByText('child_item_b.history_limited'),
        ).toBeInTheDocument();
    });
});

describe('PieceCountPanel', () => {
    const text = (count: PieceCount, hasComponents = true) => {
        render(
            <PieceCountPanel
                pieceCount={count}
                hasComponents={hasComponents}
            />,
        );

        return screen.getByTestId('piece-count').textContent;
    };

    it('Benda Sendiri dengan komponen: induk 1 ditambah komponen', () => {
        expect(text(pieces({ pieces: 3 }))).toBe(
            'child_item_b.piece_count.benda_sendiri {"pieces":3,"components":2}',
        );
    });

    it('Benda Sendiri tanpa komponen terhitung: 1 biji, komponen 0', () => {
        expect(text(pieces({ pieces: 1 }), false)).toBe(
            'child_item_b.piece_count.benda_sendiri {"pieces":1,"components":0}',
        );
    });

    it('Wadah/Set: hanya jumlah komponen', () => {
        expect(text(pieces({ unit_type: 'wadah_set', pieces: 3 }))).toBe(
            'child_item_b.piece_count.wadah_set {"pieces":3}',
        );
    });

    it('Wadah/Set tanpa komponen: 0 biji, belum ada komponen', () => {
        expect(text(pieces({ unit_type: 'wadah_set', pieces: 0 }), false)).toBe(
            'child_item_b.piece_count.wadah_set_empty',
        );
    });

    it('Wadah/Set dengan komponen yang semuanya tidak dihitung tidak mengaku "belum ada komponen"', () => {
        expect(text(pieces({ unit_type: 'wadah_set', pieces: 0 }), true)).toBe(
            'child_item_b.piece_count.wadah_set {"pieces":0}',
        );
    });

    it('induk tidak ikut dihitung: 0 biji beserta alasannya', () => {
        expect(text(pieces({ counted_parent: false, pieces: 0 }))).toBe(
            'child_item_b.piece_count.parent_not_counted',
        );
    });
});
