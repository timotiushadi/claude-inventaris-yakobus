import { fireEvent, render, screen, within } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { MobileMenuDrawer } from '@/components/shell/mobile-menu-drawer';
import type { Shell } from '@/types/ui';

const usePageMock = vi.fn();
const flushAll = vi.fn();
const clearAllMoveCarts = vi.fn();

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
        prefetch: _prefetch,
        as: _as,
        ...props
    }: {
        href: string | { url: string };
        children: React.ReactNode;
        prefetch?: boolean;
        as?: string;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
    router: { flushAll: () => flushAll() },
    usePage: () => usePageMock(),
}));

vi.mock('@/hooks/use-move-cart', () => ({
    clearAllMoveCarts: () => clearAllMoveCarts(),
}));

// Parameter disisipkan ke hasil supaya tiga tombol panah tidak bernama sama.
vi.mock('@/lib/translations', () => ({
    useTranslation:
        () =>
        (key: string, replacements: Record<string, string> = {}) =>
            Object.values(replacements).length > 0
                ? `${key}:${Object.values(replacements).join(',')}`
                : key,
}));

const shell: Shell = {
    menu: [
        { key: 'dashboard', href: '/dashboard' },
        {
            key: 'asset',
            href: '/assets',
            children: [
                { key: 'list', href: '/assets', label_key: 'child.asset_list' },
                {
                    key: 'drafts',
                    href: '/assets/drafts',
                    label_key: 'child.asset_drafts',
                },
            ],
        },
        {
            key: 'movement',
            href: '/movements',
            children: [
                {
                    key: 'book',
                    href: '/movements/book',
                    label_key: 'child.movement_book',
                },
                {
                    key: 'bulk',
                    href: '/movements/bulk',
                    label_key: 'child.movement_bulk',
                },
            ],
        },
        {
            key: 'master_data',
            href: '/master-data',
            children: [
                {
                    key: 'units',
                    href: '/master-data/units',
                    label_key: 'child.units',
                },
                {
                    key: 'statuses',
                    href: '/master-data/statuses',
                    label_key: 'child.statuses',
                },
            ],
        },
    ],
};

function setPage(url: string) {
    usePageMock.mockReturnValue({
        url,
        props: { shell, auth: { user: { id: 'u1' } }, translations: {} },
    });
}

function renderDrawer(url: string) {
    setPage(url);
    const onOpenChange = vi.fn();
    render(<MobileMenuDrawer open onOpenChange={onOpenChange} />);

    return { onOpenChange };
}

const toggle = (label: string) =>
    screen.getByRole('button', { name: `shell.submenu_toggle:${label}` });

describe('MobileMenuDrawer bercabang (keputusan pemilik 19 Oktober 2026)', () => {
    beforeEach(() => {
        vi.clearAllMocks();
    });

    it('D1 tiga grup beranak punya panah 44px tertutup; Dashboard datar tanpa panah; anak belum ada di DOM', () => {
        renderDrawer('/dashboard');

        const panels = [
            'shell.menu.asset',
            'shell.menu.movement',
            'shell.menu.master_data',
        ];
        for (const label of panels) {
            const arrow = toggle(label);
            expect(arrow).toHaveAttribute('aria-expanded', 'false');
            expect(arrow.classList).toContain('size-11');
        }
        expect(
            screen.getAllByRole('button', { name: /shell.submenu_toggle/ }),
        ).toHaveLength(3);

        const dashboard = screen.getByText('shell.menu.dashboard');
        expect(dashboard.closest('a')).toHaveAttribute('href', '/dashboard');
        expect(dashboard.closest('a')?.parentElement?.tagName).toBe('NAV');

        expect(screen.queryByText('child.units')).toBeNull();
        expect(screen.queryByText('child.movement_book')).toBeNull();
        expect(screen.queryByText('child.asset_list')).toBeNull();
    });

    it('D2 induk aktif terbuka sendiri dan menyorot anak aktif; grup lain tertutup', () => {
        renderDrawer('/master-data/units');

        expect(toggle('shell.menu.master_data')).toHaveAttribute(
            'aria-expanded',
            'true',
        );
        expect(toggle('shell.menu.asset')).toHaveAttribute(
            'aria-expanded',
            'false',
        );
        expect(
            screen.getByText('child.units').closest('a')?.className,
        ).toContain('bg-accent');
        expect(
            screen.getByText('child.statuses').closest('a')?.className,
        ).not.toContain('bg-accent');
        expect(screen.queryByText('child.asset_drafts')).toBeNull();
    });

    it('D3 panah Pemindahan membuka anak: tautan persis, tinggi 44px, menjorok, aria-controls menunjuk daftar', () => {
        renderDrawer('/dashboard');

        const arrow = toggle('shell.menu.movement');
        fireEvent.click(arrow);

        expect(arrow).toHaveAttribute('aria-expanded', 'true');
        const list = document.getElementById(
            arrow.getAttribute('aria-controls') as string,
        ) as HTMLElement;
        expect(list).not.toBeNull();

        const book = within(list)
            .getByText('child.movement_book')
            .closest('a') as HTMLElement;
        const bulk = within(list)
            .getByText('child.movement_bulk')
            .closest('a') as HTMLElement;
        expect(book).toHaveAttribute('href', '/movements/book');
        expect(bulk).toHaveAttribute('href', '/movements/bulk');
        for (const link of [book, bulk]) {
            expect(link.classList).toContain('min-h-11');
            expect(link.classList).toContain('pl-10');
        }

        fireEvent.click(arrow);
        expect(screen.queryByText('child.movement_book')).toBeNull();
    });

    it('D4 drawer menutup setelah anak atau tulisan induk diketuk, tidak saat panah diketuk', () => {
        const { onOpenChange } = renderDrawer('/dashboard');

        fireEvent.click(toggle('shell.menu.asset'));
        expect(onOpenChange).not.toHaveBeenCalled();

        fireEvent.click(screen.getByText('child.asset_drafts'));
        expect(onOpenChange).toHaveBeenCalledTimes(1);
        expect(onOpenChange).toHaveBeenLastCalledWith(false);

        onOpenChange.mockClear();
        fireEvent.click(screen.getByText('shell.menu.asset'));
        expect(onOpenChange).toHaveBeenCalledTimes(1);
        expect(onOpenChange).toHaveBeenLastCalledWith(false);

        onOpenChange.mockClear();
        fireEvent.click(screen.getByText('shell.menu.dashboard'));
        expect(onOpenChange).toHaveBeenCalledTimes(1);
    });

    it('D5 Keluar tetap menutup drawer, mengosongkan keranjang, dan membersihkan cache', () => {
        const { onOpenChange } = renderDrawer('/dashboard');

        fireEvent.click(screen.getByText('shell.profile_menu.logout'));

        expect(onOpenChange).toHaveBeenCalledTimes(1);
        expect(onOpenChange).toHaveBeenLastCalledWith(false);
        expect(clearAllMoveCarts).toHaveBeenCalledTimes(1);
        expect(flushAll).toHaveBeenCalledTimes(1);
    });

    it('D6 tautan Profil, Ubah Kata Sandi, dan Keluar bertarget sentuh 44px (min-h-11)', () => {
        renderDrawer('/dashboard');

        for (const key of [
            'shell.profile_menu.profile',
            'shell.profile_menu.change_password',
            'shell.profile_menu.logout',
        ]) {
            const link = screen.getByText(key).closest('a') as HTMLElement;

            expect(link.classList).toContain('min-h-11');
        }
    });
});
