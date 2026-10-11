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
