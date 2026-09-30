import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { AssetErrorSummary, buildErrorLinks } from './asset-error-summary';

describe('buildErrorLinks', () => {
    it('menggabungkan pesan yang sama menjadi satu butir dan memakai tujuan butir pertama', () => {
        const links = buildErrorLinks(
            { a: 'Sama.', b: 'Sama.', c: 'Lain.' },
            (key) => ({ id: `field-${key}` }),
        );

        expect(links).toEqual([
            { message: 'Sama.', target: { id: 'field-a' } },
            { message: 'Lain.', target: { id: 'field-c' } },
        ]);
    });

    it('mengabaikan pesan kosong dan menyimpan butir tanpa tujuan', () => {
        const links = buildErrorLinks({ a: '', b: 'Ada.' }, () => null);

        expect(links).toEqual([{ message: 'Ada.', target: null }]);
    });
});

describe('AssetErrorSummary', () => {
    it('butir bertaut memindahkan fokus ke field tanpa navigasi', () => {
        render(
            <>
                <AssetErrorSummary
                    title="1 isian perlu diperbaiki."
                    links={[{ message: 'Salah.', target: { id: 'kotak' } }]}
                />
                <input id="kotak" aria-label="Kotak" />
            </>,
        );

        const link = screen.getByRole('link', { name: 'Salah.' });
        expect(link).toHaveAttribute('href', '#kotak');

        const notPrevented = fireEvent.click(link);

        expect(notPrevented).toBe(false);
        expect(screen.getByLabelText('Kotak')).toHaveFocus();
    });

    it('memakai onFollow bila diberikan (wizard pindah langkah dulu)', () => {
        const onFollow = vi.fn();
        render(
            <AssetErrorSummary
                title="t"
                links={[
                    { message: 'Salah.', target: { id: 'kotak', step: 1 } },
                ]}
                onFollow={onFollow}
            />,
        );

        fireEvent.click(screen.getByRole('link', { name: 'Salah.' }));

        expect(onFollow).toHaveBeenCalledWith({ id: 'kotak', step: 1 });
    });

    it('menjadi satu-satunya role alert dan dapat menerima fokus', () => {
        render(<AssetErrorSummary title="t" links={[]} />);

        const alert = screen.getByRole('alert');
        alert.focus();

        expect(alert).toHaveFocus();
    });
});
