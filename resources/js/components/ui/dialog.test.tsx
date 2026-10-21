import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string) => key,
}));

describe('DialogContent', () => {
    it('membaca teks tombol tutup dari terjemahan, bukan teks Inggris (ADR-0010)', () => {
        render(
            <Dialog open>
                <DialogContent>
                    <DialogTitle>Judul</DialogTitle>
                </DialogContent>
            </Dialog>,
        );

        expect(
            screen.getByRole('button', { name: 'component.close' }),
        ).toBeInTheDocument();
        expect(screen.queryByText('Close')).not.toBeInTheDocument();
    });

    it('membatasi tinggi dengan dvh dan lebar dengan w-[calc(100%-2rem)], tanpa melebarkan kolom grid (polesan #192, G-191)', () => {
        render(
            <Dialog open>
                <DialogContent>
                    <DialogTitle>Judul</DialogTitle>
                </DialogContent>
            </Dialog>,
        );

        const content = screen.getByRole('dialog');

        expect(content).toHaveClass('max-h-[calc(100dvh-2rem)]');
        expect(content).toHaveClass('w-[calc(100%-2rem)]');
        expect(content).toHaveClass('grid-cols-[minmax(0,1fr)]');
        expect(content).toHaveClass('overflow-y-auto');
        // Lebar penuh tanpa pengurang akan menimpa batas lebar dasar.
        expect(content).not.toHaveClass('w-full');
    });
});
