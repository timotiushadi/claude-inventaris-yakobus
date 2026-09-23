import { useState } from 'react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { DesktopSidebar } from '@/components/shell/desktop-sidebar';
import { DesktopTopBar } from '@/components/shell/desktop-top-bar';
import { MobileBottomNav } from '@/components/shell/mobile-bottom-nav';
import { MobileHeader } from '@/components/shell/mobile-header';
import { MobileMenuDrawer } from '@/components/shell/mobile-menu-drawer';
import type { AppLayoutProps } from '@/types';

/**
 * App Shell (UI Blueprint §4.1/§4.2, checkpoint 2.9) -- kerangka desktop
 * (bilah atas + menu samping) dan mobile (header + navigasi bawah + drawer
 * "Menu Lainnya") dirender berdampingan, ditukar lewat breakpoint Tailwind
 * `lg:` (1024px, sama dengan breakpoint mobile shadcn Sidebar lama) --
 * bukan dua komponen terpisah, jadi satu `drawerOpen` dibagi ke tiga
 * pemicu: tombol ☰ header mobile, slot "Lainnya" navigasi bawah, dan
 * drawer itu sendiri.
 *
 * Sidebar shadcn (`SidebarProvider`/`Sidebar`/`SidebarInset`) tidak lagi
 * dipakai di sini -- struktur zonanya (bilah sisi penuh tinggi lebih
 * dahulu) tidak cocok dengan Blueprint (bilah atas penuh lebar DI ATAS
 * sidebar maupun konten). Breadcrumb halaman bukan bagian tabel zona
 * Blueprint §4.1/§4.2, jadi dirender di dalam area konten, bukan di bilah
 * atas App Shell.
 */
export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    const [drawerOpen, setDrawerOpen] = useState(false);

    return (
        <>
            <div className="hidden h-screen flex-col lg:flex">
                <DesktopTopBar />
                <div className="flex flex-1 overflow-hidden">
                    <DesktopSidebar />
                    <main className="min-w-0 flex-1 overflow-x-clip overflow-y-auto p-6">
                        {breadcrumbs.length > 0 && (
                            <div className="mb-4">
                                <Breadcrumbs breadcrumbs={breadcrumbs} />
                            </div>
                        )}
                        {children}
                    </main>
                </div>
            </div>

            <div className="flex h-screen flex-col lg:hidden">
                <MobileHeader onOpenMenu={() => setDrawerOpen(true)} />
                <main className="min-w-0 flex-1 overflow-x-clip overflow-y-auto p-4 pb-[78px]">
                    {breadcrumbs.length > 0 && (
                        <div className="mb-4">
                            <Breadcrumbs breadcrumbs={breadcrumbs} />
                        </div>
                    )}
                    {children}
                </main>
                <MobileBottomNav onOpenMenu={() => setDrawerOpen(true)} />
            </div>

            <MobileMenuDrawer open={drawerOpen} onOpenChange={setDrawerOpen} />
        </>
    );
}
