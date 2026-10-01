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
});
