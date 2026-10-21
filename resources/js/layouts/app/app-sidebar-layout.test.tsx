import { render } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import AppSidebarLayout from '@/layouts/app/app-sidebar-layout';

// Komponen shell dimock kosong: yang diuji hanya kelas kerangka <main>.
vi.mock('@/components/breadcrumbs', () => ({ Breadcrumbs: () => null }));
vi.mock('@/components/shell/desktop-sidebar', () => ({
    DesktopSidebar: () => null,
}));
vi.mock('@/components/shell/desktop-top-bar', () => ({
    DesktopTopBar: () => null,
}));
vi.mock('@/components/shell/mobile-bottom-nav', () => ({
    MobileBottomNav: () => <nav data-testid="bottom-nav" />,
}));
vi.mock('@/components/shell/mobile-header', () => ({
    MobileHeader: () => null,
}));
vi.mock('@/components/shell/mobile-menu-drawer', () => ({
    MobileMenuDrawer: () => null,
}));

describe('AppSidebarLayout', () => {
    it('mengurung elemen sr-only absolut di kedua main dan memberi ruang gulir bawah desktop', () => {
        const { container } = render(
            <AppSidebarLayout>
                <p>isi</p>
            </AppSidebarLayout>,
        );

        const [desktop, mobile] = Array.from(
            container.querySelectorAll('main'),
        );

        expect(desktop.classList).toContain('relative');
        expect(desktop.classList).toContain('pb-12');
        expect(mobile.classList).toContain('relative');
    });

    it('L1 wadah ponsel setinggi area terlihat (h-dvh), tanpa padding cadangan, bilah bawah anak flex terakhir', () => {
        const { container, getByTestId } = render(
            <AppSidebarLayout>
                <p>isi</p>
            </AppSidebarLayout>,
        );

        const [desktop, mobile] = Array.from(
            container.querySelectorAll('main'),
        );
        const mobileWrapper = mobile.parentElement as HTMLElement;
        const desktopWrapper = desktop.parentElement
            ?.parentElement as HTMLElement;

        expect(mobileWrapper.classList).toContain('h-dvh');
        expect(mobileWrapper.classList).not.toContain('h-screen');
        expect(desktopWrapper.classList).toContain('h-dvh');
        expect(desktopWrapper.classList).not.toContain('h-screen');
        expect(mobile.className).not.toContain('pb-[78px]');
        expect(mobile.classList).toContain('p-4');

        const nav = getByTestId('bottom-nav');
        expect(mobileWrapper.lastElementChild).toBe(nav);
        expect(
            mobile.compareDocumentPosition(nav) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });
});
