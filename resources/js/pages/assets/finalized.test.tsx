import { render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
import AssetFinalized from './finalized';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({
        href,
        children,
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => <a href={typeof href === 'string' ? href : href.url}>{children}</a>,
}));

vi.mock('qrcode', () => ({
    default: { toDataURL: () => Promise.resolve('data:image/png;base64,x') },
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

describe('AssetFinalized', () => {
    it('hasil sukses menautkan ke Detail Aset aset baru', () => {
        render(
            <AssetFinalized
                asset={{
                    id: 'a1',
                    asset_number: 'JP-070-000001-2024',
                    item_name: 'Kursi Lipat Besi',
                    category: '070 · Furnitur',
                    room: '0102 · Aula',
                    division: 'Liturgi',
                    status: 'Baik',
                    photo_url: null,
                }}
            />,
        );

        expect(
            screen.getByRole('link', {
                name: 'asset_finalize.result.open_detail',
            }),
        ).toHaveAttribute('href', '/assets/a1');
    });
});
