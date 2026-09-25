import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { DraftBanner } from './draft-banner';

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string) =>
        ({
            'draft_banner.label': 'DRAFT',
            'draft_banner.text': 'Belum bernomor',
        })[key] ?? key,
}));

describe('DraftBanner', () => {
    it('menampilkan pita draft sebagai status, bukan peringatan', () => {
        render(<DraftBanner />);

        const ribbon = screen.getByRole('status');
        expect(ribbon).toHaveTextContent('DRAFT — Belum bernomor');
        expect(screen.queryByRole('alert')).toBeNull();
    });
});
