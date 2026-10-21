import { useState } from 'react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { DesktopSidebar } from '@/components/shell/desktop-sidebar';
import { DesktopTopBar } from '@/components/shell/desktop-top-bar';
import { MobileBottomNav } from '@/components/shell/mobile-bottom-nav';
import { MobileHeader } from '@/components/shell/mobile-header';
import { MobileMenuDrawer } from '@/components/shell/mobile-menu-drawer';
import { useIsMobileShell } from '@/hooks/use-mobile-shell';
import type { AppLayoutProps } from '@/types';

/**
 * App Shell (UI Blueprint §4.1/§4.2, checkpoint 2.9) -- SATU kerangka saja,
 * dipilih lewat `useIsMobileShell()` (1024px, sama dengan breakpoint `lg`):
 * desktop = bilah atas + menu samping, ponsel = header + navigasi bawah +
 * drawer "Menu Lainnya". Sebelumnya kedua kerangka dirender berdampingan dan
 * ditukar CSS, sehingga halaman (`{children}`) hidup dua kali di React
 * (G-191). Satu `drawerOpen` dibagi ke tiga pemicu: tombol ☰ header, slot
 * "Lainnya" navigasi bawah, dan drawer itu sendiri.
 *
 * Posisi `<main>` (anak `div` baris isi, di dalam pembungkus yang sama)
 * SENGAJA tetap sama di kedua mode; hanya kelasnya yang berbeda. Dengan itu
 * halaman tidak di-remount saat melewati 1024px (mis. tablet diputar) dan
 * state formulir/dialog tidak hilang. Jangan memindahkan `<main>` atau
 * merender `{children}` di tempat kedua.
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
    const isMobile = useIsMobileShell();
    const [drawerOpen, setDrawerOpen] = useState(false);

    // Drawer tidak boleh tertinggal terbuka saat berpindah ke desktop (tablet
    // diputar mendatar). Penyesuaian state saat render yang sah (React docs).
    if (!isMobile && drawerOpen) {
        setDrawerOpen(false);
    }

    return (
        <div className="flex h-dvh flex-col">
            {isMobile ? (
                <MobileHeader onOpenMenu={() => setDrawerOpen(true)} />
            ) : (
                <DesktopTopBar />
            )}
            <div className="flex flex-1 overflow-hidden">
                {!isMobile && <DesktopSidebar />}
                {/* `relative` mengurung elemen `sr-only` (position: absolute)
                    yang tidak punya induk `relative` sendiri, mis. input
                    berkas `sr-only` di `edit.tsx` (label tanpa `relative`)
                    dan `legend.sr-only`, supaya tidak menambah tinggi
                    dokumen dan memunculkan gulir jendela di luar kerangka.
                    Bilah bawah ponsel adalah anak flex terakhir (bukan
                    `fixed`) dan wadah memakai `h-dvh` (bukan `h-screen`),
                    jadi konten tidak perlu padding bawah cadangan. */}
                <main
                    className={
                        isMobile
                            ? 'relative min-w-0 flex-1 overflow-x-clip overflow-y-auto p-4'
                            : 'relative min-w-0 flex-1 overflow-x-clip overflow-y-auto px-6 pt-6 pb-12'
                    }
                >
                    {breadcrumbs.length > 0 && (
                        <div className="mb-4">
                            <Breadcrumbs breadcrumbs={breadcrumbs} />
                        </div>
                    )}
                    {children}
                </main>
            </div>
            {isMobile && (
                <MobileBottomNav onOpenMenu={() => setDrawerOpen(true)} />
            )}

            {isMobile && (
                <MobileMenuDrawer
                    open={drawerOpen}
                    onOpenChange={setDrawerOpen}
                />
            )}
        </div>
    );
}
