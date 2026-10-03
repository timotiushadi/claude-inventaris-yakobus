import { fireEvent, render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { ChildItemsATab } from './child-items-a-tab';
import type { ChildItemA, ChildItemSettlement } from './types';

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

// Dialog diuji sendiri; di sini cukup diketahui kapan ia dibuka dan untuk siapa.
vi.mock('./child-item-dialog', () => ({
    // Selalu dirender (seperti Radix yang masih menampilkan isi saat animasi tutup);
    // urutan: [0] dialog Tambah, [1] dialog Ubah.
    ChildItemDialog: ({
        open,
        onOpenChange,
        item,
    }: {
        open: boolean;
        onOpenChange: (open: boolean) => void;
        item?: ChildItemA;
    }) => (
        <div data-testid="item-dialog" data-open={String(open)}>
            <span data-testid="item-dialog-title">
                {item ? item.name : 'tambah'}
            </span>
            <button type="button" onClick={() => onOpenChange(false)}>
                tutup-dialog
            </button>
        </div>
    ),
}));
vi.mock('./child-item-settle-dialog', () => ({
    ChildItemSettleDialog: ({ item }: { item: ChildItemA }) => (
        <div data-testid="settle-dialog">{item.name}</div>
    ),
}));

const asset = { id: 'a1', asset_number: 'SY-0102-001' };

const item = (overrides: Partial<ChildItemA> = {}): ChildItemA => ({
    id: 'c1',
    name: 'STNK',
    is_active: true,
    interval_type: 'year',
    interval_value: 1,
    interval_basis: 'due',
    due_date: '2026-03-17',
    paid_date: null,
    next_due_date: null,
    active_due_date: '2026-03-17',
    due_state: 'overdue',
    due_days: -10,
    can_edit_due_date: true,
    is_finished: false,
    last_cost: '125000.50',
    ...overrides,
});

const settlement = (n: number): ChildItemSettlement => ({
    id: `s${n}`,
    child_item_id: 'c1',
    name: 'STNK',
    paid_date: '2026-03-25',
    period_due_date: '2026-03-17',
    next_due_date: '2027-03-17',
    cost: '100000.00',
    note: null,
    created_by: 'Admin',
    created_at: '2026-03-25T03:00:00+00:00',
});

const show = (props: Partial<Parameters<typeof ChildItemsATab>[0]> = {}) =>
    render(
        <ChildItemsATab
            asset={asset}
            statusName="Baik"
            items={[item()]}
            settlements={[]}
            canManage
            lockedReason={null}
            {...props}
        />,
    );

const table = (container: HTMLElement) =>
    within(
        container.querySelector(
            '[data-slot="child-item-table"]',
        ) as HTMLElement,
    );
const settleName = 'child_item.actions.settle_for {"name":"STNK"}';
const editName = 'child_item.actions.edit_for {"name":"STNK"}';

describe('ChildItemsATab: keadaan layar', () => {
    it('kosong dengan kewenangan: teks kosong dan tombol Tambah', () => {
        show({ items: [] });

        expect(screen.getByText('child_item.empty')).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: 'child_item.actions.add' }),
        ).not.toHaveAttribute('aria-disabled', 'true');
        expect(screen.queryByText('child_item.empty_readonly')).toBeNull();
    });

    it('kosong tanpa kewenangan: kalimat lanjutan dan tanpa tombol sama sekali', () => {
        show({ items: [], canManage: false });

        expect(screen.getByText('child_item.empty')).toBeInTheDocument();
        expect(
            screen.getByText('child_item.empty_readonly'),
        ).toBeInTheDocument();
        expect(screen.queryAllByRole('button')).toHaveLength(0);
    });

    it('tanpa kewenangan: data terbaca tetapi tidak ada tombol', () => {
        const { container } = show({
            canManage: false,
            settlements: [settlement(1)],
        });

        expect(table(container).getByText('STNK')).toBeInTheDocument();
        expect(table(container).getByText(/125\.000,50/)).toBeInTheDocument();
        expect(screen.queryAllByRole('button')).toHaveLength(0);
    });

    it('terkunci: tombol tampil tetapi aria-disabled dengan alasan, dan tidak membuka dialog', () => {
        const { container } = show({
            lockedReason: 'alasan server',
            statusName: 'Dihibahkan',
        });

        const note = screen.getByText(
            'child_item.locked {"status":"Dihibahkan"}',
        );
        const add = screen.getByRole('button', {
            name: 'child_item.actions.add',
        });
        const settle = table(container).getByRole('button', {
            name: settleName,
        });
        const edit = table(container).getByRole('button', { name: editName });

        for (const button of [add, settle, edit]) {
            expect(button).toHaveAttribute('aria-disabled', 'true');
            expect(button).toHaveAttribute(
                'aria-describedby',
                expect.any(String),
            );
            fireEvent.click(button);
        }

        expect(screen.queryByTestId('item-dialog')).toBeNull();
        expect(screen.queryByTestId('settle-dialog')).toBeNull();

        // Edit merujuk ke panel alasan; Tuntaskan ke teks alasan terlihat di bawah tombolnya.
        expect(edit).toHaveAttribute('aria-describedby', note.id);
        expect(
            document.getElementById(
                settle.getAttribute('aria-describedby') as string,
            ),
        ).toHaveTextContent('child_item.actions.settle_blocked_locked');
    });

    it('Tuntaskan aria-disabled beralasan untuk nonaktif dan selesai, Ubah tetap aktif', () => {
        const { container } = show({
            items: [
                item({ id: 'c1', name: 'STNK', is_active: false }),
                item({
                    id: 'c2',
                    name: 'Izin',
                    is_finished: true,
                    paid_date: '2026-03-25',
                }),
            ],
        });
        const within1 = table(container);

        const inactive = within1.getByRole('button', { name: settleName });
        const finished = within1.getByRole('button', {
            name: 'child_item.actions.settle_for {"name":"Izin"}',
        });

        expect(inactive).toHaveAttribute('aria-disabled', 'true');
        expect(finished).toHaveAttribute('aria-disabled', 'true');
        expect(
            document.getElementById(
                inactive.getAttribute('aria-describedby') as string,
            ),
        ).toHaveTextContent('child_item.actions.settle_blocked_inactive');
        expect(
            document.getElementById(
                finished.getAttribute('aria-describedby') as string,
            ),
        ).toHaveTextContent('child_item.actions.settle_blocked_finished');

        fireEvent.click(inactive);
        expect(screen.queryByTestId('settle-dialog')).toBeNull();

        const edit = within1.getByRole('button', { name: editName });
        expect(edit).not.toHaveAttribute('aria-disabled', 'true');
        fireEvent.click(edit);
        const [, editDialog] = screen.getAllByTestId('item-dialog');
        expect(editDialog).toHaveAttribute('data-open', 'true');
        expect(editDialog).toHaveTextContent('STNK');
    });

    it('judul dialog Ubah tidak berganti menjadi Tambah setelah ditutup', () => {
        const { container } = show();

        fireEvent.click(
            table(container).getByRole('button', { name: editName }),
        );
        const [, editDialog] = screen.getAllByTestId('item-dialog');
        fireEvent.click(within(editDialog).getByText('tutup-dialog'));

        expect(editDialog).toHaveAttribute('data-open', 'false');
        expect(
            within(editDialog).getByTestId('item-dialog-title'),
        ).toHaveTextContent('STNK');
    });

    it('Tuntaskan pada kewajiban aktif membuka dialog penuntasannya', () => {
        const { container } = show();

        fireEvent.click(
            table(container).getByRole('button', { name: settleName }),
        );

        expect(screen.getByTestId('settle-dialog')).toHaveTextContent('STNK');
    });

    it('Tambah membuka dialog tanpa item', () => {
        show();

        fireEvent.click(
            screen.getByRole('button', { name: 'child_item.actions.add' }),
        );

        const [addDialog] = screen.getAllByTestId('item-dialog');
        expect(addDialog).toHaveAttribute('data-open', 'true');
        expect(addDialog).toHaveTextContent('tambah');
    });
});

