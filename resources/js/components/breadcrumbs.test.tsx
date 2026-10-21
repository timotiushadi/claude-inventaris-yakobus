import { render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { Breadcrumbs } from '@/components/breadcrumbs';

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
}));

// Halaman yang sedang dibuka diatur per test lewat `currentPath`.
let currentPath = '/assets?page=2';

vi.mock('@/hooks/use-current-url', () => ({
    useCurrentUrl: () => ({
        isCurrentUrl: (href: string | { url: string }) =>
            (typeof href === 'string' ? href : href.url).split('?')[0] ===
            currentPath.split('?')[0],
    }),
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string) =>
        ({
            'asset_breadcrumb.asset': 'Aset',
            'asset_breadcrumb.list': 'Daftar Aset',
        })[key] ?? key,
}));

describe('Breadcrumbs', () => {
    beforeEach(() => {
        currentPath = '/assets?page=2';
    });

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

    it('B1 SEMUA butir, termasuk halaman saat ini, adalah tautan; aria-current=page hanya pada butir yang URL-nya cocok halaman', () => {
        render(
            <Breadcrumbs
                breadcrumbs={[
                    { titleKey: 'asset_breadcrumb.asset', href: '/assets' },
                    {
                        titleKey: 'asset_breadcrumb.list',
                        href: '/assets?page=2',
                    },
                ]}
            />,
        );

        const first = screen.getByRole('link', { name: 'Aset' });
        const last = screen.getByRole('link', { name: 'Daftar Aset' });

        expect(first).toHaveAttribute('href', '/assets');
        expect(first).not.toHaveAttribute('aria-current');
        expect(last).toHaveAttribute('href', '/assets?page=2');
        expect(last).toHaveAttribute('aria-current', 'page');
        expect(screen.getAllByRole('link')).toHaveLength(2);
    });

    it('B2 satu butir saja tetap tautan ke halamannya sendiri; target sentuh 44px di ponsel', () => {
        currentPath = '/users';
        render(
            <Breadcrumbs
                breadcrumbs={[{ title: 'Pengguna & Akses', href: '/users' }]}
            />,
        );

        const link = screen.getByRole('link', { name: 'Pengguna & Akses' });

        expect(link).toHaveAttribute('href', '/users');
        expect(link).toHaveAttribute('aria-current', 'page');
        expect(link.classList).toContain('min-h-11');
    });

    it('B3 butir terakhir yang BUKAN halaman ini (layar Pengguna) tidak diberi aria-current', () => {
        currentPath = '/users/u-1';
        render(
            <Breadcrumbs
                breadcrumbs={[{ title: 'Pengguna & Akses', href: '/users' }]}
            />,
        );

        const link = screen.getByRole('link', { name: 'Pengguna & Akses' });

        expect(link).toHaveAttribute('href', '/users');
        expect(link).not.toHaveAttribute('aria-current');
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
