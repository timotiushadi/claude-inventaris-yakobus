import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { AssetTable } from '@/components/assets/asset-table';
import type { AssetRow } from '@/components/assets/asset-table';

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => <a href={typeof href === 'string' ? href : href.url}>{children}</a>,
}));

vi.mock('@/lib/translations', () => ({
    useTranslation:
        () =>
        (key: string, r: Record<string, string> = {}) =>
            key === 'photo_zoom.open_asset'
                ? `Perbesar foto ${r.name}`
                : key === 'photo_zoom.title'
                  ? `Foto Aset — ${r.code}`
                  : key,
}));

const row = (overrides: Partial<AssetRow> = {}): AssetRow => ({
    id: 'a1',
    asset_number: 'SY-001',
    name: 'Kursi',
    name_note: null,
    category: 'Perabot',
    room: 'Aula',
    division: 'Umum',
    status: {
        name: 'Aktif',
        dihitung_aset_aktif: true,
        wajib_diaudit: true,
        mengunci_transaksi: false,
    },
    is_on_loan: false,
    imported_without_photo: false,
    unit_type: 'single',
    book_value_accounting: null,
    photo_url: '/storage/a1.jpg',
    ...overrides,
});

const renderTable = (rows: AssetRow[], onToggle = vi.fn()) =>
    render(
        <AssetTable
            rows={rows}
            selectable
            selectedIds={[]}
            onToggle={onToggle}
            onTogglePage={() => {}}
            sort="number"
            dir="asc"
            onSort={() => {}}
        />,
    );

describe('AssetTable thumbnail', () => {
    it('klik thumbnail membuka zoom satu foto dan tombolnya bukan anak tautan', async () => {
        const user = userEvent.setup();
        const onToggle = vi.fn();
        renderTable([row()], onToggle);

        const [button] = screen.getAllByRole('button', {
            name: 'Perbesar foto Kursi',
        });
        expect(button.closest('a')).toBeNull();

        await user.click(button);

        const dialog = screen.getByRole('dialog');
        expect(
            within(dialog).getByText('Foto Aset — SY-001'),
        ).toBeInTheDocument();
        expect(within(dialog).queryByText(/dari/)).not.toBeInTheDocument();
        expect(onToggle).not.toHaveBeenCalled();
    });

    it('baris tanpa foto tidak punya tombol zoom', () => {
        renderTable([row({ photo_url: null })]);

        expect(
            screen.queryByRole('button', { name: /Perbesar foto/ }),
        ).not.toBeInTheDocument();
    });
});

describe('AssetTable chip peminjaman', () => {
    it('loan_overdue memberi chip varian terlambat di desktop dan ponsel', () => {
        const { container } = renderTable([
            row({ is_on_loan: true, loan_overdue: true }),
        ]);

        const chips = container.querySelectorAll(
            '[data-condition="on_loan"][data-variant="overdue"]',
        );
        // Tabel desktop dan kartu ponsel sama-sama merender penanda.
        expect(chips.length).toBe(2);
    });

    it('dipinjam yang belum terlambat memakai chip biasa', () => {
        const { container } = renderTable([row({ is_on_loan: true })]);

        expect(
            container.querySelectorAll('[data-condition="on_loan"]').length,
        ).toBe(2);
        expect(container.querySelector('[data-variant]')).toBeNull();
    });
});

describe('AssetTable kondisi Hibah (5.6a)', () => {
    it('menampilkan chip Dalam Proses Hibah dari conditions server, varian Tertahan bila held', () => {
        renderTable([
            row({
                id: 'g1',
                asset_number: 'SY-G1',
                conditions: { grant_in_process: true, held: false },
            }),
            row({
                id: 'g2',
                asset_number: 'SY-G2',
                conditions: { grant_in_process: true, held: true },
            }),
            row({
                id: 'g3',
                asset_number: 'SY-G3',
                conditions: { grant_in_process: false, held: false },
            }),
        ]);

        const desktop = document.querySelector('table') as HTMLElement;
        const chips = desktop.querySelectorAll(
            '[data-condition="grant_in_process"]',
        );
        expect(chips).toHaveLength(2);
        expect(chips[0]).not.toHaveAttribute('data-variant');
        expect(chips[1]).toHaveAttribute('data-variant', 'held');
    });

    it('tanpa conditions (atau hibah selesai) tidak ada chip hibah', () => {
        renderTable([row()]);

        expect(
            document.querySelector('[data-condition="grant_in_process"]'),
        ).toBeNull();
    });
});

describe('AssetTable sortable dan showRoom (daftar aset satu Ruangan, 5.7)', () => {
    it('tanpa prop baru perilaku C01 tetap: tombol urut dan kolom Ruangan ada', () => {
        renderTable([row()]);

        const desktop = document.querySelector('table') as HTMLElement;
        expect(
            within(desktop).getAllByRole('button', {
                name: /asset_list.sort_by/,
            }),
        ).toHaveLength(4);
        expect(
            within(desktop).getByText('asset_list.columns.room'),
        ).toBeInTheDocument();
        expect(within(desktop).getByText('Aula')).toBeInTheDocument();
    });

    it('sortable=false: judul kolom tetap ada tetapi tanpa tombol urut', () => {
        render(
            <AssetTable rows={[row()]} selectable={false} sortable={false} />,
        );

        const desktop = document.querySelector('table') as HTMLElement;
        expect(
            within(desktop).queryByRole('button', {
                name: /asset_list.sort_by/,
            }),
        ).not.toBeInTheDocument();
        expect(
            within(desktop).getByText('asset_list.columns.number'),
        ).toBeInTheDocument();
        expect(
            within(desktop).getByText('asset_list.columns.status'),
        ).toBeInTheDocument();
    });

    it('showRoom=false: kolom dan teks Ruangan hilang di tabel maupun kartu ponsel', () => {
        const { container } = render(
            <AssetTable rows={[row()]} selectable={false} showRoom={false} />,
        );

        expect(
            screen.queryByText('asset_list.columns.room'),
        ).not.toBeInTheDocument();
        expect(screen.queryByText('Aula')).not.toBeInTheDocument();
        expect(container.querySelectorAll('thead th')).toHaveLength(7);
    });
});
