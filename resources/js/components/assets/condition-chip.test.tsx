import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { ConditionChip } from './condition-chip';

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string) =>
        ({
            'condition_chip.on_loan': 'Sedang Dipinjamkan',
            'condition_chip.imported_without_photo':
                'Hasil Impor — Foto Belum Lengkap',
            'condition_chip.on_loan_overdue_sr': 'terlambat dikembalikan',
        })[key] ?? key,
}));

describe('ConditionChip', () => {
    it('menampilkan Sedang Dipinjamkan bergaris tepi dengan ikon', () => {
        const { container } = render(<ConditionChip kind="on_loan" />);

        const chip = screen.getByText('Sedang Dipinjamkan');
        expect(chip).toHaveAttribute('data-condition', 'on_loan');
        expect(chip).toHaveClass('border-neutral-700', 'bg-transparent');
        expect(container.querySelector('svg')).not.toBeNull();
    });

    it('menampilkan Hasil Impor — Foto Belum Lengkap', () => {
        render(<ConditionChip kind="imported_without_photo" />);

        expect(
            screen.getByText('Hasil Impor — Foto Belum Lengkap'),
        ).toHaveAttribute('data-condition', 'imported_without_photo');
    });

    it('varian terlambat: garis aksen, ikon beda, label tetap, teks pembaca layar', () => {
        const normal = render(<ConditionChip kind="on_loan" />);
        const normalIcon = normal.container.querySelector('svg')?.outerHTML;
        normal.unmount();

        const { container } = render(
            <ConditionChip kind="on_loan" variant="overdue" />,
        );
        const chip = container.querySelector('[data-condition="on_loan"]');

        expect(chip).toHaveAttribute('data-variant', 'overdue');
        expect(chip).toHaveClass(
            'border-accent-700',
            'text-accent-700',
            'border-[1.5px]',
            'bg-transparent',
        );
        expect(chip).not.toHaveClass('border-neutral-700');
        expect(chip?.className).not.toMatch(
            /(^| )(border|text|bg)-(warning|destructive|amber)/,
        );
        expect(chip).toHaveTextContent('Sedang Dipinjamkan');
        expect(screen.getByText('terlambat dikembalikan')).toHaveClass(
            'sr-only',
        );
        expect(container.querySelector('svg')?.outerHTML).not.toBe(normalIcon);
        expect(container.querySelector('svg')).toHaveAttribute(
            'aria-hidden',
            'true',
        );
    });

    it('varian terlambat diabaikan untuk kondisi selain Sedang Dipinjamkan', () => {
        render(
            <ConditionChip kind="imported_without_photo" variant="overdue" />,
        );

        const chip = screen.getByText('Hasil Impor — Foto Belum Lengkap');
        expect(chip).not.toHaveAttribute('data-variant');
        expect(chip).toHaveClass('border-neutral-700');
    });

    it('tidak pernah diberi isian warna dan tidak berbentuk pil', () => {
        render(<ConditionChip kind="on_loan" />);

        const chip = screen.getByText('Sedang Dipinjamkan');
        const fills = chip.className
            .split(/\s+/)
            .filter((name) => name.startsWith('bg-'));
        expect(fills).toEqual(['bg-transparent']);
        expect(chip).not.toHaveClass('rounded-full');
    });
});
