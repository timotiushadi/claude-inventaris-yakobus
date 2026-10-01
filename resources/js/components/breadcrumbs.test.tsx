import { render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { Breadcrumbs } from '@/components/breadcrumbs';

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => <a href={typeof href === 'string' ? href : href.url}>{children}</a>,
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string) =>
        ({
            'asset_breadcrumb.asset': 'Aset',
            'asset_breadcrumb.list': 'Daftar Aset',
        })[key] ?? key,
}));

describe('Breadcrumbs', () => {
    it('menerjemahkan titleKey dari lang/id', () => {
        render(
            <Breadcrumbs
                breadcrumbs={[
                    { titleKey: 'asset_breadcrumb.asset', href: '/assets' },
                    { titleKey: 'asset_breadcrumb.list', href: '/assets' },
                ]}
            />,
        );

        expect(screen.getByRole('link', { name: 'Aset' })).toBeInTheDocument();
        expect(screen.getByText('Daftar Aset')).toBeInTheDocument();
    });

    it('tetap menampilkan title literal untuk halaman lain (kompatibel mundur)', () => {
        render(
            <Breadcrumbs
                breadcrumbs={[
                    { title: 'Pengguna & Akses', href: '/users' },
                    { titleKey: 'asset_breadcrumb.list', href: '/assets' },
                ]}
            />,
        );

        expect(screen.getByText('Pengguna & Akses')).toBeInTheDocument();
    });
});
