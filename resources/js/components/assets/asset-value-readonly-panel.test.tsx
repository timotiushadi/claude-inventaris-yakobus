import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { AssetValueReadonlyPanel } from './asset-value-readonly-panel';

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: { count?: number }) =>
        ({
            'asset_edit.values.notice': 'Nilai tidak dapat diubah.',
            'asset_edit.values.empty': '—',
            'asset_detail.fields.purchase_price': 'Harga barang',
            'asset_detail.fields.other_costs': 'Biaya lain-lain',
            'asset_detail.fields.acquisition_value': 'Nilai perolehan',
            'asset_detail.fields.useful_life_years': 'Umur ekonomis',
            'asset_detail.fields.tax_group': 'Kelompok Pajak',
            'asset_detail.fields.book_value_accounting': 'Nilai buku pembukuan',
            'asset_detail.fields.book_value_tax': 'Nilai buku pajak',
            'asset_detail.years': `${replacements?.count} tahun`,
        })[key] ?? key,
}));

const values = {
    purchase_price: '1400000.00',
    other_costs: '50000.00',
    acquisition_value: '1450000.00',
    useful_life_years: 4,
    tax_group: 'Kelompok 1',
    book_value_accounting: '1000000.00',
    book_value_tax: '900000.00',
};

describe('AssetValueReadonlyPanel', () => {
    it('menampilkan keterangan dan ketujuh baris berurutan seperti Detail Aset', () => {
        const { container } = render(
            <AssetValueReadonlyPanel values={values} />,
        );

        expect(
            screen.getByText('Nilai tidak dapat diubah.'),
        ).toBeInTheDocument();
        expect(
            [...container.querySelectorAll('dt')].map((dt) => dt.textContent),
        ).toEqual([
            'Harga barang',
            'Biaya lain-lain',
            'Nilai perolehan',
            'Umur ekonomis',
            'Kelompok Pajak',
            'Nilai buku pembukuan',
            'Nilai buku pajak',
        ]);
        expect(screen.getByText(/1\.400\.000/)).toBeInTheDocument();
        expect(screen.getByText(/1\.450\.000/)).toBeInTheDocument();
        expect(screen.getByText('4 tahun')).toBeInTheDocument();
        expect(screen.getByText('Kelompok 1')).toBeInTheDocument();
        expect(screen.getByText(/900\.000/)).toBeInTheDocument();
        expect(container.querySelector('input, select, textarea')).toBeNull();
    });

    it('nilai Harga barang dan Nilai perolehan berbeda dan tidak tertukar', () => {
        const { container } = render(
            <AssetValueReadonlyPanel values={values} />,
        );
        const row = (label: string) =>
            [...container.querySelectorAll('dt')].find(
                (dt) => dt.textContent === label,
            )?.parentElement?.textContent;

        expect(row('Harga barang')).toMatch(/1\.400\.000/);
        expect(row('Nilai perolehan')).toMatch(/1\.450\.000/);
    });

    it('nilai kosong tampil sebagai tanda strip', () => {
        render(
            <AssetValueReadonlyPanel
                values={{
                    ...values,
                    useful_life_years: null,
                    tax_group: null,
                    book_value_tax: null,
                }}
            />,
        );

        expect(screen.getAllByText('—')).toHaveLength(3);
    });

    it('memakai panel penegas bg-surface', () => {
        const { container } = render(
            <AssetValueReadonlyPanel values={values} />,
        );

        expect(container.firstElementChild).toHaveClass('bg-surface');
    });
});
