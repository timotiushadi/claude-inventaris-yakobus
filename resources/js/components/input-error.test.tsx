import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import InputError from '@/components/input-error';

describe('InputError', () => {
    it('menampilkan pesan galat ketika ada pesan', () => {
        render(<InputError message="Tanggal perolehan tidak masuk akal." />);

        expect(
            screen.getByText('Tanggal perolehan tidak masuk akal.'),
        ).toBeInTheDocument();
    });

    it('tidak merender apa pun ketika pesan kosong', () => {
        const { container } = render(<InputError />);

        expect(container).toBeEmptyDOMElement();
    });

    it('tidak merender apa pun ketika pesan berupa string kosong', () => {
        const { container } = render(<InputError message="" />);

        expect(container).toBeEmptyDOMElement();
    });

    it('meneruskan className tambahan tanpa membuang kelas bawaan', () => {
        render(<InputError message="Wajib diisi." className="mt-2" />);

        const el = screen.getByText('Wajib diisi.');

        expect(el).toHaveClass('mt-2');
        expect(el).toHaveClass('text-sm');
    });
});
