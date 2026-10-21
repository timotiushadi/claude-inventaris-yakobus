import { useSyncExternalStore } from 'react';

/**
 * Lebar tempat shell aplikasi berganti dari sidebar desktop ke tata letak
 * ponsel (`lg:`, 1024px; lihat `app-sidebar-layout.tsx`). Berbeda dari
 * `useIsMobile` (768px, milik sidebar shadcn).
 */
const MOBILE_SHELL_QUERY = '(max-width: 1023.98px)';

function subscribe(callback: () => void): () => void {
    if (typeof window === 'undefined' || !window.matchMedia) {
        return () => {};
    }

    const mql = window.matchMedia(MOBILE_SHELL_QUERY);

    mql.addEventListener('change', callback);

    return () => mql.removeEventListener('change', callback);
}

function getSnapshot(): boolean {
    if (typeof window === 'undefined' || !window.matchMedia) {
        return false;
    }

    return window.matchMedia(MOBILE_SHELL_QUERY).matches;
}

/**
 * True bila layar memakai tata letak ponsel shell (di bawah `lg`). Dipakai
 * App Shell (`app-sidebar-layout.tsx`, satu kerangka) dan layar yang
 * menyusun aksi berbeda di ponsel dan desktop dengan MERENDER SATU CABANG,
 * bukan menyembunyikan lewat CSS (dua set dialog dan peran di DOM). `useSyncExternalStore` membaca `matchMedia` sinkron pada render
 * pertama di klien (Inertia tanpa SSR, `INERTIA_SSR_ENABLED=false`), jadi
 * tidak ada kedipan cabang salah. Tanpa `matchMedia` (SSR, jsdom) dianggap
 * desktop.
 */
export function useIsMobileShell(): boolean {
    return useSyncExternalStore(subscribe, getSnapshot, () => false);
}
