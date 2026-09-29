import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { ConditionChip } from './condition-chip';

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string) =>
        ({
            'condition_chip.on_loan': 'Sedang Dipinjamkan',
            'condition_chip.imported_without_photo':
                'Hasil Impor — Foto Belum Lengkap',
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
