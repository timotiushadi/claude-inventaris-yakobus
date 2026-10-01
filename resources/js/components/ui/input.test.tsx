import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { Input } from '@/components/ui/input';

describe('Input', () => {
    it('tidak mematikan garis fokus global (FOUNDATION §9)', () => {
        render(<Input aria-label="Nama" />);

        const input = screen.getByLabelText('Nama');

        expect(input).not.toHaveClass('outline-none');
        expect(input).not.toHaveClass('focus-visible:ring-[3px]');
    });

    it('memakai aksen merek primary saat fokus, bukan accent (FOUNDATION §5, §10)', () => {
        render(<Input aria-label="Nama" />);

        const input = screen.getByLabelText('Nama');

        expect(input).toHaveClass('focus-visible:border-primary');
        expect(input).toHaveClass('caret-primary');
        expect(input.className).not.toMatch(/accent/);
    });

    it('mempertahankan gaya aria-invalid', () => {
        render(<Input aria-label="Nama" />);

        expect(screen.getByLabelText('Nama')).toHaveClass(
            'aria-invalid:border-destructive',
        );
    });
});