describe('ChildItemsATab: riwayat penuntasan', () => {
    it('hanya baca: tidak ada tombol di wilayah riwayat', () => {
        show({ settlements: [settlement(1), settlement(2)] });

        const history = screen.getByRole('region', {
            name: 'child_item.sections.history',
        });

        expect(within(history).queryAllByRole('button')).toHaveLength(0);
        expect(within(history).queryAllByRole('link')).toHaveLength(0);
    });

    it('riwayat kosong menampilkan keterangan', () => {
        show();

        expect(
            screen.getByText('child_item.history_empty'),
        ).toBeInTheDocument();
    });

    it('keterangan batas hanya muncul pada tepat 50 baris', () => {
        const rows = (count: number) =>
            Array.from({ length: count }, (_, index) => settlement(index));
        const { unmount } = show({ settlements: rows(49) });

        expect(screen.queryByText('child_item.history_limited')).toBeNull();
        unmount();

        show({ settlements: rows(50) });

        expect(
            screen.getByText('child_item.history_limited'),
        ).toBeInTheDocument();
    });
});

describe('ChildItemsATab: kartu ponsel dan format', () => {
    const settled = () =>
        item({
            due_date: '2026-03-17',
            paid_date: '2026-03-20',
            next_due_date: '2027-03-17',
            active_due_date: '2027-03-17',
            can_edit_due_date: false,
            last_cost: '500000.00',
        });

    const cards = (container: HTMLElement) =>
        within(
            container.querySelector(
                '[data-slot="child-item-cards"]',
            ) as HTMLElement,
        );

    it('kartu memuat lima baris label/nilai persis seperti kolom tabel', () => {
        const { container } = show({ items: [settled()] });
        const card = cards(container);

        const row = (label: string) =>
            (card.getByText(label).closest('div') as HTMLElement).textContent;

        expect(row('child_item.columns.interval')).toContain(
            'child_item.interval.year',
        );
        // Tenggat Bayar = due_date (periode terakhir), bukan tenggat aktif.
        expect(row('child_item.columns.due_date')).toContain('17 Maret 2026');
        expect(row('child_item.columns.paid_date')).toContain('20 Maret 2026');
        expect(row('child_item.columns.next_due_date')).toContain(
            '17 Maret 2027',
        );
        expect(row('child_item.columns.cost')).toContain('Rp\u00a0500.000');
        expect(row('child_item.columns.cost')).not.toContain(',');
        expect(
            card.getByRole('button', { name: settleName }),
        ).toBeInTheDocument();
        expect(
            card.getByRole('button', { name: editName }),
        ).toBeInTheDocument();
    });

    it('Biaya Terakhir kosong menjadi strip', () => {
        const { container } = show({ items: [item({ last_cost: null })] });

        expect(
            (
                cards(container)
                    .getByText('child_item.columns.cost')
                    .closest('div') as HTMLElement
            ).textContent,
        ).toContain('—');
    });

    it('id alasan unik antara tabel dan kartu', () => {
        const { container } = show({
            items: [item({ is_active: false })],
        });
        const fromTable = table(container).getByRole('button', {
            name: settleName,
        });
        const fromCard = cards(container).getByRole('button', {
            name: settleName,
        });

        expect(fromTable.getAttribute('aria-describedby')).not.toBe(
            fromCard.getAttribute('aria-describedby'),
        );
        expect(
            document.getElementById(
                fromCard.getAttribute('aria-describedby') as string,
            ),
        ).toBeVisible();
    });

    it('riwayat menampilkan biaya dengan pecahan bila ada', () => {
        show({
            settlements: [{ ...settlement(1), cost: '125000.50' }],
        });

        expect(screen.getAllByText(/125\.000,50/).length).toBeGreaterThan(0);
    });
});
