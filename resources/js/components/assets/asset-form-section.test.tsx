import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { AssetFormSection } from './asset-form-section';

describe('AssetFormSection', () => {
    it('menampilkan judul, deskripsi, dan isi sebagai wilayah bernama', () => {
        render(
            <AssetFormSection
                id="x"
                title="Data Barang"
                description="Baca-saja"
            >
                <p>isi sekat</p>
            </AssetFormSection>,
        );

        expect(
            screen.getByRole('region', { name: 'Data Barang' }),
        ).toBeInTheDocument();
        expect(screen.getByText('Baca-saja')).toBeInTheDocument();
        expect(screen.getByText('isi sekat')).toBeInTheDocument();
    });

    it('diberi pemisah garis tebal 2px di atas dan penegas bilah aksen', () => {
        const { container } = render(
            <AssetFormSection id="x" title="Perolehan">
                <p>isi</p>
            </AssetFormSection>,
        );

        expect(container.firstElementChild).toHaveClass('border-t-2');
        expect(container.querySelector('span[aria-hidden="true"]')).toHaveClass(
            'bg-primary',
        );
    });

    it('tanpa deskripsi tidak merender teks deskripsi', () => {
        const { container } = render(
            <AssetFormSection id="x" title="Foto">
                <p>isi</p>
            </AssetFormSection>,
        );

        expect(container.querySelector('h2 + p')).toBeNull();
    });

    it('menampilkan aksi di header bila diberikan', () => {
        render(
            <AssetFormSection
                id="x"
                title="Daftar"
                action={<button type="button">Tambah</button>}
            >
                <p>isi</p>
            </AssetFormSection>,
        );

        expect(
            screen.getByRole('button', { name: 'Tambah' }),
        ).toBeInTheDocument();
    });
});
