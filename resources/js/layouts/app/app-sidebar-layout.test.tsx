import { act, fireEvent, render, screen } from '@testing-library/react';
import { useEffect, useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import AppSidebarLayout from '@/layouts/app/app-sidebar-layout';

// Komponen shell dimock ringan: yang diuji kerangka, kelas <main>, dan
// pemicu drawer, bukan isi komponen shell.
vi.mock('@/components/breadcrumbs', () => ({ Breadcrumbs: () => null }));
vi.mock('@/components/shell/desktop-sidebar', () => ({
    DesktopSidebar: () => <aside data-testid="desktop-sidebar" />,
}));
vi.mock('@/components/shell/desktop-top-bar', () => ({
    DesktopTopBar: () => <header data-testid="desktop-top-bar" />,
}));
vi.mock('@/components/shell/mobile-bottom-nav', () => ({
    MobileBottomNav: ({ onOpenMenu }: { onOpenMenu: () => void }) => (
        <nav data-testid="bottom-nav">
            <button type="button" onClick={onOpenMenu}>
                Lainnya
            </button>
        </nav>
    ),
}));
vi.mock('@/components/shell/mobile-header', () => ({
    MobileHeader: ({ onOpenMenu }: { onOpenMenu: () => void }) => (
        <header data-testid="mobile-header">
            <button type="button" onClick={onOpenMenu}>
                Menu
            </button>
        </header>
    ),
}));
vi.mock('@/components/shell/mobile-menu-drawer', () => ({
    MobileMenuDrawer: ({ open }: { open: boolean }) =>
        open ? <div data-testid="drawer" /> : null,
}));

const listeners = new Set<() => void>();
const viewport = { mobile: false };

function stubViewport(mobile: boolean) {
    viewport.mobile = mobile;
    listeners.clear();
    vi.stubGlobal('matchMedia', (query: string) => ({
        get matches() {
            return viewport.mobile;
        },
        media: query,
        addEventListener: (_: string, cb: () => void) => listeners.add(cb),
        removeEventListener: (_: string, cb: () => void) =>
            listeners.delete(cb),
    }));
}

function resizeTo(mobile: boolean) {
    viewport.mobile = mobile;
    act(() => {
        listeners.forEach((cb) => cb());
    });
}

afterEach(() => {
    vi.stubGlobal('matchMedia', undefined);
    listeners.clear();
});

describe('AppSidebarLayout', () => {
    it('ponsel: hanya satu main, isi tepat sekali, tanpa sidebar atau top bar desktop', () => {
        stubViewport(true);

        const { container } = render(
            <AppSidebarLayout>
                <p>isi halaman</p>
            </AppSidebarLayout>,
        );

        expect(container.querySelectorAll('main')).toHaveLength(1);
        expect(screen.getAllByText('isi halaman')).toHaveLength(1);
        expect(screen.queryByTestId('desktop-sidebar')).toBeNull();
        expect(screen.queryByTestId('desktop-top-bar')).toBeNull();
        expect(screen.getByTestId('mobile-header')).toBeTruthy();
        expect(screen.getByTestId('bottom-nav')).toBeTruthy();
    });

    it('ponsel: wadah h-dvh, main relative p-4 tanpa padding cadangan, bilah bawah anak flex terakhir', () => {
        stubViewport(true);

        const { container } = render(
            <AppSidebarLayout>
                <p>isi</p>
            </AppSidebarLayout>,
        );

        const main = container.querySelector('main') as HTMLElement;
        const wrapper = main.parentElement?.parentElement as HTMLElement;
        const nav = screen.getByTestId('bottom-nav');

        expect(wrapper.classList).toContain('h-dvh');
        expect(wrapper.classList).not.toContain('h-screen');
        expect(main.classList).toContain('relative');
        expect(main.classList).toContain('p-4');
        expect(main.className).not.toContain('pb-[78px]');
        expect(wrapper.lastElementChild).toBe(nav);
        expect(
            main.compareDocumentPosition(nav) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('desktop: hanya satu main, isi tepat sekali, tanpa header ponsel, bilah bawah, atau drawer', () => {
        stubViewport(false);

        const { container } = render(
            <AppSidebarLayout>
                <p>isi halaman</p>
            </AppSidebarLayout>,
        );

        expect(container.querySelectorAll('main')).toHaveLength(1);
        expect(screen.getAllByText('isi halaman')).toHaveLength(1);
        expect(screen.getByTestId('desktop-sidebar')).toBeTruthy();
        expect(screen.getByTestId('desktop-top-bar')).toBeTruthy();
        expect(screen.queryByTestId('mobile-header')).toBeNull();
        expect(screen.queryByTestId('bottom-nav')).toBeNull();
        expect(screen.queryByTestId('drawer')).toBeNull();
    });

    it('desktop: main mengurung sr-only absolut dan memberi ruang gulir bawah', () => {
        stubViewport(false);

        const { container } = render(
            <AppSidebarLayout>
                <p>isi</p>
            </AppSidebarLayout>,
        );

        const main = container.querySelector('main') as HTMLElement;
        const wrapper = main.parentElement?.parentElement as HTMLElement;

        expect(main.classList).toContain('relative');
        expect(main.classList).toContain('pb-12');
        expect(wrapper.classList).toContain('h-dvh');
        expect(wrapper.classList).not.toContain('h-screen');
    });

    it('ganti ponsel ke desktop tidak me-remount halaman dan menutup drawer terbuka', () => {
        stubViewport(true);

        let mounts = 0;

        function Probe() {
            const [count, setCount] = useState(0);

            useEffect(() => {
                mounts += 1;
            }, []);

            return (
                <button type="button" onClick={() => setCount(count + 1)}>
                    hitung {count}
                </button>
            );
        }

        const { container } = render(
            <AppSidebarLayout>
                <Probe />
            </AppSidebarLayout>,
        );

        fireEvent.click(screen.getByText('hitung 0'));
        fireEvent.click(screen.getByText('Menu'));
        expect(screen.getAllByTestId('drawer')).toHaveLength(1);

        const mainBefore = container.querySelector('main');

        resizeTo(false);

        expect(screen.getByText('hitung 1')).toBeTruthy();
        expect(mounts).toBe(1);
        expect(container.querySelector('main')).toBe(mainBefore);
        expect(screen.queryByTestId('drawer')).toBeNull();
        expect(screen.getByTestId('desktop-sidebar')).toBeTruthy();

        // Kembali ke ponsel: drawer tidak terbuka sendiri.
        resizeTo(true);

        expect(screen.queryByTestId('drawer')).toBeNull();
        expect(screen.getByText('hitung 1')).toBeTruthy();
        expect(mounts).toBe(1);
    });

    it('tombol menu header dan slot Lainnya membuka satu drawer yang sama', () => {
        stubViewport(true);

        render(
            <AppSidebarLayout>
                <p>isi</p>
            </AppSidebarLayout>,
        );

        expect(screen.queryByTestId('drawer')).toBeNull();

        fireEvent.click(screen.getByText('Menu'));
        expect(screen.getAllByTestId('drawer')).toHaveLength(1);

        fireEvent.click(screen.getByText('Lainnya'));
        expect(screen.getAllByTestId('drawer')).toHaveLength(1);
    });

    it('slot Lainnya saja juga membuka drawer', () => {
        stubViewport(true);

        render(
            <AppSidebarLayout>
                <p>isi</p>
            </AppSidebarLayout>,
        );

        fireEvent.click(screen.getByText('Lainnya'));

        expect(screen.getAllByTestId('drawer')).toHaveLength(1);
    });
});
