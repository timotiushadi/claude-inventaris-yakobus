import { render } from '@testing-library/react';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
import AssetDraftsIndex from './index';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({
        href,
        children,
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => <a href={typeof href === 'string' ? href : href.url}>{children}</a>,
    router: { delete: vi.fn() },
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const row = (overrides: Record<string, unknown> = {}) => ({
    id: 'd1',
    item_name: 'Kursi Lipat Besi',
    name_note: null,
    quantity: null,
    category: '070 · Furnitur › Kursi',
    created_by: 'Petugas',
    created_at: '2026-10-13',
    age_days: 0,
    is_stale: false,
    ...overrides,
});

describe('AssetDraftsIndex', () => {
    it('draft hibah ditandai "Hibah dari {kode}"; draft biasa tidak', () => {
        render(
            <AssetDraftsIndex
                drafts={[
                    row({ id: 'g1', grant_from: 'SY' }),
                    row({ id: 'u1', grant_from: '' }),
                    row({ id: 'n1', grant_from: null }),
                    row({ id: 'n2' }),
                ]}
            />,
        );

        const badges = document.querySelectorAll('[data-grant-draft]');
        expect(badges).toHaveLength(2);
        expect(badges[0]).toHaveTextContent(
            'asset_drafts.grant_badge {"code":"SY"}',
        );
        // Buku tak terbaca (kode kosong): teks cadangan, bukan "Hibah dari " tanpa kode.
        expect(badges[1].textContent).toBe('asset_drafts.grant_badge_unknown');
    });
});
