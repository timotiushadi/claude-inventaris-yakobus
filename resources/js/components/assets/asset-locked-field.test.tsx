import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { AssetLockedField } from './asset-locked-field';

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string) =>
        ({ 'asset_edit.locked_field': 'Terkunci' })[key] ?? key,
}));

describe('AssetLockedField', () => {
    it('menampilkan label, nilai, dan keterangan dengan ikon gembok', () => {
        const { container } = render(
            <AssetLockedField
                label="Ruangan"
                value="0102 · Aula"
                note="Dipindahkan lewat Pemindahan."
            />,
        );

        expect(screen.getByText('Ruangan')).toBeInTheDocument();
        expect(screen.getByText('0102 · Aula')).toBeInTheDocument();
        expect(
            screen.getByText('Dipindahkan lewat Pemindahan.'),
        ).toBeInTheDocument();
        expect(container.querySelector('svg')).toBeInTheDocument();
    });

    it('bukan input: tidak ada elemen isian yang dapat difokus', () => {
        const { container } = render(
            <AssetLockedField label="Nomor Aset" value="SY-01" />,
        );

        expect(
            container.querySelector('input, select, textarea, button'),
        ).toBeNull();
        expect(screen.getByText('Terkunci:', { exact: false })).toHaveClass(
            'sr-only',
        );
    });

    it('nilai berupa kode memakai font-mono hanya bila diminta', () => {
        const { rerender } = render(
            <AssetLockedField label="Nomor Aset" value="SY-01" mono />,
        );
        expect(screen.getByText('SY-01')).toHaveClass('font-mono');

        rerender(<AssetLockedField label="Nomor Aset" value="SY-01" />);
        expect(screen.getByText('SY-01')).not.toHaveClass('font-mono');
    });

    it('tanpa keterangan tidak merender paragraf keterangan', () => {
        const { container } = render(
            <AssetLockedField label="Nomor Aset" value="SY-01" />,
        );

        expect(container.querySelectorAll('p')).toHaveLength(1);
    });
});
